-- Each source cell set is immutable. Decisions select the effective revision.
CREATE TABLE IF NOT EXISTS historical_revision_decisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind VARCHAR(32) NOT NULL, stamp DATETIME(6) NOT NULL, fingerprint CHAR(64) NOT NULL,
    decision ENUM('accepted','rejected') NOT NULL,
    decided_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE(kind,stamp,fingerprint),
    FOREIGN KEY(kind,stamp,fingerprint) REFERENCES revision_history(kind,stamp,fingerprint)
);

CREATE OR REPLACE VIEW historical_revisions AS
SELECT h.*, COALESCE(d.decision,'pending') AS decision, d.id AS decision_id, d.decided_at
FROM revision_history h LEFT JOIN historical_revision_decisions d USING(kind,stamp,fingerprint);

CREATE OR REPLACE VIEW historical_effective_responses AS
WITH latest AS (
    SELECT kind,stamp,MAX(id) AS id FROM historical_revision_decisions
    WHERE decision='accepted' GROUP BY kind,stamp
)
SELECT r.kind,r.stamp,COALESCE(h.layout,r.layout) AS layout,r.source_row,
       COALESCE(h.fingerprint,r.fingerprint) AS fingerprint,
       COALESCE(h.raw_cells,r.raw_cells) AS raw_cells, COALESCE(h.mapped,r.mapped) AS mapped,
       COALESCE(h.issues,r.issues) AS issues,COALESCE(h.fixture_match,r.fixture_match) AS fixture_match
FROM responses r LEFT JOIN latest l USING(kind,stamp)
LEFT JOIN historical_revision_decisions d ON d.id=l.id
LEFT JOIN revision_history h ON h.kind=d.kind AND h.stamp=d.stamp AND h.fingerprint=d.fingerprint;

-- One row per source response. Source row identifies the row in the original export.
CREATE OR REPLACE VIEW historical_boards_review AS
WITH checks AS (
    SELECT kind, source_row, stamp,
           JSON_CONTAINS(issues, '"missing_time"') AS missing_time,
           JSON_CONTAINS(issues, '"incomplete_slot"') AS incomplete_slot,
           JSON_CONTAINS(issues, '"profile_review"') AS profile_format,
           JSON_CONTAINS(issues, '"date_review"') AS date_format,
           CASE WHEN JSON_TYPE(mapped->'$.date')='STRING' THEN CAST(mapped->>'$.date' AS DATE) < DATE(stamp) ELSE 0 END AS session_before_response,
           JSON_LENGTH(fixture_match, '$.student_candidates') AS student_candidates,
           JSON_LENGTH(fixture_match, '$.advisor_candidates') AS advisor_candidates,
           JSON_LENGTH(fixture_match, '$.known_pairs') AS supported_pairs,
           COUNT(*) OVER (PARTITION BY kind, SHA2(CAST(JSON_ARRAY(
               LOWER(TRIM(mapped->>'$.student_name')), LOWER(TRIM(mapped->>'$.title')),
               mapped->>'$.date') AS CHAR),256)) AS same_student_title_date
    FROM historical_effective_responses
)
SELECT checks.*,
       CASE WHEN incomplete_slot THEN 'banca_incompleta'
            WHEN missing_time THEN 'falta_horario'
            ELSE 'preenchida' END AS completeness,
       (incomplete_slot OR missing_time OR profile_format OR date_format OR
        session_before_response OR same_student_title_date > 1) AS needs_source_review
FROM checks;

-- Decisions belong to the source response and survive another import.
CREATE TABLE IF NOT EXISTS board_reviews (
    kind VARCHAR(32) NOT NULL,
    stamp DATETIME(6) NOT NULL,
    student_id BIGINT UNSIGNED NULL,
    identity_review ENUM('pending','name_only','linked') NOT NULL DEFAULT 'pending',
    date_review ENUM('pending','confirmed','unknown') NOT NULL DEFAULT 'pending',
    confirmed_date DATE NULL,
    duplicate_review ENUM('pending','distinct','duplicate') NOT NULL DEFAULT 'pending',
    canonical_stamp DATETIME(6) NULL,
    accepted_gaps BOOLEAN NOT NULL DEFAULT FALSE,
    note TEXT,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY(kind,stamp),
    FOREIGN KEY(kind,stamp) REFERENCES responses(kind,stamp),
    FOREIGN KEY(kind,canonical_stamp) REFERENCES responses(kind,stamp),
    CHECK ((duplicate_review='duplicate') = (canonical_stamp IS NOT NULL)),
    CHECK (canonical_stamp IS NULL OR canonical_stamp<>stamp),
    CHECK ((date_review='confirmed') = (confirmed_date IS NOT NULL)),
    CHECK ((identity_review='linked') = (student_id IS NOT NULL))
);

