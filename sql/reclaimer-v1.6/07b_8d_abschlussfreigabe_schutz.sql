-- v1.6 – Schritt 2/2. Nur im Wartungsfenster NACH 07a ausführen.
-- MySQL 5.7.2+/8.x oder MariaDB 10.2.3+, alle beteiligten Tabellen InnoDB.
-- TRIGGER-Berechtigung erforderlich. Es werden nur die hier benannten neuen Trigger ersetzt.
-- Keine bestehenden Reklamationen werden verändert. Keine Demo-Daten nach dieser Migration einspielen.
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

DELIMITER $$
CREATE TRIGGER `qm8dcr_claims_bi` BEFORE INSERT ON `claims`
FOR EACH ROW
BEGIN
    IF NEW.status IN ('closed','archived','rejected') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Neue Reklamation muss vor dem Abschluss den Freigabeprozess durchlaufen.';
    END IF;
END$$

CREATE TRIGGER `qm8dcr_claims_bu` BEFORE UPDATE ON `claims`
FOR EACH ROW
BEGIN
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_review_site BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_submitter BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_reviewer BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_decider BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_decided_at DATETIME DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;

    SELECT state, standort_id, submitted_by, reviewer_user_id, decided_by, decided_at, reopened_at
      INTO v_state, v_review_site, v_submitter, v_reviewer, v_decider, v_decided_at, v_reopened_at
      FROM qm8d_close_reviews WHERE claim_id = OLD.id ORDER BY id DESC LIMIT 1 FOR UPDATE;

    IF NEW.id <> OLD.id THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Die Reklamations-ID darf nicht geaendert werden.';
    END IF;
    IF v_state = 'pending' AND NEW.status <> 'waiting' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Offene Freigabeanfrage zuerst zurueckgeben oder entscheiden.';
    END IF;
    IF NEW.status = 'closed' AND OLD.status <> 'closed' THEN
        IF COALESCE((OLD.status = 'waiting' AND COALESCE(v_state,'') = 'approved'
            AND v_reopened_at IS NULL AND v_review_site IS NOT NULL AND NEW.standort_id = v_review_site
            AND v_decider IS NOT NULL AND v_decider = v_reviewer AND v_decider <> v_submitter
            AND NEW.responsible_user_id IS NOT NULL AND v_decider <> NEW.responsible_user_id
            AND NEW.closed_by IS NOT NULL AND NEW.closed_by = v_decider
            AND NEW.closed_at IS NOT NULL AND NEW.closed_at = v_decided_at),0) = 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Endgueltiger Abschluss nur nach dokumentierter Vier-Augen-Freigabe.';
        END IF;
    END IF;
    IF NEW.status = 'archived' AND OLD.status NOT IN ('closed','rejected','archived') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Archivierung erst nach Abschluss erlaubt.';
    END IF;
    IF NEW.status = 'rejected' AND OLD.status <> 'rejected' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fachliche Ablehnung dokumentieren und Abschlussfreigabe verwenden.';
    END IF;
    IF OLD.status IN ('closed','archived') AND v_state = 'approved' AND v_reopened_at IS NULL THEN
        IF NOT (OLD.status = 'closed' AND NEW.status = 'archived'
            AND (NEW.closed_by <=> OLD.closed_by) AND (NEW.closed_at <=> OLD.closed_at)) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_steps_bi` BEFORE INSERT ON `claim_steps`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = NEW.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = NEW.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_steps_bu` BEFORE UPDATE ON `claim_steps`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    IF NOT (NEW.claim_id <=> OLD.claim_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Datensatz darf nicht in eine andere Reklamation verschoben werden.';
    END IF;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = OLD.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = OLD.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_steps_bd` BEFORE DELETE ON `claim_steps`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = OLD.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = OLD.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_actions_bi` BEFORE INSERT ON `claim_actions`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = NEW.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = NEW.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_actions_bu` BEFORE UPDATE ON `claim_actions`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    IF NOT (NEW.claim_id <=> OLD.claim_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Datensatz darf nicht in eine andere Reklamation verschoben werden.';
    END IF;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = OLD.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = OLD.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_actions_bd` BEFORE DELETE ON `claim_actions`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = OLD.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = OLD.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_files_bi` BEFORE INSERT ON `claim_files`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = NEW.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = NEW.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_files_bu` BEFORE UPDATE ON `claim_files`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    IF NOT (NEW.claim_id <=> OLD.claim_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Datensatz darf nicht in eine andere Reklamation verschoben werden.';
    END IF;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = OLD.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = OLD.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_files_bd` BEFORE DELETE ON `claim_files`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = OLD.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = OLD.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_details_bi` BEFORE INSERT ON `qm8d_claim_details`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = NEW.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = NEW.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_details_bu` BEFORE UPDATE ON `qm8d_claim_details`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    IF NOT (NEW.claim_id <=> OLD.claim_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Datensatz darf nicht in eine andere Reklamation verschoben werden.';
    END IF;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = OLD.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = OLD.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_details_bd` BEFORE DELETE ON `qm8d_claim_details`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = OLD.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = OLD.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_emails_bi` BEFORE INSERT ON `qm8d_claim_emails`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = NEW.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = NEW.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_emails_bu` BEFORE UPDATE ON `qm8d_claim_emails`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    IF NOT (NEW.claim_id <=> OLD.claim_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Datensatz darf nicht in eine andere Reklamation verschoben werden.';
    END IF;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = OLD.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = OLD.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_emails_bd` BEFORE DELETE ON `qm8d_claim_emails`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = OLD.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = OLD.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_groups_bi` BEFORE INSERT ON `claim_group_assignments`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = NEW.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = NEW.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_groups_bu` BEFORE UPDATE ON `claim_group_assignments`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    IF NOT (NEW.claim_id <=> OLD.claim_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Datensatz darf nicht in eine andere Reklamation verschoben werden.';
    END IF;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = OLD.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = OLD.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

CREATE TRIGGER `qm8dcr_groups_bd` BEFORE DELETE ON `claim_group_assignments`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(24) DEFAULT NULL;
    DECLARE v_state VARCHAR(16) DEFAULT NULL;
    DECLARE v_reopened_at DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_state = NULL;
    -- Sperre auf derselben claims-Zeile wie beim Freigeben; serialisiert auch neue Nachweise/Massnahmen.
    SELECT status INTO v_status FROM claims WHERE id = OLD.claim_id FOR UPDATE;
    IF v_status IN ('closed','archived') THEN
        SELECT state, reopened_at INTO v_state, v_reopened_at FROM qm8d_close_reviews
          WHERE claim_id = OLD.claim_id ORDER BY id DESC LIMIT 1 FOR UPDATE;
        IF v_state = 'approved' AND v_reopened_at IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Freigegebener Fall ist gesperrt. Zuerst begruendet wieder oeffnen.';
        END IF;
    END IF;
END$$

DELIMITER ;

-- Kontrolle: Ergebnis muss genau 20 sein.
SELECT COUNT(*) AS qm8d_review_guard_count FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME IN (
    'qm8dcr_claims_bu',
    'qm8dcr_claims_bi',
    'qm8dcr_steps_bi',
    'qm8dcr_steps_bu',
    'qm8dcr_steps_bd',
    'qm8dcr_actions_bi',
    'qm8dcr_actions_bu',
    'qm8dcr_actions_bd',
    'qm8dcr_files_bi',
    'qm8dcr_files_bu',
    'qm8dcr_files_bd',
    'qm8dcr_details_bi',
    'qm8dcr_details_bu',
    'qm8dcr_details_bd',
    'qm8dcr_emails_bi',
    'qm8dcr_emails_bu',
    'qm8dcr_emails_bd',
    'qm8dcr_groups_bi',
    'qm8dcr_groups_bu',
    'qm8dcr_groups_bd'
);
