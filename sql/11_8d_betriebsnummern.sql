-- TPO 8D-Reclaimer v1.6.5 | Additive Migration 11
-- Vorher Datenbank sichern und aktive Reclaimer-Datenbank auswaehlen.
-- Einmalig ausfuehren. Bei bereits vorhandener Spalte NICHT erneut ausfuehren.
-- Keine Aenderung an bestehenden Codes, IDs, Reklamationen oder Berechtigungen.
-- business_code ist absichtlich NICHT UNIQUE: eine Betriebsnummer kann mehrere Taetigkeiten bezeichnen.
ALTER TABLE qm8d_service_areas
    ADD COLUMN business_code VARCHAR(20) NULL DEFAULT NULL AFTER code;

SHOW COLUMNS FROM qm8d_service_areas LIKE 'business_code';