-- Attach a composition conflict to the pair, so undoing the merge also clears the label.
CREATE TABLE IF NOT EXISTS historical_composition_conflicts (
    kind VARCHAR(32) NOT NULL, stamp DATETIME(6) NOT NULL, canonical_stamp DATETIME(6) NOT NULL,
    PRIMARY KEY(kind,stamp,canonical_stamp),
    FOREIGN KEY(kind,stamp) REFERENCES responses(kind,stamp),
    FOREIGN KEY(kind,canonical_stamp) REFERENCES responses(kind,stamp)
);
CREATE TABLE IF NOT EXISTS historical_date_notes (
    kind VARCHAR(32) NOT NULL, stamp DATETIME(6) NOT NULL, evidence TEXT NOT NULL,
    PRIMARY KEY(kind,stamp), FOREIGN KEY(kind,stamp) REFERENCES responses(kind,stamp)
);
CREATE TABLE IF NOT EXISTS historical_date_suggestions (
    kind VARCHAR(32) NOT NULL, stamp DATETIME(6) NOT NULL, suggested_date DATE NOT NULL,
    PRIMARY KEY(kind,stamp), FOREIGN KEY(kind,stamp) REFERENCES responses(kind,stamp)
);
CREATE TABLE IF NOT EXISTS historical_documented_defenses (
    kind VARCHAR(32) NOT NULL, stamp DATETIME(6) NOT NULL, defense_date DATE NOT NULL,
    source_url VARCHAR(512) NOT NULL, production_id VARCHAR(32) NOT NULL,
    PRIMARY KEY(kind,stamp), FOREIGN KEY(kind,stamp) REFERENCES responses(kind,stamp)
);
CREATE OR REPLACE VIEW historical_active_composition_conflicts AS
SELECT b.kind,b.stamp,b.canonical_stamp
FROM board_reviews b
JOIN historical_effective_responses a ON a.kind=b.kind AND a.stamp=b.stamp
JOIN historical_effective_responses c ON c.kind=b.kind AND c.stamp=b.canonical_stamp
JOIN responses oa ON oa.kind=a.kind AND oa.stamp=a.stamp
JOIN responses oc ON oc.kind=c.kind AND oc.stamp=c.stamp
LEFT JOIN historical_composition_conflicts f ON f.kind=b.kind AND f.stamp=b.stamp AND f.canonical_stamp=b.canonical_stamp
WHERE f.kind IS NOT NULL OR (
    a.mapped->'$.members' <> c.mapped->'$.members' AND
    (a.mapped->'$.members' <> oa.mapped->'$.members' OR c.mapped->'$.members' <> oc.mapped->'$.members')
);

CREATE TABLE IF NOT EXISTS historical_prior_groups (
 kind VARCHAR(32) NOT NULL, stamp DATETIME(6) NOT NULL, canonical_stamp DATETIME(6) NOT NULL,
 source_context CHAR(64) NOT NULL, target_context CHAR(64) NOT NULL,
 PRIMARY KEY(kind,stamp,canonical_stamp,source_context,target_context)
);
CREATE OR REPLACE VIEW historical_contexts AS
SELECT e.kind,e.stamp,SHA2(CAST(JSON_ARRAY(e.mapped->'$.student_name',e.mapped->'$.title') AS CHAR),256) AS identity_key,
 (BINARY(e.mapped->>'$.student_name')=BINARY(o.mapped->>'$.student_name') AND
  BINARY(e.mapped->>'$.title')=BINARY(o.mapped->>'$.title')) AS original_identity
