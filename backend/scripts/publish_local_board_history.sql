-- Local application read model. Preserve raw data, versions and reviews in the source schema.
CREATE OR REPLACE ALGORITHM=TEMPTABLE SQL SECURITY DEFINER VIEW laravel.historical_board_requests AS
SELECT c.kind,c.stamp AS submitted_at,c.source_row,c.student_name,c.student_id,c.title,
       r.mapped->>'$.advisor' AS advisor, r.mapped->'$.co_advisor' AS co_advisor,
       r.mapped->>'$.abstract' AS abstract,r.mapped->'$.impacts' AS impacts,
       c.scheduled_date,c.suggested_date,c.date_state,c.defense_date,r.mapped->'$.time' AS scheduled_time,
       c.composition_unconfirmed,r.mapped->'$.members' AS members,r.mapped->'$.minutes' AS minutes,
       r.mapped->'$.declarations' AS declarations,r.mapped->'$.location' AS location,r.issues AS source_issues,
       c.identity_review,d.production_id,d.source_url,
       (SELECT COUNT(*) FROM pgcomp_bancas_historico_local.board_reviews v
        WHERE v.kind=c.kind AND v.canonical_stamp=c.stamp)+1 AS source_versions
FROM pgcomp_bancas_historico_local.historical_board_list c
JOIN pgcomp_bancas_historico_local.historical_effective_responses r USING(kind,stamp)
LEFT JOIN pgcomp_bancas_historico_local.historical_documented_defenses d ON d.kind=c.kind AND d.stamp=c.stamp AND c.defense_date IS NOT NULL;

CREATE OR REPLACE ALGORITHM=TEMPTABLE SQL SECURITY DEFINER VIEW laravel.historical_board_versions AS
SELECT c.kind,c.stamp AS submitted_at,c.source_row,COALESCE(c.canonical_stamp,c.stamp) AS request_stamp,
       r.mapped AS submitted_data,r.layout,r.fingerprint,e.mapped AS effective_data,e.fingerprint AS effective_fingerprint,
       (SELECT COUNT(*) FROM pgcomp_bancas_historico_local.historical_revisions h
        WHERE h.kind=r.kind AND h.stamp=r.stamp) AS revision_count
FROM pgcomp_bancas_historico_local.historical_board_cards c
JOIN pgcomp_bancas_historico_local.responses r USING(kind,stamp)
JOIN pgcomp_bancas_historico_local.historical_effective_responses e USING(kind,stamp);

CREATE OR REPLACE ALGORITHM=TEMPTABLE SQL SECURITY DEFINER VIEW laravel.historical_board_revisions AS
SELECT h.kind,h.stamp AS submitted_at,h.source_row,h.fingerprint,h.decision,h.decided_at,
       h.mapped AS submitted_data,(h.fingerprint=e.fingerprint) AS is_current
FROM pgcomp_bancas_historico_local.historical_revisions h
JOIN pgcomp_bancas_historico_local.historical_effective_responses e USING(kind,stamp);
