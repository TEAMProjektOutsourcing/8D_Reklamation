-- 8D v1.4 | Additive, wiederholbare MySQL/MariaDB-Migration.
-- Vorhandene Verantwortung bleibt unverändert; alle neuen Entscheidungen beginnen offen.
SET @qm8d_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='qm8d_claim_details' AND COLUMN_NAME='justification_status'), 'SELECT 1', 'ALTER TABLE qm8d_claim_details ADD COLUMN justification_status VARCHAR(16) NOT NULL DEFAULT ''open''');
PREPARE qm8d_stmt FROM @qm8d_ddl;
EXECUTE qm8d_stmt;
DEALLOCATE PREPARE qm8d_stmt;
SET @qm8d_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='qm8d_claim_details' AND COLUMN_NAME='justification_reason'), 'SELECT 1', 'ALTER TABLE qm8d_claim_details ADD COLUMN justification_reason TEXT NULL');
PREPARE qm8d_stmt FROM @qm8d_ddl;
EXECUTE qm8d_stmt;
DEALLOCATE PREPARE qm8d_stmt;
SET @qm8d_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='qm8d_claim_details' AND COLUMN_NAME='approval_status'), 'SELECT 1', 'ALTER TABLE qm8d_claim_details ADD COLUMN approval_status VARCHAR(16) NOT NULL DEFAULT ''open''');
PREPARE qm8d_stmt FROM @qm8d_ddl;
EXECUTE qm8d_stmt;
DEALLOCATE PREPARE qm8d_stmt;
SET @qm8d_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='qm8d_claim_details' AND COLUMN_NAME='approval_reason'), 'SELECT 1', 'ALTER TABLE qm8d_claim_details ADD COLUMN approval_reason TEXT NULL');
PREPARE qm8d_stmt FROM @qm8d_ddl;
EXECUTE qm8d_stmt;
DEALLOCATE PREPARE qm8d_stmt;
