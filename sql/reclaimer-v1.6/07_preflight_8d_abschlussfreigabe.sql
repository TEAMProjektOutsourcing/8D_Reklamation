-- Nur lesende Vorprüfung für v1.6. Keine Datenänderung.
SELECT VERSION() AS datenbank_version, DATABASE() AS datenbank;
SELECT required.table_name, actual.ENGINE,
    CASE WHEN actual.TABLE_NAME IS NULL THEN 'FEHLT' WHEN actual.ENGINE <> 'InnoDB' THEN 'NICHT INNODB' ELSE 'OK' END AS pruefung
FROM (
    SELECT 'claims' AS table_name UNION ALL SELECT 'claim_history' UNION ALL SELECT 'users'
    UNION ALL SELECT 'standorte' UNION ALL SELECT 'user_standorte' UNION ALL SELECT 'claim_steps'
    UNION ALL SELECT 'claim_actions' UNION ALL SELECT 'claim_files' UNION ALL SELECT 'qm8d_claim_details'
    UNION ALL SELECT 'qm8d_claim_emails' UNION ALL SELECT 'claim_group_assignments'
) required LEFT JOIN information_schema.TABLES actual
 ON actual.TABLE_SCHEMA=DATABASE() AND actual.TABLE_NAME=required.table_name
ORDER BY required.table_name;
SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='claims'
 AND COLUMN_NAME IN ('id','status','standort_id','responsible_user_id','closed_by','closed_at') ORDER BY COLUMN_NAME;
SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE,ACTION_TIMING,EVENT_MANIPULATION
 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
 AND EVENT_OBJECT_TABLE IN ('claims','claim_steps','claim_actions','claim_files','qm8d_claim_details','qm8d_claim_emails','claim_group_assignments')
 ORDER BY EVENT_OBJECT_TABLE,EVENT_MANIPULATION,ACTION_TIMING,TRIGGER_NAME;
