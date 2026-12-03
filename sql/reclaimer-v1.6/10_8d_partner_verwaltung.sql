-- v1.6.3 | In der Reclaimer-Datenbank NACH SQL 09 einmalig ausführen.
-- Vorher Datenbank sichern. Keine Änderungen an claims, Freigaben oder Triggern.
-- Bei einem teilweise ausgeführten ALTER nicht blind erneut ausführen: SHOW COLUMNS prüfen.
ALTER TABLE qm8d_partner_catalog
    ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN merged_into_id BIGINT UNSIGNED NULL DEFAULT NULL,
    ADD COLUMN revision INT UNSIGNED NOT NULL DEFAULT 1,
    ADD KEY idx_qm8d_partner_merge (merged_into_id);

CREATE TABLE IF NOT EXISTS qm8d_partner_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    standort_id BIGINT UNSIGNED NOT NULL,
    partner_type ENUM('customer','supplier','internal') NOT NULL,
    partner_id BIGINT UNSIGNED NOT NULL,
    target_id BIGINT UNSIGNED NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    operation VARCHAR(24) NOT NULL,
    old_name VARCHAR(180) NULL,
    new_name VARCHAR(180) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_qm8d_partner_audit_scope (standort_id,partner_type,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SHOW COLUMNS FROM qm8d_partner_catalog;
SHOW TABLES LIKE 'qm8d_partner_audit';
