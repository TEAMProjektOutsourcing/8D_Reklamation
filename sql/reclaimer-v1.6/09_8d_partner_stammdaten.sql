-- v1.6.2 – additive Partner-Stammdaten, in der Reclaimer-Datenbank ausführen.
-- Keine bestehenden Reklamationen, Freigaben, Trigger oder Kundendaten verändern.
CREATE TABLE IF NOT EXISTS qm8d_partner_catalog (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    standort_id BIGINT UNSIGNED NOT NULL,
    partner_type ENUM('customer','supplier','internal') NOT NULL,
    name VARCHAR(180) NOT NULL,
    name_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_qm8d_partner_scope_name (standort_id,partner_type,name_key),
    KEY idx_qm8d_partner_scope (standort_id,partner_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
