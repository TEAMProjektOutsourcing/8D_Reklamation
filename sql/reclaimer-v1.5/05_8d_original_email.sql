-- 8D v1.3: Original-E-Mails separat speichern. Erst diese Migration ausführen.
-- MySQL/MariaDB, InnoDB. Übernimmt den tatsächlichen Typ von claims.id.
SET @mail_claim_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='claims' AND COLUMN_NAME='id' LIMIT 1);
SET @mail_ddl = CONCAT('CREATE TABLE IF NOT EXISTS qm8d_claim_emails (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, claim_id ', @mail_claim_type, ' NOT NULL, mail_text MEDIUMTEXT NULL, file_name VARCHAR(255) NULL, file_size INT UNSIGNED NULL, file_content MEDIUMBLOB NULL, created_by BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_qm8d_email_claim (claim_id,id), CONSTRAINT fk_qm8d_email_claim FOREIGN KEY (claim_id) REFERENCES claims(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
PREPARE qm8d_mail_stmt FROM @mail_ddl;
EXECUTE qm8d_mail_stmt;
DEALLOCATE PREPARE qm8d_mail_stmt;
