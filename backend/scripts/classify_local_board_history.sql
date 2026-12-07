-- Run once for this import after publishing and reconciling the historical requests.
CREATE TABLE IF NOT EXISTS laravel.historical_board_placement (
    kind VARCHAR(32) NOT NULL, submitted_at DATETIME(6) NOT NULL,
    bucket ENUM('active','archived') NOT NULL, reason VARCHAR(40) NOT NULL,
    cutoff DATE NOT NULL, PRIMARY KEY(kind,submitted_at), INDEX(bucket)
);
INSERT INTO laravel.historical_board_placement(kind,submitted_at,bucket,reason,cutoff)
WITH candidates AS (
    SELECT h.*, CASE WHEN h.scheduled_date >= '2026-12-07' AND h.defense_date IS NULL
                  AND h.suggested_date IS NULL AND h.student_id IS NOT NULL THEN 1 ELSE 0 END AS eligible
    FROM laravel.historical_board_requests h
), decisions AS (
    SELECT c.*, CASE WHEN defense_date IS NOT NULL THEN 'documented'
        WHEN scheduled_date IS NULL OR suggested_date IS NOT NULL THEN 'date_review'
        WHEN scheduled_date < '2026-12-07' THEN 'past'
        WHEN student_id IS NULL THEN 'identity_review'
        WHEN SUM(eligible) OVER (PARTITION BY kind,student_id)>1 OR EXISTS (
          SELECT 1 FROM laravel.defense_requests d WHERE d.student_user_id=c.student_id AND d.type=c.kind COLLATE utf8mb4_unicode_ci
          AND d.deleted_at IS NULL AND d.status IN ('draft','awaiting_advisor','submitted')
        ) THEN 'conflict_review' ELSE 'scheduled' END AS decision FROM candidates c
)
SELECT kind,submitted_at,IF(decision='scheduled','active','archived'),decision,'2026-12-07' FROM decisions
ON DUPLICATE KEY UPDATE kind=historical_board_placement.kind;

CREATE OR REPLACE ALGORITHM=TEMPTABLE VIEW laravel.classified_historical_requests AS
SELECT h.*,p.bucket,p.reason FROM laravel.historical_board_requests h
JOIN laravel.historical_board_placement p ON p.kind=h.kind COLLATE utf8mb4_0900_ai_ci
AND p.submitted_at=h.submitted_at;

-- Reviewed cross-source match for this batch. Keep both original dates for audit.
CREATE TABLE IF NOT EXISTS laravel.board_portal_sources (
 kind VARCHAR(32) NOT NULL, submitted_at DATETIME(6) NOT NULL,
 request_id BIGINT UNSIGNED NULL, original_version INT UNSIGNED NOT NULL,
 portal_date DATE NOT NULL, form_date DATE NOT NULL,
 PRIMARY KEY(kind,submitted_at), UNIQUE(request_id),
 FOREIGN KEY(request_id) REFERENCES laravel.defense_requests(id) ON DELETE SET NULL
);
START TRANSACTION;
INSERT INTO laravel.board_portal_sources(kind, submitted_at, request_id, original_version, portal_date, form_date)
SELECT h.kind,h.submitted_at,d.id,d.version,d.data->>'$.date',h.scheduled_date
FROM laravel.historical_board_requests h JOIN laravel.defense_requests d
ON d.student_user_id=h.student_id AND d.type=h.kind COLLATE utf8mb4_unicode_ci
AND BINARY d.data->>'$.title'=BINARY h.title
WHERE h.kind='masters_defense' AND h.submitted_at='2026-11-05 11:47:56.498000'
AND d.deleted_at IS NULL AND d.data->>'$.date'='2027-01-09' AND h.scheduled_date='2026-12-09'
ON DUPLICATE KEY UPDATE kind=board_portal_sources.kind;
UPDATE laravel.defense_requests d JOIN laravel.board_portal_sources s ON s.request_id=d.id
JOIN laravel.historical_board_requests h ON h.kind=s.kind COLLATE utf8mb4_0900_ai_ci AND h.submitted_at=s.submitted_at
SET d.data=JSON_REMOVE(d.data,'$.date'),d.version=d.version+1
WHERE d.version=s.original_version AND d.data->>'$.date'=CAST(s.portal_date AS CHAR)
AND d.type=s.kind COLLATE utf8mb4_unicode_ci AND d.student_user_id=h.student_id AND BINARY d.data->>'$.title'=BINARY h.title;
UPDATE pgcomp_bancas_historico_local.board_reviews r JOIN laravel.board_portal_sources s
ON r.kind=s.kind COLLATE utf8mb4_0900_ai_ci AND r.stamp=s.submitted_at
SET r.date_review='unknown',r.confirmed_date=NULL,r.version=r.version+1
WHERE s.request_id IS NOT NULL AND r.date_review='pending';
UPDATE laravel.historical_board_placement p JOIN laravel.board_portal_sources s USING(kind,submitted_at)
SET p.bucket='archived',p.reason='portal_source' WHERE s.request_id IS NOT NULL;
COMMIT;

-- A native record can have appeared since a previous installation.
-- Retain explicit placements for review rather than silently reversing an operator.
UPDATE laravel.historical_board_placement p
JOIN laravel.historical_board_requests h ON h.kind=p.kind COLLATE utf8mb4_0900_ai_ci AND h.submitted_at=p.submitted_at
JOIN laravel.defense_requests d ON d.student_user_id=h.student_id AND d.type=h.kind COLLATE utf8mb4_unicode_ci
SET p.bucket='archived',p.reason='conflict_review'
WHERE p.bucket='active' AND p.reason='scheduled' AND d.deleted_at IS NULL;
