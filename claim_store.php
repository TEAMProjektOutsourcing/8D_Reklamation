<?php
require_once __DIR__ . '/security_bootstrap.php';

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/step_template_helper.php';
require_once __DIR__ . '/claim_group_helper.php';
require_once __DIR__ . '/qm_helper.php';
require_once __DIR__ . '/includes/8d_extension.php';
require_once __DIR__ . '/includes/8d_email_helper.php';
require_once __DIR__ . '/includes/8d_documents.php';
require_once __DIR__ . '/includes/8d_partner_catalog.php';
require_login();
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    http_response_code(413);
    exit('Die Anfrage konnte nicht eingelesen werden. Bitte Dateigröße und PHP post_max_size prüfen und erneut versuchen.');
}
require_csrf();

if (!can_edit()) {
    http_response_code(403);
    die('Keine Berechtigung.');
}

$db = pdo();
// Eingaben vor dem Start einer Transaktion serverseitig gegen Werk/Bereich/Katalog prüfen.
try {
    eightd_require_decision_schema($db);
    $eightdDetails = eightd_validate($db, $_POST);
    $originalEmail = eightd_mail_payload($_POST, $_FILES);
    $claimDocuments = qm8d_doc_payload($_FILES);
    if ($claimDocuments && !qm8d_doc_schema_ready()) throw new InvalidArgumentException('Fotodoku-Migration fehlt. Bitte Administration informieren.');
    if ($originalEmail !== null && !eightd_mail_ready($db)) throw new InvalidArgumentException('E-Mail-Ablage nicht installiert. Bitte Administration informieren.');
    $standortId = eightd_resolve_location($db,(int)$eightdDetails['site_unit_id'],user_allowed_locations((int)current_user()['id']),locations_enabled());
    if (locations_enabled() && !can_access_location_id($standortId)) throw new InvalidArgumentException('Keine Berechtigung für dieses Werk.');
} catch (InvalidArgumentException $e) {
    flash('danger', $e->getMessage());
    redirect('claim_create.php');
} catch (Throwable $e) {
    error_log('8D-Validierung fehlgeschlagen: ' . $e->getMessage());
    flash('danger', 'Die Eingaben konnten nicht geprüft werden. Bitte die Installation kontrollieren.');
    redirect('claim_create.php');
}
$user = current_user();

$claimType = (string)$eightdDetails['claim_type'];
$allowedTypes = ['customer','supplier','internal'];
if (!in_array($claimType, $allowedTypes, true)) {
    $claimType = 'customer';
}

$shortDescription = trim((string)($_POST['short_description'] ?? ''));
$problemDescription = trim((string)($_POST['problem_description'] ?? '')) ?: null;
$claimDate = (string)($_POST['claim_date'] ?? date('Y-m-d'));
$priority = (string)($_POST['priority'] ?? 'medium');
$responsibleUserId = (string)($_POST['responsible_user_id'] ?? '') !== '' ? (int)$_POST['responsible_user_id'] : null;
$quantity = ($eightdDetails['case_reference_type'] === 'article' && (string)($_POST['quantity_affected'] ?? '') !== '') ? (float)$_POST['quantity_affected'] : null;
$deliveryDate = ($eightdDetails['case_reference_type'] === 'article' && (string)($_POST['delivery_date'] ?? '') !== '') ? (string)$_POST['delivery_date'] : null;
$sourceModule = trim((string)($_POST['source_module'] ?? '')) ?: null;
$sourceNumber = trim((string)($_POST['source_number'] ?? '')) ?: null;
$sourceUrl = trim((string)($_POST['source_url'] ?? '')) ?: null;
if ($sourceUrl !== null && (filter_var($sourceUrl, FILTER_VALIDATE_URL) === false || !in_array(strtolower((string)parse_url($sourceUrl, PHP_URL_SCHEME)), ['http','https'], true))) {
    flash('danger', 'Der Quellenlink muss eine gültige http(s)-URL sein.');
    redirect('claim_create.php');
}
$postedGroupIds = is_array($_POST['group_ids'] ?? null) ? $_POST['group_ids'] : [];
$groupIds = sanitize_group_ids($postedGroupIds, $standortId);
$mandatoryQualityGroupIds = mandatory_quality_group_ids_for_location($standortId);

if (claim_groups_enabled() && !$mandatoryQualityGroupIds) {
    flash('danger', 'Die Pflichtgruppe Qualität ist nicht aktiv oder nicht vorhanden. Bitte zuerst die Gruppenverwaltung prüfen.');
    redirect('claim_create.php');
}

$groupIds = array_values(array_unique(array_merge($groupIds, $mandatoryQualityGroupIds)));

if (locations_enabled() && !can_access_location_id($standortId)) {
    flash('danger', 'Du hast keine Berechtigung für diesen Standort.');
    redirect('claim_create.php');
}

if ($responsibleUserId !== null && locations_enabled()) {
    $availableUserIds = array_map(static fn(array $row): int => (int)$row['id'], get_users_for_select($standortId));
    if (!in_array($responsibleUserId, $availableUserIds, true)) {
        $responsibleUserId = null;
    }
}

if ($shortDescription === '') {
    flash('danger', 'Bitte die Kurzbeschreibung ausfüllen.');
    redirect('claim_create.php');
}

