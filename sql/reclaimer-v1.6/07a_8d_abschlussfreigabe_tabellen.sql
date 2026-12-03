-- v1.6 – Schritt 1/2: additive Tabellen. In der Reclaimer-Datenbank ausführen.
-- Bestehende Reklamationen und deren Status bleiben unverändert.
CREATE TABLE IF NOT EXISTS qm8d_close_reviewers (
    standort_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    reviewer_user_id BIGINT UNSIGNED NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_qm8d_reviewer_user (reviewer_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Exakt den vorhandenen Typ von claims.id übernehmen (auch UNSIGNED).
SET @qm8d_review_claim_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='claims' AND COLUMN_NAME='id' LIMIT 1);
SET @qm8d_review_ddl = CONCAT('CREATE TABLE IF NOT EXISTS qm8d_close_reviews (',
 'id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, ',
 'claim_id ', @qm8d_review_claim_type, ' NOT NULL, ',
 'standort_id BIGINT UNSIGNED NOT NULL, submitted_by BIGINT UNSIGNED NOT NULL, reviewer_user_id BIGINT UNSIGNED NOT NULL, ',
 'state ENUM(''pending'',''approved'',''returned'',''withdrawn'') NOT NULL DEFAULT ''pending'', ',
 'snapshot_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ',
 'submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, decided_at DATETIME NULL, decided_by BIGINT UNSIGNED NULL, decision_note TEXT NULL, ',
 'request_mail_state ENUM(''pending'',''sending'',''sent'',''failed'') NOT NULL DEFAULT ''pending'', request_mail_attempted_at DATETIME NULL, ',
 'decision_recipient_user_id BIGINT UNSIGNED NULL, decision_mail_state ENUM(''none'',''pending'',''sending'',''sent'',''failed'') NOT NULL DEFAULT ''none'', decision_mail_attempted_at DATETIME NULL, ',
 'reopened_at DATETIME NULL, reopened_by BIGINT UNSIGNED NULL, reopen_note TEXT NULL, ',
 'KEY idx_qm8d_review_claim (claim_id,id), KEY idx_qm8d_review_pending (state,reviewer_user_id,submitted_at), KEY idx_qm8d_review_submitter (submitted_by,state), ',
 'CONSTRAINT fk_qm8d_close_review_claim FOREIGN KEY (claim_id) REFERENCES claims(id) ON DELETE CASCADE',
 ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
PREPARE qm8d_review_stmt FROM @qm8d_review_ddl;
EXECUTE qm8d_review_stmt;
DEALLOCATE PREPARE qm8d_review_stmt;