FROM historical_effective_responses e JOIN responses o USING(kind,stamp);
CREATE OR REPLACE VIEW historical_restorable_groups AS
SELECT g.kind,g.stamp,g.canonical_stamp FROM historical_prior_groups g
JOIN historical_contexts a ON g.kind=a.kind AND g.stamp=a.stamp AND g.source_context=a.identity_key
JOIN historical_contexts b ON g.kind=b.kind AND g.canonical_stamp=b.stamp AND g.target_context=b.identity_key;
CREATE OR REPLACE VIEW historical_board_cards AS
SELECT r.kind,r.stamp,r.source_row,r.mapped->>'$.student_name' AS student_name,
       r.mapped->>'$.title' AS title, b.student_id, dd.defense_date,
       EXISTS(SELECT 1 FROM historical_active_composition_conflicts f
              WHERE f.kind=r.kind AND (f.stamp=r.stamp OR f.canonical_stamp=r.stamp)) AS composition_unconfirmed,
       CASE WHEN b.date_review='confirmed' THEN b.confirmed_date
            WHEN b.date_review='unknown' OR v.date_format OR v.session_before_response THEN NULL
            ELSE CAST(r.mapped->>'$.date' AS DATE) END AS scheduled_date,
       CASE WHEN b.date_review='confirmed' THEN 'confirmada'
            WHEN b.date_review='unknown' THEN 'sem_data'
            WHEN v.date_format OR v.session_before_response THEN 'a_conferir'
            ELSE 'informada' END AS date_state,
       CASE WHEN COALESCE(b.date_review,'pending')='pending' THEN ds.suggested_date END AS suggested_date,
       COALESCE(b.duplicate_review,'pending') AS duplicate_review,b.canonical_stamp,
       COALESCE(b.identity_review,'pending') AS identity_review,
       ((v.missing_time OR v.incomplete_slot OR v.profile_format) AND
           NOT COALESCE(b.accepted_gaps,FALSE)) AS pending_fields,
       (SUM(COALESCE(b.duplicate_review,'pending')<>'duplicate') OVER (
           PARTITION BY r.kind,SHA2(CAST(JSON_ARRAY(LOWER(TRIM(r.mapped->>'$.student_name')),
               LOWER(TRIM(r.mapped->>'$.title')),r.mapped->>'$.date') AS CHAR),256))>1
           AND COALESCE(b.duplicate_review,'pending')='pending') AS pending_duplicate
FROM historical_effective_responses r JOIN historical_boards_review v USING(kind,stamp)
LEFT JOIN board_reviews b USING(kind,stamp)
JOIN historical_contexts ctx ON ctx.kind=r.kind AND ctx.stamp=r.stamp
LEFT JOIN historical_date_suggestions ds ON ds.kind=r.kind AND ds.stamp=r.stamp AND ctx.original_identity
LEFT JOIN historical_documented_defenses dd ON dd.kind=r.kind AND dd.stamp=r.stamp AND ctx.original_identity;

CREATE OR REPLACE VIEW historical_board_list AS
SELECT * FROM historical_board_cards WHERE duplicate_review<>'duplicate';

-- The oldest submission represents fully identical answers. A manual decision takes precedence.
INSERT INTO board_reviews(kind,stamp,duplicate_review,canonical_stamp,note)
WITH identical AS (
    SELECT kind,stamp,FIRST_VALUE(stamp) OVER (
        PARTITION BY kind, layout, SHA2(CAST(JSON_REMOVE(raw_cells,'$[0]') AS CHAR),256)
        ORDER BY stamp) AS oldest FROM historical_effective_responses
)
SELECT i.kind,i.stamp,'duplicate',i.oldest,'Respostas idênticas em todas as colunas exceto timestamp.'
FROM identical i LEFT JOIN board_reviews target ON target.kind=i.kind AND target.stamp=i.oldest
WHERE i.stamp<>i.oldest AND COALESCE(target.duplicate_review,'pending')<>'duplicate'
  AND NOT EXISTS (SELECT 1 FROM board_reviews child WHERE child.kind=i.kind AND child.canonical_stamp=i.stamp)
ON DUPLICATE KEY UPDATE kind=board_reviews.kind;
