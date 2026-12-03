-- 8D v1.1 | 02.12.2026 | vorausgesetzt: 01_8d_erweiterung.sql bereits installiert
-- MySQL / MariaDB. Vorher Backup. Keine alten Falldaten oder Berechtigungen werden geändert.
CREATE TABLE IF NOT EXISTS qm8d_site_location_map (
    site_id INT UNSIGNED NOT NULL PRIMARY KEY,
    standort_id BIGINT UNSIGNED NOT NULL UNIQUE,
    CONSTRAINT fk_8d_site_location_site FOREIGN KEY (site_id) REFERENCES qm8d_site_units(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- NULL = noch nicht einzeln beurteilt, auch für Altfälle.
SET @qm8d_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='qm8d_claim_details' AND COLUMN_NAME='occupational_safety'), 'SELECT 1', 'ALTER TABLE qm8d_claim_details ADD COLUMN occupational_safety TINYINT(1) NULL DEFAULT NULL');
PREPARE qm8d_stmt FROM @qm8d_ddl;
EXECUTE qm8d_stmt;
DEALLOCATE PREPARE qm8d_stmt;
SET @qm8d_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='qm8d_claim_details' AND COLUMN_NAME='hazardous_substances'), 'SELECT 1', 'ALTER TABLE qm8d_claim_details ADD COLUMN hazardous_substances TINYINT(1) NULL DEFAULT NULL');
PREPARE qm8d_stmt FROM @qm8d_ddl;
EXECUTE qm8d_stmt;
DEALLOCATE PREPARE qm8d_stmt;
SET @qm8d_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='qm8d_claim_details' AND COLUMN_NAME='dangerous_goods'), 'SELECT 1', 'ALTER TABLE qm8d_claim_details ADD COLUMN dangerous_goods TINYINT(1) NULL DEFAULT NULL');
PREPARE qm8d_stmt FROM @qm8d_ddl;
EXECUTE qm8d_stmt;
DEALLOCATE PREPARE qm8d_stmt;
SET @qm8d_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='qm8d_claim_details' AND COLUMN_NAME='environmental_impact'), 'SELECT 1', 'ALTER TABLE qm8d_claim_details ADD COLUMN environmental_impact TINYINT(1) NULL DEFAULT NULL');
PREPARE qm8d_stmt FROM @qm8d_ddl;
EXECUTE qm8d_stmt;
DEALLOCATE PREPARE qm8d_stmt;
SET @qm8d_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='qm8d_claim_details' AND COLUMN_NAME='product_release'), 'SELECT 1', 'ALTER TABLE qm8d_claim_details ADD COLUMN product_release TINYINT(1) NULL DEFAULT NULL');
PREPARE qm8d_stmt FROM @qm8d_ddl;
EXECUTE qm8d_stmt;
DEALLOCATE PREPARE qm8d_stmt;
