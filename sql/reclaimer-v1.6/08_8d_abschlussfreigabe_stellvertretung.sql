-- v1.6.1: einmalig in der vorhandenen Reclaimer-Datenbank ausführen.
-- Bestehende Hauptprüfer und Freigabeanfragen bleiben unverändert.
-- Keine neuen Trigger. Voraussetzung: SQL 07a und 07b (20 Schutztrigger).
ALTER TABLE qm8d_close_reviewers
    ADD COLUMN deputy_user_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER reviewer_user_id,
    ADD COLUMN deputy_active TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER deputy_user_id;
SHOW COLUMNS FROM qm8d_close_reviewers;
