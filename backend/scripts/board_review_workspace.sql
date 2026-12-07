CREATE TABLE IF NOT EXISTS laravel.board_answer_reviews (
 kind VARCHAR(32) NOT NULL, submitted_at DATETIME(6) NOT NULL, fingerprint CHAR(64) NOT NULL,
 answers JSON NOT NULL, version INT UNSIGNED NOT NULL, reviewer_id BIGINT UNSIGNED NOT NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(kind,submitted_at,fingerprint)
);
CREATE OR REPLACE ALGORITHM=TEMPTABLE VIEW laravel.board_source_answers AS
SELECT e.kind,e.stamp AS submitted_at,e.fingerprint,l.headers_json,e.raw_cells,
       r.raw_cells AS original_cells,b.version AS review_version
FROM pgcomp_bancas_historico_local.historical_effective_responses e
JOIN pgcomp_bancas_historico_local.layouts l USING(layout)
JOIN pgcomp_bancas_historico_local.responses r USING(kind,stamp)
LEFT JOIN pgcomp_bancas_historico_local.board_reviews b USING(kind,stamp);

-- A narrow updatable view lets Laravel use only its own schema.
CREATE OR REPLACE ALGORITHM=MERGE SQL SECURITY DEFINER VIEW laravel.board_review_edits AS
SELECT kind, stamp, version, identity_review, student_id, date_review, confirmed_date
FROM pgcomp_bancas_historico_local.board_reviews;