$qm8dWritten = [];
$qm8dCommitted = false;
try {
    $db->beginTransaction();
    $partner = qm8d_partner_resolve($db, $_POST, (int)$standortId, $claimType, (int)$user['id']);
    $partnerName = $partner['name'];

    if (locations_enabled()) {
        $stmt = $db->prepare("INSERT INTO claims
            (claim_number, standort_id, claim_type, partner_name, article_number, article_name, quantity_affected, delivery_date, claim_date, priority, status, short_description, problem_description, responsible_user_id, source_module, source_number, source_url, created_by)
            VALUES ('TEMP', ?, ?, ?, ?, ?, ?, ?, ?, ?, 'new', ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $standortId,
            $claimType,
            $partnerName,
            ($eightdDetails['case_reference_type'] === 'article' ? (trim((string)($_POST['article_number'] ?? '')) ?: null) : null),
            ($eightdDetails['case_reference_type'] === 'article' ? (trim((string)($_POST['article_name'] ?? '')) ?: null) : null),
            $quantity,
            $deliveryDate,
            $claimDate,
            $priority,
            $shortDescription,
            $problemDescription,
            $responsibleUserId,
            $sourceModule,
            $sourceNumber,
            $sourceUrl,
            (int)$user['id'],
        ]);
    } else {
        $stmt = $db->prepare("INSERT INTO claims
            (claim_number, claim_type, partner_name, article_number, article_name, quantity_affected, delivery_date, claim_date, priority, status, short_description, problem_description, responsible_user_id, created_by)
            VALUES ('TEMP', ?, ?, ?, ?, ?, ?, ?, ?, 'new', ?, ?, ?, ?)");
        $stmt->execute([
            $claimType,
            $partnerName,
            ($eightdDetails['case_reference_type'] === 'article' ? (trim((string)($_POST['article_number'] ?? '')) ?: null) : null),
            ($eightdDetails['case_reference_type'] === 'article' ? (trim((string)($_POST['article_name'] ?? '')) ?: null) : null),
            $quantity,
            $deliveryDate,
            $claimDate,
            $priority,
            $shortDescription,
            $problemDescription,
            $responsibleUserId,
            (int)$user['id'],
        ]);
    }

    $claimId = (int)$db->lastInsertId();
    qm_save_claim_fields($db, $claimId, eightd_legacy_qm_post($_POST));
    eightd_save_claim($db, $claimId, $eightdDetails);
    $claimNumber = next_claim_number($claimId, $standortId);
    if ($originalEmail !== null) eightd_mail_save($db, $claimId, (int)$user['id'], $originalEmail);
    qm8d_doc_save($db,$claimId,(int)$user['id'],$claimDocuments,$qm8dWritten);

    $upd = $db->prepare('UPDATE claims SET claim_number = ? WHERE id = ?');
    $upd->execute([$claimNumber, $claimId]);

    create_claim_steps_from_templates(
        $db,
        $claimId,
        (int)$user['id'],
        (string)($problemDescription ?? '')
    );


    $groupAutomation = ['actions_created' => 0, 'emails_sent' => 0, 'emails_failed' => 0];
    if ($groupIds) {
        save_claim_group_assignments($claimId, $groupIds, (int)$user['id']);
        $groupNames = claim_group_names_for_claim($claimId);
        $groupAutomation = claim_group_handle_claim_created($claimId, $groupIds, (int)$user['id']);
    } else {
        $groupNames = '';
    }

    $historyDetails = $claimNumber . ' wurde angelegt.' . ($sourceNumber ? "\nQuelle: " . ($sourceModule ?: 'unbekannt') . ' · ' . $sourceNumber : '');


    if ($groupNames !== '') {
        $historyDetails .= "\nGruppen: " . $groupNames;
        $historyDetails .= "\nE-Mails gesendet: " . (int)($groupAutomation['emails_sent'] ?? 0);
        if ((int)($groupAutomation['emails_failed'] ?? 0) > 0) {
            $historyDetails .= "\nE-Mails fehlgeschlagen: " . (int)$groupAutomation['emails_failed'];
        }
    }
    if ($originalEmail !== null) $historyDetails .= "\nOriginal-E-Mail hinterlegt.";
    if ($claimDocuments) $historyDetails .= "\n".count($claimDocuments)." Dokument(e) ohne D-Zuordnung hinterlegt.";
    if ($partner['saved']) $historyDetails .= "\nPartner für die Auswahlliste übernommen: ".$partnerName;
    log_history($claimId, 'Reklamation erstellt', $historyDetails);

    $db->commit();
    $qm8dCommitted = true;
    flash('success', 'Reklamation wurde erstellt.' . ($partner['saved'] ? ' Der Partner steht jetzt in der Auswahlliste zur Verfügung.' : ''));
    redirect('claim_view.php?id=' . $claimId);
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if (!$qm8dCommitted) qm8d_doc_cleanup($qm8dWritten);
    if ($e instanceof Qm8dPartnerException) {
        flash('danger', $e->getMessage());
        redirect('claim_create.php');
    }
    if (APP_DEBUG) {
        die('Fehler: ' . e($e->getMessage()));
    }
    flash('danger', 'Reklamation konnte nicht erstellt werden.');
    redirect('claim_create.php');
}
