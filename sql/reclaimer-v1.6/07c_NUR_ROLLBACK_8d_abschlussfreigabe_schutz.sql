-- NUR bei Abbruch der Installation oder bewusstem Rollback im Wartungsfenster ausführen!
-- Schaltet den neuen Abschluss-/Bearbeitungsschutz aus. Freigabedaten bleiben zur Nachvollziehbarkeit erhalten.
DROP TRIGGER IF EXISTS `qm8dcr_claims_bu`;
DROP TRIGGER IF EXISTS `qm8dcr_claims_bi`;
DROP TRIGGER IF EXISTS `qm8dcr_steps_bi`;
DROP TRIGGER IF EXISTS `qm8dcr_steps_bu`;
DROP TRIGGER IF EXISTS `qm8dcr_steps_bd`;
DROP TRIGGER IF EXISTS `qm8dcr_actions_bi`;
DROP TRIGGER IF EXISTS `qm8dcr_actions_bu`;
DROP TRIGGER IF EXISTS `qm8dcr_actions_bd`;
DROP TRIGGER IF EXISTS `qm8dcr_files_bi`;
DROP TRIGGER IF EXISTS `qm8dcr_files_bu`;
DROP TRIGGER IF EXISTS `qm8dcr_files_bd`;
DROP TRIGGER IF EXISTS `qm8dcr_details_bi`;
DROP TRIGGER IF EXISTS `qm8dcr_details_bu`;
DROP TRIGGER IF EXISTS `qm8dcr_details_bd`;
DROP TRIGGER IF EXISTS `qm8dcr_emails_bi`;
DROP TRIGGER IF EXISTS `qm8dcr_emails_bu`;
DROP TRIGGER IF EXISTS `qm8dcr_emails_bd`;
DROP TRIGGER IF EXISTS `qm8dcr_groups_bi`;
DROP TRIGGER IF EXISTS `qm8dcr_groups_bu`;
DROP TRIGGER IF EXISTS `qm8dcr_groups_bd`;
