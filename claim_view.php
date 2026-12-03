<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/claim_group_helper.php';
require_once __DIR__ . '/qm_helper.php';
require_once __DIR__ . '/analytics_access_helper.php';
require_once __DIR__ . '/includes/8d_extension.php';
require_once __DIR__ . '/includes/8d_documents.php';
require_once __DIR__ . '/includes/8d_close_review.php';
require_once __DIR__ . '/includes/8d_partner_catalog.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    redirect('claims.php');
}

$db = pdo();
require_claim_access($id);

$stmt = $db->prepare("SELECT c.*, u.name AS responsible_name, creator.name AS creator_name
    FROM claims c
    LEFT JOIN users u ON u.id = c.responsible_user_id
    LEFT JOIN users creator ON creator.id = c.created_by
    WHERE c.id = ?");
$stmt->execute([$id]);
$claim = $stmt->fetch();

if (!$claim) {
    http_response_code(404);
    die('Reklamation nicht gefunden.');
}

$eightdCatalog = eightd_catalog($db);
$ext = eightd_claim_detail($db, $id);
$fmt = static fn($v) => htmlspecialchars((string)($v===null || $v===''?'-':$v),ENT_QUOTES,'UTF-8');
$yesNo=['yes'=>'Ja','no'=>'Nein','unknown'=>'Noch ungeklärt'];
$statusLabels=['open'=>'Noch ungeklärt','suspected'=>'Vermutet','confirmed'=>'Bestätigt'];
$channelLabels=['email'=>'E-Mail','phone'=>'Telefon','customer_portal'=>'Kundenportal','internal_detection'=>'Interne Feststellung','workbench'=>'Workbench','other'=>'Sonstige'];

$claimPriority = (string)($claim['priority'] ?? 'medium');
$claimProcessingMap = [
    'low' => ['label' => '10 Tage (2 Arbeitswochen)', 'days' => 10],
    'medium' => ['label' => '7 Tage', 'days' => 7],
    'high' => ['label' => '5 Tage', 'days' => 5],
    'critical' => ['label' => '2 Tage', 'days' => 2],
];
$claimProcessingLabel = $claimProcessingMap[$claimPriority]['label'] ?? $claimProcessingMap['medium']['label'];
$claimProcessingDays = (int)($claimProcessingMap[$claimPriority]['days'] ?? 7);
$defaultActionDueDate = date('Y-m-d', strtotime('+' . $claimProcessingDays . ' days'));

$stepsStmt = $db->prepare('SELECT * FROM claim_steps WHERE claim_id = ? ORDER BY step_key');
$stepsStmt->execute([$id]);
$steps = $stepsStmt->fetchAll();

$claimViewUser = current_user();
$claimViewUserId = (int)($claimViewUser['id'] ?? 0);
$claimViewUserRole = (string)($claimViewUser['role'] ?? '');
// v1.6 – Eine Freigabe ist an den konkret zugewiesenen Prüfer gebunden.
$qm8dReviewReady = qm8d_review_ready($db);
$qm8dReview = null; $qm8dConfiguredUser = null; $qm8dAssignedUser = null;
$qm8dSubmittedUser = null; $qm8dDecisionUser = null;
$qm8dPending = false; $qm8dFinal = false; $qm8dCanReview = false;
$qm8dCanSubmit = false; $qm8dCanWithdraw = false; $qm8dCanRetryRequest = false; $qm8dCanRetryDecision = false; $qm8dConfigOk = false;
$claimViewIsClosed = qm8d_review_is_terminal((string)$claim['status']);
if ($qm8dReviewReady) {
    try {
        $qm8dSite = (int)($claim['standort_id'] ?? 0);
        $qm8dReview = qm8d_review_latest($db, $id);
        $qm8dConfiguredUser = qm8d_review_configured_user($db, $qm8dSite, false, (int)($claim['responsible_user_id'] ?? 0));
        $qm8dConfigOk = qm8d_review_email_valid($qm8dConfiguredUser)
            && qm8d_review_user_at_site($db, $qm8dConfiguredUser, $qm8dSite)
            && (int)$qm8dConfiguredUser['id'] !== (int)($claim['responsible_user_id'] ?? 0);
        $qm8dPending = $qm8dReview && $qm8dReview['state'] === 'pending';
        $qm8dFinal = $qm8dReview && $qm8dReview['state'] === 'approved' && !$qm8dReview['reopened_at'] && $claimViewIsClosed;
        $qm8dCanReview = $qm8dPending && (string)$claim['status'] === 'waiting'
            && qm8d_review_is_reviewer($claim,$qm8dReview,$claimViewUser??[])
            && qm8d_review_user_at_site($db,$claimViewUser,$qm8dSite);
        $qm8dCanSubmit = !$qm8dPending && !$claimViewIsClosed && $qm8dConfigOk
            && qm8d_review_is_submitter($claim,$claimViewUser??[])
            && qm8d_review_email_valid($claimViewUser) && qm8d_review_user_at_site($db,$claimViewUser,$qm8dSite);
        if ($qm8dReview) {
            $qm8dAssignedUser = qm8d_review_user($db,(int)$qm8dReview['reviewer_user_id']);
            $qm8dSubmittedUser = qm8d_review_user($db,(int)$qm8dReview['submitted_by']);
            $qm8dDecisionUser = qm8d_review_user($db,(int)($qm8dReview['decided_by']??0));
            $qm8dIsResponsible = qm8d_review_is_submitter($claim,$claimViewUser??[]);
            $qm8dCanWithdraw = $qm8dPending && can_edit() && ($qm8dIsResponsible || is_admin() || $claimViewUserId===(int)$qm8dReview['submitted_by']);
            $qm8dCanRetryRequest = $qm8dPending && ($qm8dCanWithdraw || $qm8dCanReview);
            $qm8dCanRetryDecision = can_edit() && ($qm8dIsResponsible || is_admin() || in_array($claimViewUserId,[(int)$qm8dReview['submitted_by'],(int)($qm8dReview['decided_by']??0)],true));
        }
    } catch (Throwable $e) {
        error_log('8D Abschlussfreigabe Ansicht: '.$e->getMessage());
        $qm8dReviewReady=false;$qm8dCanSubmit=false;$qm8dCanReview=false;$qm8dCanWithdraw=false;$qm8dCanRetryRequest=false;$qm8dCanRetryDecision=false;
    }
}
$claimViewCanEdit = can_edit() && !$qm8dFinal && !$qm8dCanReview;
$claimViewCanSeeAllActions = ($claimViewUserRole === 'admin') || $qm8dCanReview;

$actionsWhereSql = 'WHERE a.claim_id = ?';
$actionsParams = [$id];

if (!$claimViewCanSeeAllActions) {
    // Normale User sehen in der Reklamation nur ihre eigenen Maßnahmen.
    // Die Reklamation selbst kann über Verantwortung/Gruppe sichtbar sein,
    // aber fremde Maßnahmen bleiben ausgeblendet.
    $actionsWhereSql .= ' AND a.responsible_user_id = ?';
    $actionsParams[] = $claimViewUserId;
}

$actionsStmt = $db->prepare("SELECT a.*, u.name AS responsible_name, u.email AS responsible_email, creator.name AS created_by_name
    FROM claim_actions a
    LEFT JOIN users u ON u.id = a.responsible_user_id
    LEFT JOIN users creator ON creator.id = a.created_by
    " . $actionsWhereSql . "
    ORDER BY FIELD(a.status, 'open','in_progress','done','cancelled'), a.due_date ASC, a.created_at DESC");
$actionsStmt->execute($actionsParams);
$actions = $actionsStmt->fetchAll();

$filesStmt = $db->prepare("SELECT f.*, u.name AS uploaded_by_name
    FROM claim_files f
    LEFT JOIN users u ON u.id = f.uploaded_by
    WHERE f.claim_id = ?
    ORDER BY f.created_at DESC");
$filesStmt->execute([$id]);
$files = $filesStmt->fetchAll();

$fileMetaEnabled = db_column_exists('claim_files', 'step_key') && db_column_exists('claim_files', 'category') && db_column_exists('claim_files', 'caption');

$imageFiles = [];
$otherFiles = [];
$stepImageFiles = [];
$stepOtherFiles = [];
$generalImageFiles = [];
$generalOtherFiles = [];

foreach ($files as $fileRow) {
    $isImage = is_image_mime($fileRow['mime_type'] ?? null);
    $rawStepKey = $fileMetaEnabled ? strtoupper(trim((string)($fileRow['step_key'] ?? ''))) : '';
    $hasStepAssignment = $rawStepKey !== '' && array_key_exists($rawStepKey, claim_step_definitions());

    if ($isImage) {
        $imageFiles[] = $fileRow;
        if ($hasStepAssignment) {
            $stepImageFiles[$rawStepKey][] = $fileRow;
        } else {
            $generalImageFiles[] = $fileRow;
        }
    } else {
        $otherFiles[] = $fileRow;
        if ($hasStepAssignment) {
            $stepOtherFiles[$rawStepKey][] = $fileRow;
        } else {
            $generalOtherFiles[] = $fileRow;
        }
    }
}

$assignedImageCount = count($imageFiles) - count($generalImageFiles);
$assignedOtherFileCount = count($otherFiles) - count($generalOtherFiles);

$historyStmt = $db->prepare("SELECT h.*, u.name AS user_name
    FROM claim_history h
    LEFT JOIN users u ON u.id = h.user_id
    WHERE h.claim_id = ?
    ORDER BY h.created_at DESC");
$historyStmt->execute([$id]);
$history = $historyStmt->fetchAll();

$users = get_users_for_select(isset($claim['standort_id']) ? (int)$claim['standort_id'] : null);
$claimGroups = claim_groups_for_claim($id);

function claim_view_group_is_quality(array $group): bool
{
    $name = strtolower((string)($group['name'] ?? ''));

    return strpos($name, 'qualität') !== false
        || strpos($name, 'qualitaet') !== false
        || strpos($name, 'quality') !== false;
}

$allClaimGroups = function_exists('active_claim_groups_for_select')
    ? active_claim_groups_for_select(isset($claim['standort_id']) ? (int)$claim['standort_id'] : null)
    : [];

$assignedGroupIds = array_map('intval', array_column($claimGroups, 'id'));

$qmFieldsEnabled = false;
$qmClaimLabels = [];
$qmSimilarClaims = [];
$qmRepeatLevel = 'green';

try {
    $qmFieldsEnabled = qm_claim_fields_enabled();
    $qmClaimLabels = $qmFieldsEnabled ? qm_claim_labels($claim) : [];
    $qmSimilarClaims = $qmFieldsEnabled ? qm_find_similar_claims($db, $claim, 90, 8) : [];
    $qmRepeatLevel = qm_repeat_level($qmSimilarClaims);
} catch (Throwable $e) {
    error_log('QM Block in claim_view fehlgeschlagen: ' . $e->getMessage());
}

$claimSourceUrl = trim((string)($claim['source_url'] ?? ''));
$claimSourceLinkValid = filter_var($claimSourceUrl, FILTER_VALIDATE_URL)
    && in_array(strtolower((string)parse_url($claimSourceUrl, PHP_URL_SCHEME)), ['http', 'https'], true);

$qmAiAnalysis = null;
$qmAiSimilarities = [];

try {
    $qmAiAnalysis = qm_latest_ai_analysis($db, $id);
    $qmAiSimilarities = qm_latest_ai_similarities($db, $id);
} catch (Throwable $e) {
    error_log('QM KI-Light Block in claim_view fehlgeschlagen: ' . $e->getMessage());
}

$qmAiFeedbackRows = [];

try {
    $qmAiFeedbackRows = qm_latest_ai_feedback($db, $id);
} catch (Throwable $e) {
    error_log('QM Feedback Block in claim_view fehlgeschlagen: ' . $e->getMessage());
}


$doneCount = 0;
$firstUnfinishedIndex = null;
$inProgressIndex = null;
$unfinishedD1Index = null;

foreach ($steps as $index => $step) {
    if ($step['status'] === 'done') {
        $doneCount++;
        continue;
    }
    $firstUnfinishedIndex ??= $index;
    if ($step['step_key'] === 'D1') {
        $unfinishedD1Index = $index;
    }
    if ($step['status'] === 'in_progress' && $inProgressIndex === null) {
        $inProgressIndex = $index;
    }
}

$stepCount = count($steps);
$progress = $stepCount > 0 ? (int)round($doneCount / $stepCount * 100) : 0;

$currentStepIndex = $unfinishedD1Index ?? $inProgressIndex ?? $firstUnfinishedIndex ?? max(0, $stepCount - 1);

$trackProgress = $stepCount > 1 ? (int)round(($currentStepIndex / ($stepCount - 1)) * 100) : 0;

// Abschlussprüfung: unabhängig von der sichtbaren Maßnahmenliste immer alle offenen Maßnahmen prüfen.
$claimCloseUnfinishedSteps = array_values(array_filter(
    $steps,
    static fn(array $step): bool => (string)($step['status'] ?? '') !== 'done'
));

$claimCloseBlockingActions = [];
try {
    $claimCloseBlockingStmt = $db->prepare("SELECT
            a.id,
            a.title,
            a.status,
            a.due_date,
            COALESCE(NULLIF(u.name, ''), 'Nicht zugewiesen') AS responsible_name
        FROM claim_actions a
        LEFT JOIN users u ON u.id = a.responsible_user_id
        WHERE a.claim_id = ?
          AND (a.status NOT IN ('done', 'cancelled') OR a.status IS NULL)
        ORDER BY
            CASE WHEN a.due_date IS NULL THEN 1 ELSE 0 END,
            a.due_date ASC,
            a.created_at ASC");
    $claimCloseBlockingStmt->execute([$id]);
    $claimCloseBlockingActions = $claimCloseBlockingStmt->fetchAll();
} catch (Throwable $e) {
    error_log('Abschlussprüfung in claim_view fehlgeschlagen: ' . $e->getMessage());
    $claimCloseBlockingActions[]=['title'=>'Maßnahmenprüfung fehlgeschlagen','responsible_name'=>'Administration informieren'];
}

$qm8dStepCounts = array_count_values(array_map(static fn(array $step): string => (string)$step['step_key'], $steps));
for ($qm8dD=1;$qm8dD<=8;$qm8dD++) {
    $qm8dKey='D'.$qm8dD;
    if (($qm8dStepCounts[$qm8dKey]??0)!==1) $claimCloseUnfinishedSteps[]=['step_key'=>$qm8dKey,'title'=>'Fehlender oder doppelter D-Schritt'];
}
$claimCloseReady = $qm8dCanSubmit && !$claimCloseUnfinishedSteps && !$claimCloseBlockingActions;
$claimCloseAutoOpen = $qm8dCanSubmit && (string)($_GET['close_dialog'] ?? '') === '1';

$claimViewIsClosed = in_array((string)$claim['status'], ['closed', 'rejected', 'archived'], true);
$claimViewTone = 'dark';
if (!$claimViewIsClosed) {
    if ((string)$claim['status'] === 'overdue' || (string)$claim['priority'] === 'critical') {
        $claimViewTone = 'red';
    } elseif ((string)$claim['status'] === 'waiting' || (string)$claim['priority'] === 'high') {
        $claimViewTone = 'yellow';
    }
}

function claim_view_action_tone(array $action): string
{
    if (in_array((string)($action['status'] ?? ''), ['done', 'cancelled'], true)) {
        return 'dark';
    }

    $level = action_traffic_level($action);
    return $level === 'red' ? 'red' : ($level === 'yellow' ? 'yellow' : 'dark');
}

function claim_view_info(string $title, string $text, string $example = ''): string
{
    return '<span class="claimview-info-wrap no-print">'
        . '<button type="button" class="claimview-info-icon" aria-label="Erklärung zu ' . e($title) . ' anzeigen" aria-expanded="false"'
        . ' data-cv-title="' . e($title) . '" data-cv-info="' . e($text) . '"'
        . ($example !== '' ? ' data-cv-example="' . e($example) . '"' : '')
        . '>i</button></span>';
}

$eightdFieldHelp = [
    'case_reference_type' => ['Bezug des Vorfalls', 'Gibt an, ob der Vorfall einen Artikel betrifft oder ohne Artikelbezug erfasst wird.'],
    'article_reference' => ['Charge / Referenz', 'Referenz oder Charge des betroffenen Artikels.'],
    'delivery_note' => ['Lieferschein', 'Nummer des zugehörigen Lieferscheins.'],
];
if (is_file(__DIR__ . '/includes/8d_field_help.php')) {
    $customFieldHelp = require __DIR__ . '/includes/8d_field_help.php';
    if (is_array($customFieldHelp)) {
        $eightdFieldHelp = array_replace($eightdFieldHelp, $customFieldHelp);
    }
}
require __DIR__ . '/header.php';
?>

<style>
.claim-layout { align-items:flex-start; }
.claim-main, .claim-side { min-width:0; }
.claim-main > .card,
.claim-side .card,
.claimview-card,
.qm-card {
    border:1px solid rgba(15,23,42,.11) !important;
    border-radius:22px !important;
    background:rgba(255,255,255,.94);
    box-shadow:0 12px 34px rgba(15,23,42,.065);
    overflow:hidden;
}
.claim-main > .card .card-header,
.claim-side .card .card-header,
.claimview-card .card-header,
.qm-card .card-header {
    border-bottom:1px solid rgba(15,23,42,.08) !important;
    background:rgba(255,255,255,.94) !important;
}
.claim-side-sticky { position:sticky; top:88px; }

.claimview-hero {
    --cv-accent:#1f2937;
    position:relative;
    overflow:hidden;
    padding:1.05rem 1.15rem;
    margin-bottom:1rem !important;
    border:2px solid var(--cv-accent);
    border-radius:24px;
    background:
        radial-gradient(circle at var(--cv-x,84%) var(--cv-y,18%), rgba(13,110,253,.12), transparent 28%),
        linear-gradient(145deg,rgba(255,255,255,.99),rgba(247,249,252,.95));
    box-shadow:0 14px 38px rgba(15,23,42,.075);
}
.claimview-hero::after {
    content:""; position:absolute; width:180px; height:180px; right:-70px; bottom:-105px;
    border-radius:50%; background:color-mix(in srgb,var(--cv-accent) 8%,transparent); pointer-events:none;
}
.claimview-tone-dark { --cv-accent:#20252b; }
.claimview-tone-yellow { --cv-accent:#c68a00; }
.claimview-tone-red { --cv-accent:#dc3545; }
.claimview-hero.claimview-tone-red { animation:claimviewRedPulse 2.8s ease-in-out infinite; }
@keyframes claimviewRedPulse {
    0%,100% { box-shadow:0 14px 38px rgba(15,23,42,.075),0 0 0 0 rgba(220,53,69,.03); }
    50% { box-shadow:0 16px 42px rgba(15,23,42,.085),0 0 0 5px rgba(220,53,69,.10); }
}

.claimview-heading-line { display:flex; align-items:center; flex-wrap:wrap; gap:.38rem; }
.claimview-hero .claim-title { letter-spacing:-.025em; }
.claimview-hero-actions { display:flex; flex-wrap:wrap; gap:.5rem; }
.claimview-hero-actions .btn { min-height:42px; border-radius:12px; }

.eightd-progress-card {
    border:1px solid rgba(15,23,42,.11) !important;
    border-radius:22px !important;
    box-shadow:0 12px 34px rgba(15,23,42,.06);
    background:linear-gradient(145deg,#fff,#f8faff);
}
.eightd-progress-card .card-body { padding:1.05rem 1.15rem; }
.eightd-status-form .form-select,.eightd-status-form .btn { min-height:42px; }

.claimview-section-title { display:flex; align-items:center; flex-wrap:wrap; gap:.4rem; }
.claimview-facts { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,12rem),1fr)); gap:.65rem 1rem; }
.claimview-overview-facts { grid-template-columns:repeat(auto-fit,minmax(min(100%,10rem),1fr)); }
.claimview-facts dt,.claimview-compact-list dt { font-size:.85rem; color:#526070; }
.claimview-facts dd,.claimview-compact-list dd { margin:0; overflow-wrap:anywhere; }
.claimview-facts dd { font-weight:600; }
.claimview-overview-sections { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,15rem),1fr)); gap:.8rem 1.2rem; }
.claimview-overview-sections,.claimview-overview-notes { border-top:1px solid #e3e8ee; margin-top:.75rem; padding-top:.65rem; }
.claimview-overview-heading { font-size:.9rem; font-weight:700; margin-bottom:.35rem; }
.claimview-compact-list > div { display:flex; align-items:baseline; flex-wrap:wrap; gap:.1rem .5rem; margin-bottom:.2rem; font-size:.88rem; }
.claimview-compact-list dd { min-width:0; }
.claimview-overview-notes > div { display:grid; grid-template-columns:minmax(8rem,10rem) minmax(0,1fr); }
@media (max-width: 575.98px) {
    .claimview-overview-notes > div { grid-template-columns:1fr; margin-bottom:.45rem; }
}
.claimview-step-context { padding:.8rem; border:1px solid #e3e8ee; border-radius:12px; background:#f8fafc; }

#stepsAccordion { padding:.75rem; background:#f8fafc; }
.claim-step-item {
    margin-bottom:.7rem;
    border:2px solid rgba(32,37,43,.82) !important;
    border-radius:17px !important;
    overflow:hidden;
    background:#fff;
    box-shadow:0 7px 20px rgba(15,23,42,.045);
}
.claim-step-item:last-child { margin-bottom:0; }
.claim-step-item.is-current-step,
.claim-step-item.is-step-in_progress { border-color:#0d6efd !important; }
.claim-step-item.is-step-done { border-color:#20252b !important; }
.claim-step-item .accordion-button { padding:1rem 1.05rem; background:#fff; box-shadow:none !important; }
.claim-step-item.is-current-step .accordion-button { background:rgba(13,110,253,.045); }
.claim-step-item .accordion-body { padding:1rem 1.05rem 1.15rem; border-top:1px solid rgba(15,23,42,.07); }
.claim-step-item textarea.form-control { min-height:155px; }
.step-file-section { padding:.9rem; border:1px solid rgba(15,23,42,.08); border-radius:15px; background:#fbfcfe; }

#actions > .card { border:0 !important; box-shadow:none !important; background:transparent; overflow:visible; }
#actions > .card > .card-header {
    border:1px solid rgba(15,23,42,.11) !important; border-radius:18px; margin-bottom:.55rem; padding:.9rem 1rem;
    box-shadow:0 8px 24px rgba(15,23,42,.05);
}
.action-table { border-collapse:separate; border-spacing:0 .68rem; }
.action-table thead th { border:0; background:transparent; color:#64748b; font-size:.78rem; text-transform:uppercase; letter-spacing:.035em; padding:.35rem .65rem; }
.action-table tbody tr { --cv-action:#20252b; }
.action-table tbody tr.claimview-action-yellow { --cv-action:#c68a00; }
.action-table tbody tr.claimview-action-red { --cv-action:#dc3545; animation:claimviewActionPulse 2.8s ease-in-out infinite; }
.action-table tbody td {
    background:#fff !important; border-top:2px solid var(--cv-action) !important; border-bottom:2px solid var(--cv-action) !important;
    padding:.8rem .7rem; vertical-align:middle;
}
.action-table tbody td:first-child { border-left:2px solid var(--cv-action) !important; border-radius:15px 0 0 15px; }
.action-table tbody td:last-child { border-right:2px solid var(--cv-action) !important; border-radius:0 15px 15px 0; }
.action-table tbody tr:hover td { background:#fbfcfe !important; }
.action-table tbody tr.claimview-action-red td:nth-child(5),
.action-table tbody tr.claimview-action-red td:nth-child(5) * { color:#b4232f !important; }
.action-table tbody tr.claimview-action-yellow td:nth-child(5),
.action-table tbody tr.claimview-action-yellow td:nth-child(5) * { color:#8a6100 !important; }
.action-table tbody tr.claimview-action-dark td:nth-child(5),
.action-table tbody tr.claimview-action-dark td:nth-child(5) * { color:#16191d !important; }
@keyframes claimviewActionPulse {
    0%,100% { filter:drop-shadow(0 0 0 rgba(220,53,69,0)); }
    50% { filter:drop-shadow(0 0 5px rgba(220,53,69,.18)); }
}
.action-table .btn { border-radius:10px; }

.claim-side .photo-card,
.step-file-section .photo-card { border:1px solid rgba(15,23,42,.10); border-radius:15px; overflow:hidden; }
.claim-side .list-group-item { border-radius:13px !important; border:1px solid rgba(15,23,42,.09) !important; margin-bottom:.5rem; }
.audit-timeline-content { border:1px solid rgba(15,23,42,.08); border-radius:13px; padding:.72rem .8rem; background:#fbfcfe; }

.claimview-info-wrap { display:inline-flex; align-items:center; flex:0 0 auto; }
.claimview-info-icon {
    width:21px; height:21px; padding:0; border:1px solid rgba(13,110,253,.28); border-radius:50%;
    background:rgba(13,110,253,.07); color:#0b5ed7; display:inline-flex; align-items:center; justify-content:center;
    font-size:.73rem; font-weight:900; line-height:1; cursor:pointer; transition:.18s ease;
}
.claimview-info-icon:hover,.claimview-info-icon:focus-visible { transform:translateY(-1px); background:rgba(13,110,253,.13); outline:none; box-shadow:0 5px 14px rgba(13,110,253,.14); }
.claimview-info-backdrop { position:fixed; inset:0; z-index:12040; background:rgba(15,23,42,.40); backdrop-filter:blur(2px); display:none; }
.claimview-info-backdrop.is-open { display:block; }
.claimview-info-popover {
    position:fixed; z-index:12050; width:min(410px,calc(100vw - 24px)); max-height:min(70vh,600px); overflow:hidden;
    border:1px solid rgba(255,255,255,.14); border-radius:20px; background:rgba(17,24,39,.98); color:#f8fafc;
    box-shadow:0 30px 80px rgba(0,0,0,.32); opacity:0; visibility:hidden; pointer-events:none; transform:translateY(6px) scale(.985); transition:.18s ease;
}
.claimview-info-popover.is-open { opacity:1; visibility:visible; pointer-events:auto; transform:none; }
.claimview-info-head { display:grid; grid-template-columns:1fr auto; align-items:start; gap:.8rem; padding:1rem 1rem .65rem; border-bottom:1px solid rgba(255,255,255,.09); }
.claimview-info-kicker { color:#93c5fd; font-size:.7rem; font-weight:800; letter-spacing:.08em; text-transform:uppercase; }
.claimview-info-title { margin-top:.12rem; font-weight:800; }
.claimview-info-close { width:38px; height:38px; border:0; border-radius:50%; background:rgba(255,255,255,.09); color:#fff; font-size:1.2rem; }
.claimview-info-body { padding:.85rem 1rem 1rem; overflow:auto; max-height:calc(min(70vh,600px) - 70px); }
.claimview-info-body p { margin:0 0 .7rem; color:#dbe4ef; line-height:1.55; }
.claimview-info-example { padding:.75rem .8rem; border-radius:13px; background:rgba(59,130,246,.13); border:1px solid rgba(96,165,250,.2); color:#e5edf7; }
body.claimview-info-open { overflow:hidden; }

.claim-step-pending-files {
    padding: .9rem;
    border: 1px dashed rgba(13,110,253,.26);
    border-radius: 16px;
    background: linear-gradient(180deg, rgba(239,246,255,.72), rgba(248,250,252,.82));
}
.claim-step-preview-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: .7rem;
}
.claim-step-preview-card {
    position: relative;
    min-width: 0;
    overflow: hidden;
    border: 1px solid rgba(15,23,42,.10);
    border-radius: 14px;
    background: #fff;
    box-shadow: 0 7px 18px rgba(15,23,42,.06);
}
.claim-step-preview-media {
    height: 112px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    background: #f1f5f9;
}
.claim-step-preview-media img { width: 100%; height: 100%; object-fit: cover; display: block; }
.claim-step-preview-fileicon { font-size: 2rem; line-height: 1; }
.claim-step-preview-meta { padding: .6rem .65rem .7rem; min-width: 0; }
.claim-step-preview-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: .78rem; font-weight: 750; color: #1f2937; }
.claim-step-preview-size { margin-top: .16rem; color: #64748b; font-size: .69rem; }
.claim-step-preview-remove {
    position: absolute; top: .42rem; right: .42rem; width: 29px; height: 29px; padding: 0;
    display: inline-flex; align-items: center; justify-content: center; border: 0; border-radius: 50%;
    background: rgba(17,24,39,.82); color: #fff; font-size: 1rem; line-height: 1;
    box-shadow: 0 5px 14px rgba(15,23,42,.18);
}
.claim-step-preview-remove:hover,.claim-step-preview-remove:focus-visible { background: #111827; outline: 2px solid rgba(255,255,255,.9); }
.claim-step-upload-saved-note { padding: .55rem .7rem; border-radius: 11px; background: #f8fafc; border: 1px solid rgba(15,23,42,.06); }

.claimview-reveal-target { transition:opacity .5s ease,transform .5s cubic-bezier(.2,.7,.2,1); }
html.claimview-reveal-ready .claimview-reveal-target:not(.is-visible) { opacity:0; transform:translateY(13px); }

@media (max-width: 1199.98px) {
    .claim-side-sticky { position:static; }
}
@media (max-width: 991.98px) {
    .claimview-hero { padding:1rem; }
    .claimview-hero > div:first-child { width:100%; }
    .claimview-hero-actions { width:100%; margin-top:.75rem; }
    .claimview-hero-actions .btn { flex:1; justify-content:center; }
}
@media (max-width: 767.98px) {
    .claimview-hero { border-radius:20px; padding:.9rem; }
    .claimview-hero .claim-title { font-size:1.35rem; line-height:1.18; }
    .claim-main > .card,.claim-side .card,.claimview-card,.qm-card,.eightd-progress-card { border-radius:18px !important; }
    #stepsAccordion { padding:.55rem; }
    .claim-step-item { border-radius:15px !important; }
    .claim-step-item .accordion-button { padding:.85rem; align-items:flex-start; flex-wrap:wrap; }
    .claim-step-item .step-header-status { margin-left:0 !important; width:100%; padding-left:2.25rem; margin-top:.35rem; }
    .claim-step-item .accordion-body { padding:.85rem; }
    .step-upload-form > [class*="col-"] { width:100%; }
    .claim-main .form-control,.claim-main .form-select,.claim-side .form-control,.claim-side .form-select { font-size:16px; min-height:46px; }
    .action-table thead { display:none; }
    .action-table,.action-table tbody { display:block; width:100%; }
    .action-table tbody { padding:.3rem 0; }
    .action-table tbody tr { display:block; margin-bottom:.8rem; border:2px solid var(--cv-action); border-radius:16px; overflow:hidden; background:#fff; }
    .action-table tbody td { display:grid; grid-template-columns:92px minmax(0,1fr); gap:.6rem; border:0 !important; border-bottom:1px solid rgba(15,23,42,.07) !important; border-radius:0 !important; padding:.7rem .8rem; text-align:left !important; }
    .action-table tbody td:last-child { border-bottom:0 !important; display:block; }
    .action-table tbody td::before { color:#64748b; font-size:.72rem; font-weight:800; text-transform:uppercase; letter-spacing:.03em; }
    .action-table tbody td:nth-child(1)::before { content:"Ampel"; }
    .action-table tbody td:nth-child(2)::before { content:"D-Schritt"; }
    .action-table tbody td:nth-child(3)::before { content:"Maßnahme"; }
    .action-table tbody td:nth-child(4)::before { content:"Verantwortlich"; }
    .action-table tbody td:nth-child(5)::before { content:"Frist"; }
    .action-table tbody td:nth-child(6)::before { content:"Status"; }
    .action-table tbody td:nth-child(7)::before { content:"Aktionen"; display:block; margin-bottom:.55rem; }
    .action-table tbody td:nth-child(7) .btn,.action-table tbody td:nth-child(7) form { margin:.18rem .15rem .18rem 0; }
    .action-table tbody td:nth-child(7) .btn { min-height:42px; }
    .claimview-info-popover { left:10px !important; right:10px !important; bottom:max(10px,env(safe-area-inset-bottom)) !important; top:auto !important; width:auto; max-height:calc(100dvh - 70px); border-radius:22px; }
    .claimview-info-body { max-height:calc(100dvh - 145px); }
    .claimview-info-backdrop { display:none; }
    .claimview-info-backdrop.is-open { display:block; }
}

.action-table tbody tr.claimview-action-dark td:first-child .bg-success { background:#20252b !important; color:#fff !important; }
@media (max-width: 767.98px) {
    .claimview-similar-table thead { display:none; }
    .claimview-similar-table,.claimview-similar-table tbody { display:block; width:100%; }
    .claimview-similar-table tbody { padding:.65rem; }
    .claimview-similar-table tbody tr { display:block; border:1px solid rgba(15,23,42,.12); border-radius:15px; padding:.25rem .75rem; margin-bottom:.65rem; background:#fff; }
    .claimview-similar-table tbody td { display:grid; grid-template-columns:92px minmax(0,1fr); gap:.55rem; padding:.6rem 0; border:0; border-bottom:1px solid rgba(15,23,42,.07); text-align:left !important; }
    .claimview-similar-table tbody td:last-child { border-bottom:0; }
    .claimview-similar-table tbody td::before { color:#64748b; font-size:.72rem; font-weight:800; text-transform:uppercase; }
    .claimview-similar-table tbody td:nth-child(1)::before { content:"Reklamation"; }
    .claimview-similar-table tbody td:nth-child(2)::before { content:"Fehlerbild"; }
    .claimview-similar-table tbody td:nth-child(3)::before { content:"Bereich"; }
    .claimview-similar-table tbody td:nth-child(4)::before { content:"Ähnlichkeit"; }
}

@media (prefers-reduced-motion: reduce) {
    .claimview-hero.claimview-tone-red,.action-table tbody tr.claimview-action-red { animation:none !important; }
    .claimview-reveal-target,.claimview-info-popover,.claimview-info-icon { transition:none !important; transform:none !important; }
    html.claimview-reveal-ready .claimview-reveal-target:not(.is-visible) { opacity:1; transform:none; }
}
@media print {
    .claim-layout { display:block; }
    .claim-main,.claim-side { width:100% !important; }
    .claimview-info-popover,.claimview-info-backdrop { display:none !important; }
}
</style>

<div class="row g-4 claim-layout">
    <div class="col-12 col-xl-9 claim-main">


<div class="claimview-hero claimview-tone-<?= e($claimViewTone) ?> claimview-reveal-target d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
        <div class="text-muted small claimview-section-title">Reklamation<?= claim_view_info('Reklamation', 'Die farbliche Außenkante bewertet nur die aktuelle Aufmerksamkeit: Rot = kritisch oder überfällig, Gelb = erhöhte Aufmerksamkeit, Dunkel = unkritisch bzw. abgeschlossen.') ?></div>
        <h1 class="h3 fw-bold claim-title mb-1"><?= e($claim['claim_number']) ?> · <?= e($claim['short_description']) ?></h1>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <?= status_badge($claim['status']) ?>
            <?php if ($qm8dPending): ?><span class="badge bg-warning text-dark">Wartet auf Freigabe</span><?php endif; ?>
            <span class="badge bg-dark" title="Bearbeitungszeitraum: <?= e($claimProcessingLabel) ?>"><?= e(priority_label($claim['priority'])) ?> · <?= e($claimProcessingLabel) ?></span>
            <?= location_badge(isset($claim['standort_id']) ? (int)$claim['standort_id'] : null) ?>
            <span class="text-muted">Partner: <?= e($claim['partner_name']) ?></span>
            <?php foreach ($claimGroups as $group): ?>
                <?= claim_group_badge($group) ?>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="claimview-hero-actions no-print">
        <a href="claims.php" class="btn btn-outline-secondary">Zurück</a>
        <a href="claim_report.php?id=<?= (int)$claim['id'] ?>" class="btn btn-outline-dark" target="_blank">Bericht / PDF</a>
    </div>
</div>


<?php require __DIR__ . '/includes/8d_close_review_panel.php'; ?>

<div class="card mb-3 eightd-progress-card claimview-card claimview-reveal-target no-print">
    <div class="card-body">
        <div class="d-flex flex-column flex-xl-row justify-content-between gap-3 mb-4">
            <div>
                <div class="text-muted small claimview-section-title">8D-Fortschritt<?= claim_view_info('8D-Fortschritt', 'Zeigt, wie viele D-Schritte bereits abgeschlossen sind und welcher Schritt aktuell bearbeitet wird. Ein Klick auf D1–D8 springt direkt zum jeweiligen Bereich.') ?></div>
                <div class="h4 fw-bold mb-1"><?= $progress ?>% abgeschlossen</div>
                <div class="text-muted small">Aktueller Schritt: <?= e($steps[$currentStepIndex]['step_key'] ?? '-') ?> · <?= e($steps[$currentStepIndex]['title'] ?? '-') ?></div>
            </div>
            <?php if ($qm8dReviewReady && can_edit() && !$qm8dPending && (!$claimViewIsClosed || (is_admin() && in_array($claim['status'],['closed','rejected'],true)))): ?>
                <form
                    method="post"
                    action="claim_status_save.php"
                    class="eightd-status-form"
                    id="claimStatusForm"
                    data-current-status="<?= e((string)$claim['status']) ?>"
                >
                    <?= csrf_field() ?>
                    <input type="hidden" name="claim_id" value="<?= (int)$claim['id'] ?>">
                    <label class="form-label small text-muted mb-1 claimview-section-title">Fallstatus ändern<?= claim_view_info('Fallstatus', 'Der endgültige Abschluss erfordert die separate Freigabe durch den zugewiesenen Vorgesetzten. Der Verantwortliche reicht zuerst D1–D8 und alle Maßnahmen zur Prüfung ein.') ?></label>
                    <div class="input-group">
                        <select name="status" class="form-select" id="claimStatusSelect">
                            <?php $qm8dStatusOptions=$claimViewIsClosed?[(string)$claim['status'],'archived']:array_merge(['new','in_progress','waiting','overdue'],$qm8dCanSubmit?['closed']:[]); ?>
                            <?php foreach (array_unique($qm8dStatusOptions) as $s): ?>
                                <option value="<?= e($s) ?>" <?= $claim['status'] === $s ? 'selected' : '' ?>><?= e($s==='closed'&&!$claimViewIsClosed?'Zur Freigabe einreichen':status_label($s)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-outline-primary">Speichern</button>
                    </div>
                    <div class="small text-muted mt-1">
                        <?php if ($progress >= 100): ?>
                            8D ist vollständig. Der Fallverantwortliche kann zur Abschlussfreigabe einreichen.
                        <?php else: ?>
                            Eine Einreichung ist erst nach vollständiger Bearbeitung und Erledigung aller Maßnahmen möglich.
                        <?php endif; ?>
                    </div>
                </form>
            <?php endif; ?>
        </div>

        <div class="eightd-tracker" style="--eightd-progress: <?= $trackProgress ?>%;">
            <div class="eightd-track"><div class="eightd-track-fill"></div></div>
            <?php foreach ($steps as $index => $step): ?>
                <?php
                    $stepClass = $step['status'] === 'done' ? 'is-completed' : ($index === $currentStepIndex ? 'is-current' : 'is-future');
                    if ($step['status'] === 'done' && $index === $currentStepIndex && $doneCount >= $stepCount) {
                        $stepClass = 'is-completed is-final';
                    }
                ?>
                <a class="eightd-step <?= e($stepClass) ?>" href="#step<?= e($step['step_key']) ?>" data-open-step="<?= e($step['step_key']) ?>" title="<?= e($step['title']) ?>">
                    <span class="eightd-badge"><?= e($step['step_key']) ?></span>
                    <span class="eightd-step-title"><?= e($step['title']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card claimview-card claimview-reveal-target">
            <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="claimview-section-title">Reklamationsdetails<?= claim_view_info('Reklamationsdetails', 'Hier stehen die Grunddaten und alle erfassten Vorfalldetails. In den 8D-Schritten findest du jeweils die Angaben, die du für die Bearbeitung brauchst.') ?></span>
                <?php if ($claimViewCanEdit): ?>
                    <button type="button" class="btn btn-sm btn-outline-primary no-print" id="claimMetaEditOpen" data-claim-meta-open>
                        Reklamation bearbeiten
                    </button>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <dl class="claimview-facts claimview-overview-facts mb-0">
                    <div><dt>Art</dt><dd><?= e(status_label($claim['claim_type'])) ?></dd></div>
                    <?php if ($ext): ?>
                        <div><dt>Unternehmen / Werk</dt><dd><?= $fmt($ext['site_name']) ?> · <?= $fmt($ext['area_name']) ?></dd></div>
                    <?php endif; ?>
                    <div><dt>Reklamationsdatum</dt><dd><?= e($claim['claim_date']) ?></dd></div>
                    <div>
                        <dt class="claimview-section-title">Bearbeitungszeitraum<?= claim_view_info('Bearbeitungszeitraum', 'Der Zeitraum wird aus der Priorität des Falls abgeleitet und dient als Standard für neu angelegte Maßnahmen.') ?></dt>
                        <dd><?= e($claimProcessingLabel) ?></dd>
                    </div>
                    <div>
                        <dt>Verantwortlich</dt>
                        <dd>
                            <?= e($claim['responsible_name'] ?? '-') ?>
                            <?php if ($claimViewCanEdit && (int)($claim['responsible_user_id'] ?? 0) > 0): ?>
                                <form method="post" action="claim_meta_save.php" class="mt-1 no-print">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="claim_id" value="<?= (int)$id ?>">
                                    <input type="hidden" name="action" value="resend_responsible_mail">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">E-Mail erneut senden</button>
                                </form>
                            <?php endif; ?>
                        </dd>
                    </div>
                    <?php if ($claimGroups): ?>
                        <div>
                            <dt>Gruppen</dt>
                            <dd class="d-flex flex-wrap gap-1"><?php foreach ($claimGroups as $group): ?><?= claim_group_badge($group) ?><?php endforeach; ?></dd>
                        </div>
                    <?php endif; ?>
                </dl>

                <div class="claimview-overview-sections">
                    <?php foreach ($claimOverviewSections as $title => $fields): ?>
                        <?php $showSourceLink = $title === 'Erfassung / Quelle' && $claimSourceLinkValid; ?>
                        <?php if (!$fields && !$showSourceLink) { continue; } ?>
                        <section>
                            <h3 class="claimview-overview-heading"><?= e($title) ?></h3>
                            <dl class="claimview-compact-list mb-0">
                                <?php foreach ($fields as $label => $value): ?>
                                    <div><dt><?= e($label) ?></dt><dd><?= e((string)$value) ?></dd></div>
                                <?php endforeach; ?>
                                <?php if ($showSourceLink): ?>
                                    <div><dt>Quell-Link</dt><dd><a href="<?= e($claimSourceUrl) ?>" target="_blank" rel="noopener">Quelle öffnen</a></dd></div>
                                <?php endif; ?>
                            </dl>
                        </section>
                    <?php endforeach; ?>
                </div>

                <?php if ($claimOverviewNotes): ?>
                    <dl class="claimview-overview-notes claimview-compact-list mb-0">
                        <?php foreach ($claimOverviewNotes as $label => $value): ?>
                            <div><dt><?= e($label) ?></dt><dd><?= nl2br(e((string)$value)) ?></dd></div>
                        <?php endforeach; ?>
                    </dl>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>


<?php require __DIR__ . '/includes/8d_claim_detail_panel.php'; ?>

<?php if ($qmFieldsEnabled): ?>
<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card h-100 qm-card claimview-reveal-target">
            <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="claimview-section-title">Ähnliche Berichte / mögliche Wiederholfehler <span class="text-muted fw-normal">(letzte 90 Tage)</span><?= claim_view_info('Wiederholfehler', 'Vergleicht den aktuellen Fall mit jüngeren Reklamationen und zeigt fachlich ähnliche Fälle. Die Anzeige ist ein Hinweis für die Prüfung und kein automatischer Beweis für dieselbe Ursache.') ?></span>
                <?= qm_repeat_badge($qmRepeatLevel) ?>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 claimview-similar-table">
                    <thead class="table-light">
                    <tr>
                        <th>Reklamation</th>
                        <th>Fehlerbild</th>
                        <th>Bereich</th>
                        <th class="text-end">Ähnlichkeit</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($qmSimilarClaims as $similar): ?>
                        <tr>
                            <td>
                                <a href="claim_view.php?id=<?= (int)$similar['id'] ?>" class="fw-bold text-decoration-none">
                                    <?= e((string)$similar['claim_number']) ?>
                                </a>
                                <div class="small text-muted"><?= e((string)$similar['claim_date']) ?> · <?= status_badge((string)$similar['status']) ?></div>
                            </td>
                            <td>
                                <?= e(qm_label(qm_error_pattern_options(), $similar['error_pattern'] ?? '')) ?>
                                <div class="small text-muted"><?= e((string)$similar['short_description']) ?></div>
                            </td>
                            <td><?= e(qm_label(qm_process_area_options(), $similar['process_area'] ?? '')) ?></td>
                            <td class="text-end fw-bold"><?= (int)($similar['similarity_score'] ?? 0) ?>%</td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (!$qmSimilarClaims): ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted py-4">
                                Keine auffälligen Wiederholfehler gefunden.
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white small text-muted"><?= e(qm_effectiveness_hint($qmSimilarClaims)) ?></div>
        </div>
    </div>
</div>
<?php elseif (is_admin()): ?>
<div class="alert alert-warning">
    QM-Wiederholfehler-Erkennung ist noch nicht aktiv. Bitte die SQL-Migration ausführen.
</div>
<?php endif; ?>





<?php if ($claimViewCanEdit): ?>
<div class="modal fade claim-meta-edit-fallback" id="claimMetaEditModal" tabindex="-1" aria-hidden="true" data-claim-meta-modal>
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form method="post" action="claim_meta_save.php" class="modal-content claim-meta-edit-modal">
            <?= csrf_field() ?>
            <input type="hidden" name="claim_id" value="<?= (int)$claim['id'] ?>">

            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Reklamation bearbeiten</h5>
                    <div class="small text-muted">Änderungen werden in der Historie protokolliert.</div>
                </div>
                <button type="button" class="btn-close" data-claim-meta-close aria-label="Schließen"></button>
            </div>

            <div class="modal-body">
                <div class="claim-meta-edit-section">
                    <div class="claim-meta-edit-title">Grunddaten</div>
                    <div class="row g-3">
                        <div class="col-lg-6">
                            <label class="form-label">Titel *</label>
                            <input name="short_description" class="form-control" required maxlength="255" value="<?= e($claim['short_description']) ?>">
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">Art *</label>
                            <select name="claim_type" class="form-select" required>
                                <option value="customer" <?= $claim['claim_type'] === 'customer' ? 'selected' : '' ?>>Kundenreklamation</option>
                                <option value="supplier" <?= $claim['claim_type'] === 'supplier' ? 'selected' : '' ?>>Lieferantenreklamation</option>
                                <option value="internal" <?= $claim['claim_type'] === 'internal' ? 'selected' : '' ?>>Interne Reklamation</option>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">Priorität *</label>
                            <select name="priority" class="form-select" required>
                                <option value="low" <?= $claim['priority'] === 'low' ? 'selected' : '' ?>>Niedrig · 10 Tage</option>
                                <option value="medium" <?= $claim['priority'] === 'medium' ? 'selected' : '' ?>>Mittel · 7 Tage</option>
                                <option value="high" <?= $claim['priority'] === 'high' ? 'selected' : '' ?>>Hoch · 5 Tage</option>
                                <option value="critical" <?= $claim['priority'] === 'critical' ? 'selected' : '' ?>>Kritisch · 2 Tage</option>
                            </select>
                            <div class="form-text">Aktuell: <?= e($claimProcessingLabel) ?></div>
                        </div>

                        <div class="col-lg-6">
                            <label class="form-label">Kunde / Lieferant / Bereich *</label>
                            <?php qm8d_partner_widget($db, ['fixed'=>(int)($claim['standort_id'] ?? 0)], 'fixed', (string)$claim['claim_type'], (string)$claim['partner_name']); ?>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">Reklamationsdatum *</label>
                            <input type="date" name="claim_date" class="form-control" required value="<?= e($claim['claim_date']) ?>">
                        </div>

                        <div class="col-md-3">
                            <label for="claimMetaResponsible" class="form-label">Verantwortlich</label>
                            <select id="claimMetaResponsible" name="responsible_user_id" class="form-select">
                                <option value="">Nicht zugewiesen</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?= (int)$u['id'] ?>" <?= (int)($claim['responsible_user_id'] ?? 0) === (int)$u['id'] ? 'selected' : '' ?>>
                                        <?= e($u['name']) ?><?= !empty($u['role']) ? ' (' . e($u['role']) . ')' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Hier kannst du den Verantwortlichen später neu zuweisen.</div>
                        </div>
                    </div>
                </div>

                <div class="claim-meta-edit-section">
                    <div class="claim-meta-edit-title">Artikel / Bezug</div>
                    <?php if ($ext): ?>
                    <div class="mb-3">
                        <div class="claimview-section-title mb-2"><label class="form-label mb-0" for="claimMetaReferenceType">Bezug des Vorfalls</label><?= claim_view_info(...$eightdFieldHelp['case_reference_type']) ?></div>
                        <select name="case_reference_type" id="claimMetaReferenceType" class="form-select" data-original="<?= e($ext['case_reference_type']) ?>">
                            <option value="incident" <?= $ext['case_reference_type']==='incident'?'selected':'' ?>>Vorfall ohne Artikelbezug</option>
                            <option value="article" <?= $ext['case_reference_type']==='article'?'selected':'' ?>>Vorfall mit Artikelbezug</option>
                            <option value="service" <?= $ext['case_reference_type']==='service'?'selected':'' ?>>Dienstleistung</option>
                        </select>
                        <div class="form-text">Ein Wechsel auf „ohne Artikelbezug“ entfernt die bisherigen Artikeldaten nach Bestätigung.</div>
                    </div>
                    <?php endif; ?>
                    <div class="row g-3" id="claimMetaArticleFields">
                        <div class="col-md-4">
                            <label class="form-label">Artikelnummer</label>
                            <input name="article_number" class="form-control" maxlength="120" value="<?= e($claim['article_number'] ?: '') ?>">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Artikelbezeichnung</label>
                            <input name="article_name" class="form-control" maxlength="190" value="<?= e($claim['article_name'] ?: '') ?>">
                        </div>

                        <div class="col-md-2">
                            <label class="form-label">Menge betroffen</label>
                            <input name="quantity_affected" class="form-control" maxlength="60" value="<?= e((string)($claim['quantity_affected'] ?? '')) ?>">
                        </div>

                        <div class="col-md-2">
                            <label class="form-label">Lieferdatum</label>
                            <input type="date" name="delivery_date" class="form-control" value="<?= e($claim['delivery_date'] ?: '') ?>">
                        </div>
                        <?php if ($ext): ?>
                        <div class="col-md-4">
                            <div class="claimview-section-title mb-2"><label class="form-label mb-0" for="claimMetaArticleReference">Charge / Referenz</label><?= claim_view_info(...$eightdFieldHelp['article_reference']) ?></div>
                            <input id="claimMetaArticleReference" name="article_reference" class="form-control" maxlength="120" value="<?= e((string)($ext['article_reference'] ?? '')) ?>">
                        </div>
                        <div class="col-md-4">
                            <div class="claimview-section-title mb-2"><label class="form-label mb-0" for="claimMetaDeliveryNote">Lieferschein</label><?= claim_view_info(...$eightdFieldHelp['delivery_note']) ?></div>
                            <input id="claimMetaDeliveryNote" name="delivery_note" class="form-control" maxlength="120" value="<?= e((string)($ext['delivery_note'] ?? '')) ?>">
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="claim-meta-edit-section">
                    <div class="claim-meta-edit-title">Quelle / Workbench / Sonstiges</div>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Quelle / Modul</label>
                            <select name="source_module" class="form-select">
                                <?php
                                    $sourceOptions = [
                                        '' => 'Keine Quelle',
                                        'warenausgang' => 'Warenausgang',
                                        'wareneingang' => 'Wareneingang',
                                        'kommi' => 'Kommi',
                                        'cmr' => 'CMR',
                                        'urlaub' => 'Urlaub',
                                        'mitarbeiter' => 'Mitarbeiter',
                                        'schadensmeldung' => 'Schadensmeldung',
                                        'sonstiges' => 'Sonstiges',
                                    ];
                                ?>
                                <?php foreach ($sourceOptions as $value => $label): ?>
                                    <option value="<?= e($value) ?>" <?= (string)($claim['source_module'] ?? '') === (string)$value ? 'selected' : '' ?>>
                                        <?= e($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Quellnummer / Quellenangabe</label>
                            <input name="source_number" class="form-control" maxlength="190" value="<?= e($claim['source_number'] ?: '') ?>">
                        </div>

                        <div class="col-md-5">
                            <label class="form-label">Quell-Link</label>
                            <input name="source_url" class="form-control" maxlength="500" value="<?= e($claim['source_url'] ?: '') ?>" placeholder="https://...">
                        </div>
                    </div>
                </div>

                <div class="claim-meta-edit-section">
                    <div class="claim-meta-edit-title">Problembeschreibung</div>
                    <textarea id="claimMetaProblemDescription" name="problem_description" rows="6" class="form-control" <?= $ext ? 'required maxlength="20000"' : '' ?> placeholder="Problem / Vorfall beschreiben..."><?= e($claim['problem_description'] ?: '') ?></textarea>
                </div>


                <?php if ($qmFieldsEnabled && !$ext): ?>
                    <div class="claim-meta-edit-section">
                        <div class="claim-meta-edit-title">QM-Klassifizierung</div>
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">Fehlerkategorie</label>
                                <select name="error_category" class="form-select">
                                    <?= qm_select_options(qm_error_category_options(), $claim['error_category'] ?? '') ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Fehlerbild</label>
                                <select name="error_pattern" class="form-select">
                                    <?= qm_select_options(qm_error_pattern_options(), $claim['error_pattern'] ?? '') ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Prozessbereich</label>
                                <select name="process_area" class="form-select">
                                    <?= qm_select_options(qm_process_area_options(), $claim['process_area'] ?? '') ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Ursachenkategorie</label>
                                    <select id="claimMetaLegacyCause" name="root_cause_category" class="form-select">
                                    <?= qm_select_options(qm_root_cause_category_options(), $claim['root_cause_category'] ?? '') ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-text mt-2">
                            Diese Einordnung bildet die Grundlage für Wiederholfehler-Erkennung und spätere KI-Auswertung.
                        </div>
                    </div>
                <?php endif; ?>
                <?php if ($ext): ?>
                    <?php if (is_file(__DIR__ . '/includes/8d_claim_detail_fields.php')): ?>
                        <?php require __DIR__ . '/includes/8d_claim_detail_fields.php'; ?>
                    <?php else: ?>
                        <p class="small text-muted">Erweiterte Vorfalldaten und QM-Klassifizierung bitte über „Fachliche Angaben bearbeiten“ in der Detailansicht ändern.</p>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($allClaimGroups): ?>
                    <div class="claim-meta-edit-section" id="claimMetaGroups" tabindex="-1">
                        <div class="claim-meta-edit-title">Gruppen</div>
                        <div class="claim-meta-group-grid">
                            <?php foreach ($allClaimGroups as $group): ?>
                                <?php
                                    $groupId = (int)$group['id'];
                                    $isAssigned = in_array($groupId, $assignedGroupIds, true);
                                    $isQuality = claim_view_group_is_quality($group);
                                ?>

                                <?php if ($isQuality): ?>
                                    <input type="hidden" name="group_ids[]" value="<?= $groupId ?>">
                                <?php endif; ?>

                                <label class="claim-meta-group-option <?= $isQuality ? 'is-locked' : '' ?>">
                                    <input class="form-check-input"
                                           type="checkbox"
                                           name="<?= $isQuality ? 'group_ids_quality_locked[]' : 'group_ids[]' ?>"
                                           value="<?= $groupId ?>"
                                           <?= ($isAssigned || $isQuality) ? 'checked' : '' ?>
                                           <?= $isQuality ? 'disabled' : '' ?>>
                                    <span>
                                        <span class="claim-meta-group-name"><?= e($group['name']) ?></span>
                                        <span class="claim-meta-group-type"><?= !empty($group['standort_id']) ? 'Standortgruppe' : 'Global' ?><?= $isQuality ? ' · Pflichtgruppe' : '' ?></span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <div class="form-text mt-2">Qualität bleibt als Pflichtgruppe immer gesetzt.</div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-claim-meta-close>Abbrechen</button>
                <button class="btn btn-primary">Änderungen speichern</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>


<div class="card mb-4 claimview-card claimview-reveal-target">
    <div class="card-header bg-white fw-bold"><span class="claimview-section-title">8D-Schritte<?= claim_view_info('D1–D8', 'Jeder Abschnitt dokumentiert einen Schritt des 8D-Prozesses. Der aktuelle Schritt ist blau markiert; abgeschlossene Schritte bleiben dunkel und klar abgegrenzt.') ?></span></div>
    <div class="accordion accordion-flush" id="stepsAccordion">
        <?php foreach ($steps as $index => $step): ?>
            <?php
                $stepStatusClass = 'is-step-' . preg_replace('/[^a-z0-9_-]/i', '', (string)$step['status']);
                $isCurrentAccordion = $index === $currentStepIndex;
                $isInitiallyOpen = $isCurrentAccordion;
                $stepTone = $step['status'] === 'done' ? 'dark' : (($isCurrentAccordion || $step['status'] === 'in_progress') ? 'blue' : 'neutral');

                if ($step['status'] === 'done') {
                    $stepHeaderIcon = '✅';
                    $stepHeaderIconClass = 'is-done';
                    $stepHeaderIconTitle = 'Erledigt';
                } elseif ($isCurrentAccordion || $step['status'] === 'in_progress') {
                    $stepHeaderIcon = '🔵';
                    $stepHeaderIconClass = 'is-current';
                    $stepHeaderIconTitle = 'Aktueller Schritt';
                } else {
                    $stepHeaderIcon = '⏳';
                    $stepHeaderIconClass = 'is-open';
                    $stepHeaderIconTitle = 'Offen';
                }
            ?>
            <div class="accordion-item claim-step-item claimview-step-<?= e($stepTone) ?> claimview-reveal-target <?= e($stepStatusClass) ?> <?= $isInitiallyOpen ? 'is-open' : '' ?> <?= $isCurrentAccordion ? 'is-current-step' : '' ?>" id="accordionItem<?= e($step['step_key']) ?>">
                <h2 class="accordion-header">
                    <button class="accordion-button <?= $isInitiallyOpen ? '' : 'collapsed' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#step<?= e($step['step_key']) ?>">
                        <span class="step-header-icon <?= e($stepHeaderIconClass) ?>" title="<?= e($stepHeaderIconTitle) ?>" aria-hidden="true"><?= $stepHeaderIcon ?></span>
                        <strong class="me-2 step-header-key"><?= e($step['step_key']) ?></strong>
                        <span class="step-header-title"><?= e($step['title']) ?></span>
                        <span class="ms-3 step-header-status"><?= status_badge($step['status']) ?></span>
                    </button>
                </h2>
                <div id="step<?= e($step['step_key']) ?>" class="accordion-collapse collapse <?= $isInitiallyOpen ? 'show' : '' ?>" data-bs-parent="#stepsAccordion">
                    <div class="accordion-body">
                        <p class="text-muted mb-3"><?= e($step['description']) ?></p>

                        <?php if ($step['step_key'] === 'D1'): ?>
                            <section class="claimview-step-context mb-3">
                                <h3 class="h6 fw-bold mb-2">Team zusammenstellen und Zuständigkeiten klären</h3>
                                <dl class="claimview-compact-list mb-2">
                                    <div>
                                        <dt>Verantwortlich für die Reklamation</dt>
                                        <dd><?= e($claim['responsible_name'] ?: 'Noch nicht zugewiesen') ?></dd>
                                    </div>
                                    <div>
                                        <dt>Zugeordnete Gruppen<?= claim_view_info('Zugeordnete Gruppen', 'Die Gruppen steuern Sichtbarkeit und Benachrichtigungen. Die Mitglieder und Rollen des 8D-Teams hältst du in der Teamdokumentation fest.') ?></dt>
                                        <dd class="d-flex flex-wrap gap-1">
                                            <?php foreach ($claimGroups as $group): ?><?= claim_group_badge($group) ?><?php endforeach; ?>
                                            <?php if (!$claimGroups): ?><span class="text-muted">Noch keine Gruppen zugeordnet.</span><?php endif; ?>
                                        </dd>
                                    </div>
                                </dl>
                                <?php if ($claimViewCanEdit): ?>
                                    <div class="d-flex flex-wrap gap-2 no-print">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" data-claim-meta-open="claimMetaResponsible">Zuständigkeit bearbeiten</button>
                                        <?php if ($allClaimGroups): ?>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" data-claim-meta-open="claimMetaGroups">Gruppen bearbeiten</button>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </section>
                        <?php endif; ?>
                        <?php $context = $claimStepContext[$step['step_key']] ?? null; ?>
                        <?php if ($context && ($context['fields'] || $context['notes'] || ($claimViewCanEdit && $context['editTarget'] !== ''))): ?>
                            <?php claim_view_render_step_context($context); ?>
                        <?php endif; ?>

                        <?php if ($claimViewCanEdit): ?>
                            <form method="post" action="claim_step_save.php" enctype="multipart/form-data" class="mb-3 claim-step-edit-form" data-step-edit-form>
                                <?= csrf_field() ?>
                                <input type="hidden" name="claim_id" value="<?= (int)$claim['id'] ?>">
                                <input type="hidden" name="step_key" value="<?= e($step['step_key']) ?>">
                                <div class="mb-3">
                                    <label class="form-label claimview-section-title" for="stepContent<?= e($step['step_key']) ?>"><?= $step['step_key'] === 'D1' ? '8D-Team und Rollen dokumentieren' : 'Inhalt / Dokumentation' ?><?= claim_view_info('Dokumentation', 'Hier wird das fachliche Ergebnis des jeweiligen D-Schritts festgehalten. Die Dokumentation bleibt direkt diesem Schritt zugeordnet.') ?></label>
                                    <?php if ($step['step_key'] === 'D1'): ?>
                                        <p class="small text-muted mb-2">Halte fest, wer das Team leitet, wer mitarbeitet und welche Aufgabe jede Person übernimmt.</p>
                                    <?php endif; ?>
                                    <textarea id="stepContent<?= e($step['step_key']) ?>" name="content" rows="7" class="form-control" placeholder="Dokumentation für <?= e($step['step_key']) ?> eintragen..."><?= e($step['content']) ?></textarea>
                                </div>

                                <?php if ($fileMetaEnabled): ?>
                                    <div class="claim-step-pending-files mb-3" data-step-pending-files>
                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                            <div>
                                                <div class="form-label claimview-section-title mb-1">Fotos / Nachweise hinzufügen<?= claim_view_info('Vorschau vor dem Speichern', 'Ausgewählte Bilder werden zunächst nur lokal als Vorschau angezeigt. Erst wenn du den D-Schritt speicherst, werden Dokumentation, Status und Dateien gemeinsam gespeichert. So geht eingegebener Text beim Auswählen eines Bildes nicht verloren.') ?></div>
                                                <div class="small text-muted">Noch nicht gespeichert · Bilder werden zuerst nur als Vorschau angezeigt.</div>
                                            </div>
                                            <span class="badge rounded-pill text-bg-light border" data-step-pending-count>0 ausgewählt</span>
                                        </div>
                                        <div class="row g-2 align-items-end">
                                            <div class="col-lg-5">
                                                <label class="form-label small">Foto / Datei auswählen</label>
                                                <input type="file" name="step_files[]" class="form-control form-control-sm" multiple data-step-file-input accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt">
                                            </div>
                                            <div class="col-lg-3">
                                                <label class="form-label small">Kategorie</label>
                                                <select name="file_category" class="form-select form-select-sm">
                                                    <?php foreach (file_category_options() as $value => $label): ?>
                                                        <option value="<?= e($value) ?>"><?= e($label) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-lg-4">
                                                <label class="form-label small">Beschreibung <span class="text-muted">(optional)</span></label>
                                                <input name="file_caption" class="form-control form-control-sm" maxlength="2000" placeholder="Beschreibung für die ausgewählten Dateien">
                                            </div>
                                        </div>
                                        <div class="claim-step-preview-grid mt-3" data-step-file-preview hidden></div>
                                    </div>
                                <?php endif; ?>

                                <div class="row g-2 align-items-end">
                                    <div class="col-md-4">
                                        <label class="form-label">Status</label>
                                        <select name="status" class="form-select">
                                            <option value="open" <?= $step['status'] === 'open' ? 'selected' : '' ?>>Offen</option>
                                            <option value="in_progress" <?= $step['status'] === 'in_progress' ? 'selected' : '' ?>>In Bearbeitung</option>
                                            <option value="done" <?= $step['status'] === 'done' ? 'selected' : '' ?>>Erledigt</option>
                                        </select>
                                    </div>
                                    <div class="col-md-8 d-flex gap-2">
                                        <button class="btn btn-primary" type="submit">D-Schritt speichern</button>
                                    </div>
                                </div>
                            </form>
                        <?php else: ?>
                            <div class="border rounded p-3 bg-light"><?= nl2br(e($step['content'] ?: 'Noch kein Inhalt.')) ?></div>
                        <?php endif; ?>

                        <hr>
                        <?php
                            $currentStepKeyForFiles = (string)$step['step_key'];
                            $currentStepImages = $stepImageFiles[$currentStepKeyForFiles] ?? [];
                            $currentStepOtherFiles = $stepOtherFiles[$currentStepKeyForFiles] ?? [];
                            $currentStepFileCount = count($currentStepImages) + count($currentStepOtherFiles);
                        ?>
                        <div class="step-file-section mb-4">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <div>
                                    <h3 class="h6 fw-bold mb-1 claimview-section-title">Fotos & Nachweise zu <?= e($step['step_key']) ?><?= claim_view_info('Fotos & Nachweise', 'Dateien, die einem D-Schritt zugeordnet werden, erscheinen direkt hier und nicht nur in der allgemeinen Dateiliste.') ?></h3>
                                    <div class="small text-muted">Alles, was diesem D-Schritt zugeordnet ist, wird direkt hier angezeigt.</div>
                                </div>
                                <span class="badge bg-light text-dark"><?= $currentStepFileCount ?> Dateien</span>
                            </div>

                            <?php if ($claimViewCanEdit && $fileMetaEnabled): ?>
                                <div class="claim-step-upload-saved-note small text-muted mb-3">
                                    Neue Fotos und Dateien werden oben zusammen mit dem D-Schritt gespeichert.
                                </div>
                            <?php elseif ($claimViewCanEdit && !$fileMetaEnabled && is_admin()): ?>
                                <div class="alert alert-warning small mb-3">
                                    Für Fotos direkt im D-Schritt bitte einmal
                                    <a href="run_photo_analytics_migration.php">die Fotodoku-Migration</a> ausführen.
                                </div>
                            <?php endif; ?>

                            <?php if ($currentStepImages): ?>
                                <div class="photo-grid step-photo-grid mb-3">
                                    <?php foreach ($currentStepImages as $file): ?>
                                        <div class="photo-card">
                                            <a href="<?= e(qm8d_doc_url($file)) ?>" target="_blank" class="photo-thumb-link">
                                                <img src="<?= e(qm8d_doc_url($file)) ?>" alt="<?= e($file['original_name']) ?>" class="photo-thumb">
                                            </a>
                                            <div class="photo-card-body">
                                                <div class="d-flex flex-wrap gap-1 mb-2">
                                                    <?= file_step_badge($file['step_key'] ?? null) ?>
                                                    <?= file_category_badge($file['category'] ?? 'other') ?>
                                                </div>
                                                <div class="fw-bold small text-truncate" title="<?= e($file['original_name']) ?>"><?= e($file['original_name']) ?></div>
                                                <?php if (!empty($file['caption'])): ?>
                                                    <div class="small text-muted mt-1"><?= nl2br(e((string)$file['caption'])) ?></div>
                                                <?php endif; ?>
                                                <div class="small text-muted mt-2"><?= e($file['uploaded_by_name'] ?? '-') ?> · <?= e(substr((string)$file['created_at'], 0, 16)) ?></div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($currentStepOtherFiles): ?>
                                <div class="list-group step-file-list mb-3">
                                    <?php foreach ($currentStepOtherFiles as $file): ?>
                                        <a class="list-group-item list-group-item-action" href="<?= e(qm8d_doc_url($file)) ?>" target="_blank">
                                            <div class="d-flex flex-wrap gap-1 mb-1">
                                                <?= file_step_badge($file['step_key'] ?? null) ?>
                                                <?= file_category_badge($file['category'] ?? 'other') ?>
                                            </div>
                                            <div class="fw-bold"><?= e($file['original_name']) ?></div>
                                            <?php if (!empty($file['caption'])): ?>
                                                <div class="small text-muted mb-1"><?= nl2br(e((string)$file['caption'])) ?></div>
                                            <?php endif; ?>
                                            <div class="small text-muted"><?= e($file['uploaded_by_name'] ?? '-') ?> · <?= e($file['created_at']) ?> · <?= number_format((int)$file['size_bytes'] / 1024, 1, ',', '.') ?> KB</div>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if (!$currentStepImages && !$currentStepOtherFiles): ?>
                                <div class="text-muted border rounded p-3 bg-light">Noch keine Fotos oder Nachweise für <?= e($step['step_key']) ?> vorhanden.</div>
                            <?php endif; ?>
                        </div>

                        <hr>
                        <h3 class="h6 fw-bold claimview-section-title">Maßnahme zu <?= e($step['step_key']) ?> hinzufügen<?= claim_view_info('Maßnahme anlegen', 'Eine Maßnahme wird direkt diesem D-Schritt zugeordnet. Die Frist wird zunächst aus dem Bearbeitungszeitraum der Reklamationspriorität vorbelegt und kann angepasst werden.') ?></h3>
                        <?php if ($claimViewCanEdit): ?>
                            <form method="post" action="action_store.php" class="row g-2">
                                <?= csrf_field() ?>
                                <input type="hidden" name="claim_id" value="<?= (int)$claim['id'] ?>">
                                <input type="hidden" name="step_key" value="<?= e($step['step_key']) ?>">
                                <div class="col-md-3">
                                    <input name="title" class="form-control" placeholder="Maßnahme" required>
                                </div>
                                <div class="col-md-3">
                                    <input name="description" class="form-control" placeholder="Beschreibung">
                                </div>
                                <div class="col-md-2">
                                    <select name="responsible_user_id" class="form-select">
                                        <option value="">Verantwortlich</option>
                                        <?php foreach ($users as $u): ?>
                                            <option value="<?= (int)$u['id'] ?>"><?= e($u['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <input type="date" name="due_date" class="form-control" value="<?= e($defaultActionDueDate) ?>">
                                    <div class="form-text">Standard: <?= e($claimProcessingLabel) ?></div>
                                </div>
                                <div class="col-md-2 d-grid">
                                    <button class="btn btn-outline-primary">Hinzufügen</button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div id="actions" class="mb-4 claimview-reveal-target">
        <div class="card">
            <div class="card-header bg-white d-flex flex-column flex-lg-row justify-content-between gap-2 align-items-lg-center">
                <div>
                    <div class="fw-bold claimview-section-title"><?= $claimViewCanSeeAllActions ? 'Maßnahmen' : 'Meine Maßnahmen in dieser Reklamation' ?><?= claim_view_info('Maßnahmen & Ampel', 'Jede Maßnahme hat eine vollständige farbliche Außenkante. Rot = kritisch bzw. überfällig, Gelb = erhöhte Aufmerksamkeit, Dunkel = aktuell unkritisch oder abgeschlossen. Die Frist übernimmt dieselbe Farbe.') ?></div>
                    <div class="small text-muted">
                        <?php if ($claimViewCanSeeAllActions): ?>
                            Alle Maßnahmen dieser Reklamation. Bearbeitungszeitraum nach Priorität: <?= e(priority_label($claimPriority)) ?> = <?= e($claimProcessingLabel) ?>.
                        <?php else: ?>
                            Du siehst hier nur Maßnahmen, die dir persönlich zugeordnet sind. Bearbeitungszeitraum nach Priorität: <?= e(priority_label($claimPriority)) ?> = <?= e($claimProcessingLabel) ?>.
                        <?php endif; ?>
                        Die Frist neuer Maßnahmen wird automatisch vorbelegt.
                    </div>
                </div>
                <span class="badge bg-light text-dark"><?= count($actions) ?> Maßnahme<?= count($actions) === 1 ? '' : 'n' ?></span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 action-table">
                    <thead class="table-light">
                    <tr>
                        <th>Ampel</th>
                        <th>D</th>
                        <th>Maßnahme</th>
                        <th>Verantwortlich</th>
                        <th>Frist</th>
                        <th>Status</th>
                        <th class="text-end">Aktionen</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($actions as $action): ?>
                        <?php $actionTone = claim_view_action_tone($action); ?>
                        <tr class="claimview-action-row claimview-action-<?= e($actionTone) ?>">
                            <td class="text-nowrap"><?= action_traffic_badge($action) ?></td>
                            <td><span class="badge bg-secondary"><?= e($action['step_key']) ?></span></td>
                            <td>
                                <strong><?= e($action['title']) ?></strong>
                                <?php if ($action['description']): ?><div class="small text-muted"><?= e($action['description']) ?></div><?php endif; ?>
                                <div class="small text-muted mt-1">
                                    Angelegt: <?= e(substr((string)$action['created_at'], 0, 10)) ?>
                                    · Alter: <?= action_age_days($action) ?> Tage
                                    · von <?= e($action['created_by_name'] ?? '-') ?>
                                </div>
                            </td>
                            <td><?= e($action['responsible_name'] ?? '-') ?></td>
                            <td class="text-nowrap"><?= action_due_hint($action) ?></td>
                            <td><?= status_badge($action['status']) ?></td>
                            <td class="text-end text-nowrap">
                                <?php if ($claimViewCanEdit): ?>
                                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#actionEdit<?= (int)$action['id'] ?>">Bearbeiten</button>
                                    <?php if (!action_is_closed($action) && !empty($action['responsible_email'])): ?>
                                        <form method="post" action="action_reminder.php" class="d-inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="claim_id" value="<?= (int)$claim['id'] ?>">
                                            <input type="hidden" name="action_id" value="<?= (int)$action['id'] ?>">
                                            <button class="btn btn-sm btn-outline-warning" data-confirm="E-Mail-Erinnerung an <?= e($action['responsible_name'] ?? 'Verantwortlichen') ?> senden?">Erinnern</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" action="action_update.php" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="claim_id" value="<?= (int)$claim['id'] ?>">
                                        <input type="hidden" name="action_id" value="<?= (int)$action['id'] ?>">
                                        <input type="hidden" name="status" value="<?= $action['status'] === 'done' ? 'open' : 'done' ?>">
                                        <button class="btn btn-sm <?= $action['status'] === 'done' ? 'btn-outline-secondary' : 'btn-success' ?>">
                                            <?= $action['status'] === 'done' ? 'Wieder öffnen' : 'Erledigt' ?>
                                        </button>
                                    </form>
                                    <form method="post" action="action_delete.php" class="d-inline">
    <?= csrf_field() ?>
    <input type="hidden" name="claim_id" value="<?= (int)$claim['id'] ?>">
    <input type="hidden" name="action_id" value="<?= (int)$action['id'] ?>">
    <button class="btn btn-sm btn-outline-danger" data-confirm="Maßnahme wirklich löschen?">Löschen</button>
</form>

<button
  type="button"
  class="btn btn-sm btn-outline-primary btn-create-service-from-measure"
  data-measure-id="<?= (int)$action['id'] ?>"
>
  🚐 Serviceeinsatz
</button>

                                    <div class="modal fade text-start" id="actionEdit<?= (int)$action['id'] ?>" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-lg modal-dialog-scrollable">
                                            <form method="post" action="action_save.php" class="modal-content">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="claim_id" value="<?= (int)$claim['id'] ?>">
                                                <input type="hidden" name="action_id" value="<?= (int)$action['id'] ?>">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Maßnahme bearbeiten</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Schließen"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <div class="row g-3">
                                                        <div class="col-md-3">
                                                            <label class="form-label">D-Schritt</label>
                                                            <select name="step_key" class="form-select" required>
                                                                <?php foreach (array_keys(claim_step_definitions()) as $key): ?>
                                                                    <option value="<?= e($key) ?>" <?= $action['step_key'] === $key ? 'selected' : '' ?>><?= e($key) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <div class="col-md-9">
                                                            <label class="form-label">Maßnahme</label>
                                                            <input name="title" class="form-control" value="<?= e($action['title']) ?>" required>
                                                        </div>
                                                        <div class="col-12">
                                                            <label class="form-label">Beschreibung</label>
                                                            <textarea name="description" rows="4" class="form-control"><?= e($action['description']) ?></textarea>
                                                        </div>
                                                        <div class="col-md-4">
                                                            <label class="form-label">Verantwortlich</label>
                                                            <select name="responsible_user_id" class="form-select">
                                                                <option value="">Nicht zugewiesen</option>
                                                                <?php foreach ($users as $u): ?>
                                                                    <option value="<?= (int)$u['id'] ?>" <?= (int)($action['responsible_user_id'] ?? 0) === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <div class="col-md-4">
                                                            <label class="form-label">Frist</label>
                                                            <input type="date" name="due_date" class="form-control" value="<?= e($action['due_date']) ?>">
                                                        </div>
                                                        <div class="col-md-4">
                                                            <label class="form-label">Status</label>
                                                            <select name="status" class="form-select">
                                                                <option value="open" <?= $action['status'] === 'open' ? 'selected' : '' ?>>Offen</option>
                                                                <option value="in_progress" <?= $action['status'] === 'in_progress' ? 'selected' : '' ?>>In Bearbeitung</option>
                                                                <option value="done" <?= $action['status'] === 'done' ? 'selected' : '' ?>>Erledigt</option>
                                                                <option value="cancelled" <?= $action['status'] === 'cancelled' ? 'selected' : '' ?>>Abgebrochen</option>
                                                            </select>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Abbrechen</button>
                                                    <button class="btn btn-primary">Speichern</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$actions): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                <?= $claimViewCanSeeAllActions ? 'Noch keine Maßnahmen.' : 'Keine Maßnahme ist dir in dieser Reklamation zugeordnet.' ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    </div><!-- /.claim-main -->

    <div class="col-12 col-xl-3 claim-side" id="files">
        <div class="claim-side-sticky">
        <?php require __DIR__.'/includes/8d_document_panel.php'; ?>

        <div class="card claimview-card claimview-reveal-target">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span class="claimview-section-title">Historie<?= claim_view_info('Historie', 'Zeigt die fallbezogene Änderungshistorie mit Zeitpunkt, Benutzer und Details. Das zentrale Änderungsprotokoll bleibt davon getrennt bestehen.') ?></span>
                <span class="badge bg-light text-dark"><?= count($history) ?> Einträge</span>
            </div>
            <div class="card-body">
                <div class="audit-timeline">
                    <?php foreach ($history as $item): ?>
                        <div class="audit-timeline-item">
                            <div class="audit-timeline-icon <?= e(history_icon_class((string)$item['action'])) ?>"></div>
                            <div class="audit-timeline-content">
                                <div class="d-flex flex-wrap justify-content-between gap-2">
                                    <div class="fw-bold"><?= e($item['action']) ?></div>
                                    <div class="small text-muted"><?= e($item['created_at']) ?></div>
                                </div>
                                <div class="small text-muted mb-1"><?= e($item['user_name'] ?? 'System') ?></div>
                                <?php if ($item['details']): ?>
                                    <div class="small audit-timeline-details"><?= nl2br(e($item['details'])) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$history): ?>
                        <div class="text-muted">Noch keine Historie vorhanden.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        </div><!-- /.claim-side-sticky -->
    </div><!-- /.claim-side -->
</div><!-- /.claim-layout -->


<?php if ($qm8dCanSubmit): ?>
<style>
.claim-close-dialog {
    position: fixed;
    inset: 0;
    z-index: 10950;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 18px;
}
.claim-close-dialog.is-open { display: flex; }
.claim-close-dialog-backdrop {
    position: absolute;
    inset: 0;
    background: rgba(15,23,42,.48);
    backdrop-filter: blur(7px);
    -webkit-backdrop-filter: blur(7px);
}
.claim-close-dialog-panel {
    position: relative;
    width: min(640px, 100%);
    max-height: min(760px, calc(100dvh - 36px));
    overflow: auto;
    border: 1px solid rgba(255,255,255,.72);
    border-radius: 26px;
    background: rgba(255,255,255,.97);
    box-shadow: 0 30px 90px rgba(15,23,42,.28);
}
.claim-close-dialog-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    padding: 1.25rem 1.3rem 1rem;
    border-bottom: 1px solid rgba(15,23,42,.08);
}
.claim-close-dialog-kicker {
    margin-bottom: .25rem;
    color: #0a84ff;
    font-size: .76rem;
    font-weight: 800;
    letter-spacing: .08em;
    text-transform: uppercase;
}
.claim-close-dialog-title {
    margin: 0;
    color: #111827;
    font-size: clamp(1.25rem, 3vw, 1.65rem);
    font-weight: 820;
    letter-spacing: -.025em;
}
.claim-close-dialog-body { padding: 1.15rem 1.3rem; }
.claim-close-ready,
.claim-close-blocked {
    border-radius: 18px;
    padding: .95rem 1rem;
}
.claim-close-ready {
    border: 1px solid rgba(34,197,94,.18);
    background: rgba(240,253,244,.92);
    color: #166534;
}
.claim-close-blocked {
    border: 1px solid rgba(239,68,68,.16);
    background: rgba(254,242,242,.94);
    color: #991b1b;
}
.claim-close-list {
    margin: .65rem 0 0;
    padding-left: 1.15rem;
}
.claim-close-list li + li { margin-top: .35rem; }
.claim-close-note {
    margin-top: .9rem;
    padding: .85rem 1rem;
    border-radius: 16px;
    background: #f8fafc;
    color: #475569;
    font-size: .9rem;
}
.claim-close-dialog-actions {
    display: flex;
    justify-content: flex-end;
    gap: .65rem;
    padding: 1rem 1.3rem 1.25rem;
    border-top: 1px solid rgba(15,23,42,.08);
}
body.claim-close-dialog-open { overflow: hidden; }
@media (max-width: 575.98px) {
    .claim-close-dialog { padding: 10px; align-items: flex-end; }
    .claim-close-dialog-panel { max-height: calc(100dvh - 20px); border-radius: 24px 24px 18px 18px; }
    .claim-close-dialog-actions { display: grid; grid-template-columns: 1fr; }
    .claim-close-dialog-actions .btn { width: 100%; }
}
@media (prefers-reduced-motion: reduce) {
    .claim-close-dialog-backdrop { backdrop-filter: none; -webkit-backdrop-filter: none; }
}
</style>

<form id="claimCloseConfirmForm" method="post" action="claim_status_save.php" class="d-none">
    <?= csrf_field() ?>
    <input type="hidden" name="claim_id" value="<?= (int)$claim['id'] ?>">
    <input type="hidden" name="status" value="closed">
    <input type="hidden" name="close_source" value="d8">
</form>

<div
    class="claim-close-dialog no-print"
    id="claimCloseDialog"
    role="dialog"
    aria-modal="true"
    aria-labelledby="claimCloseDialogTitle"
    aria-hidden="true"
    data-auto-open="<?= $claimCloseAutoOpen ? '1' : '0' ?>"
>
    <div class="claim-close-dialog-backdrop" data-claim-close-cancel></div>
    <div class="claim-close-dialog-panel" role="document">
        <div class="claim-close-dialog-head">
            <div>
                <div class="claim-close-dialog-kicker">QM · Fallabschluss</div>
                <h2 class="claim-close-dialog-title" id="claimCloseDialogTitle">Reklamation zur Freigabe einreichen?</h2>
            </div>
            <button type="button" class="btn-close" data-claim-close-cancel aria-label="Abschlussdialog schließen"></button>
        </div>

        <div class="claim-close-dialog-body">
            <?php if (!$claimCloseUnfinishedSteps): ?>
                <div class="claim-close-ready">
                    <strong>8D vollständig · 100 %</strong><br>
                    Alle acht D-Schritte sind als erledigt gespeichert.
                </div>
            <?php else: ?>
                <div class="claim-close-blocked">
                    <strong>Abschluss noch nicht möglich.</strong><br>
                    Folgende D-Schritte sind noch nicht erledigt:
                    <ul class="claim-close-list">
                        <?php foreach ($claimCloseUnfinishedSteps as $unfinishedStep): ?>
                            <li><?= e((string)($unfinishedStep['step_key'] ?? '-')) ?> · <?= e((string)($unfinishedStep['title'] ?? '')) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if ($claimCloseBlockingActions): ?>
                <div class="claim-close-blocked mt-3">
                    <strong>Offene Maßnahmen blockieren den Abschluss.</strong>
                    <ul class="claim-close-list">
                        <?php foreach ($claimCloseBlockingActions as $blockingAction): ?>
                            <li>
                                <strong><?= e((string)($blockingAction['title'] ?? 'Maßnahme')) ?></strong>
                                · <?= e((string)($blockingAction['responsible_name'] ?? 'Nicht zugewiesen')) ?>
                                <?php if (!empty($blockingAction['due_date'])): ?>
                                    · Frist <?= e(date('d.m.Y', strtotime((string)$blockingAction['due_date']))) ?>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php elseif (!$claimCloseUnfinishedSteps): ?>
                <div class="claim-close-note">
                    Mit der Bestätigung wird der Vorgang an <strong><?= e((string)($qm8dConfiguredUser['name']??'den Vorgesetzten')) ?></strong> zur Prüfung eingereicht. Eine E-Mail wird versendet. Der Fall bleibt bis zur Freigabe offen.
                </div>
            <?php endif; ?>
        </div>

        <div class="claim-close-dialog-actions">
            <button type="button" class="btn btn-outline-secondary" data-claim-close-cancel>Zurück</button>
            <button
                type="button"
                class="btn btn-success"
                id="claimCloseConfirmButton"
                <?= $claimCloseReady ? '' : 'disabled' ?>
                title="<?= $claimCloseReady ? 'Reklamation zur Freigabe einreichen' : 'Erst möglich, wenn alle D-Schritte und Maßnahmen erledigt sind.' ?>"
            >
                Zur Freigabe einreichen
            </button>
        </div>
    </div>
</div>

<script>
(function () {
    const statusForm = document.getElementById('claimStatusForm');
    const statusSelect = document.getElementById('claimStatusSelect');
    const dialog = document.getElementById('claimCloseDialog');
    const confirmButton = document.getElementById('claimCloseConfirmButton');
    const confirmForm = document.getElementById('claimCloseConfirmForm');

    if (!dialog) return;

    function openCloseDialog() {
        dialog.classList.add('is-open');
        dialog.setAttribute('aria-hidden', 'false');
        document.body.classList.add('claim-close-dialog-open');
        window.setTimeout(function () {
            if (confirmButton && !confirmButton.disabled) {
                confirmButton.focus();
                return;
            }
            const cancel = dialog.querySelector('[data-claim-close-cancel]');
            if (cancel) cancel.focus();
        }, 40);
    }

    function closeCloseDialog() {
        dialog.classList.remove('is-open');
        dialog.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('claim-close-dialog-open');
        if (statusSelect && statusForm && statusForm.dataset.currentStatus) {
            statusSelect.value = statusForm.dataset.currentStatus;
        }
    }

    if (statusForm && statusSelect) {
        statusForm.addEventListener('submit', function (event) {
            const currentStatus = String(statusForm.dataset.currentStatus || '');
            if (statusSelect.value !== 'closed' || currentStatus === 'closed') {
                return;
            }
            event.preventDefault();
            openCloseDialog();
        });
    }

    dialog.querySelectorAll('[data-claim-close-cancel]').forEach(function (button) {
        button.addEventListener('click', closeCloseDialog);
    });

    if (confirmButton && confirmForm) {
        confirmButton.addEventListener('click', function () {
            if (confirmButton.disabled) return;
            confirmButton.disabled = true;
            confirmButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Einreichen...';
            HTMLFormElement.prototype.submit.call(confirmForm);
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && dialog.classList.contains('is-open')) {
            closeCloseDialog();
        }
    });

    if (dialog.dataset.autoOpen === '1') {
        window.setTimeout(openCloseDialog, 80);
    }
})();
</script>
<?php endif; ?>

<div class="claimview-info-backdrop no-print" id="claimViewInfoBackdrop" aria-hidden="true"></div>
<div class="claimview-info-popover no-print" id="claimViewInfoPopover" role="dialog" aria-modal="false" aria-hidden="true">
    <div class="claimview-info-head">
        <div><div class="claimview-info-kicker">Info</div><div class="claimview-info-title" id="claimViewInfoTitle"></div></div>
        <button type="button" class="claimview-info-close" id="claimViewInfoClose" aria-label="Info schließen">×</button>
    </div>
    <div class="claimview-info-body" id="claimViewInfoBody"></div>
</div>

<style>
.service-dialog-backdrop {
  position: fixed;
  inset: 0;
  z-index: 3000;
  display: none;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  background: rgba(15, 23, 42, .48);
  backdrop-filter: blur(5px);
  -webkit-backdrop-filter: blur(5px);
}

.service-dialog-backdrop.is-open {
  display: flex;
}

.service-dialog-box {
  width: min(520px, 100%);
  background: #fff;
  border-radius: 22px;
  box-shadow: 0 24px 70px rgba(15, 23, 42, .28);
  overflow: hidden;
  border: 1px solid rgba(226, 232, 240, .9);
  animation: serviceDialogIn .16s ease-out;
}

@keyframes serviceDialogIn {
  from {
    opacity: 0;
    transform: translateY(12px) scale(.98);
  }
  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

.service-dialog-head {
  display: flex;
  gap: .9rem;
  align-items: flex-start;
  padding: 1.25rem 1.25rem .6rem;
}

.service-dialog-icon {
  width: 44px;
  height: 44px;
  border-radius: 16px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex: 0 0 auto;
  font-size: 1.35rem;
  background: rgba(13, 110, 253, .1);
  color: #0d6efd;
}

.service-dialog-backdrop.is-success .service-dialog-icon {
  background: rgba(25, 135, 84, .12);
  color: #198754;
}

.service-dialog-backdrop.is-error .service-dialog-icon {
  background: rgba(220, 53, 69, .12);
  color: #dc3545;
}

.service-dialog-backdrop.is-warning .service-dialog-icon {
  background: rgba(245, 158, 11, .14);
  color: #b45309;
}

.service-dialog-title {
  font-size: 1.15rem;
  font-weight: 800;
  color: #0f172a;
  margin: 0 0 .25rem;
  line-height: 1.25;
}

.service-dialog-text {
  color: #64748b;
  margin: 0;
  line-height: 1.45;
}

.service-dialog-actions {
  display: flex;
  gap: .65rem;
  justify-content: flex-end;
  padding: 1rem 1.25rem 1.25rem;
  background: #f8fafc;
  border-top: 1px solid #eef2f7;
}

.service-dialog-actions .btn {
  min-width: 125px;
  border-radius: 999px;
  font-weight: 700;
}

@media (max-width: 575.98px) {
  .service-dialog-box {
    border-radius: 18px;
  }

  .service-dialog-head {
    padding: 1rem 1rem .55rem;
  }

  .service-dialog-actions {
    display: grid;
    grid-template-columns: 1fr;
    padding: .9rem 1rem 1rem;
  }

  .service-dialog-actions .btn {
    width: 100%;
  }
}
</style>

<div id="serviceDialog" class="service-dialog-backdrop no-print" aria-hidden="true">
  <div class="service-dialog-box" role="dialog" aria-modal="true" aria-labelledby="serviceDialogTitle" aria-describedby="serviceDialogText">
    <div class="service-dialog-head">
      <div class="service-dialog-icon" id="serviceDialogIcon">🚐</div>
      <div>
        <h5 class="service-dialog-title" id="serviceDialogTitle">Serviceeinsatz erstellen</h5>
        <p class="service-dialog-text" id="serviceDialogText">Aus dieser 8D-Maßnahme einen Serviceeinsatz in der Workbench erstellen?</p>
      </div>
    </div>
    <div class="service-dialog-actions">
      <button type="button" class="btn btn-outline-secondary" id="serviceDialogCancel">Abbrechen</button>
      <button type="button" class="btn btn-primary" id="serviceDialogConfirm">Erstellen</button>
    </div>
  </div>
</div>

<script>
function serviceDialog(options = {}) {
  return new Promise((resolve) => {
    const backdrop = document.getElementById('serviceDialog');
    const titleEl = document.getElementById('serviceDialogTitle');
    const textEl = document.getElementById('serviceDialogText');
    const iconEl = document.getElementById('serviceDialogIcon');
    const cancelBtn = document.getElementById('serviceDialogCancel');
    const confirmBtn = document.getElementById('serviceDialogConfirm');

    if (!backdrop || !titleEl || !textEl || !iconEl || !cancelBtn || !confirmBtn) {
      resolve(window.confirm(options.message || 'Fortfahren?'));
      return;
    }

    const type = options.type || 'info';

    backdrop.classList.remove('is-success', 'is-error', 'is-info', 'is-warning');
    backdrop.classList.add('is-open', 'is-' + type);
    backdrop.setAttribute('aria-hidden', 'false');

    titleEl.textContent = options.title || 'Hinweis';
    textEl.textContent = options.message || '';
    iconEl.textContent = options.icon || (
      type === 'success' ? '✅' :
      type === 'error' ? '⚠️' :
      type === 'warning' ? '🗑️' :
      'ℹ️'
    );

    confirmBtn.textContent = options.confirmText || 'OK';
    confirmBtn.className = 'btn ' + (options.confirmClass || (
      type === 'error' ? 'btn-danger' :
      type === 'warning' ? 'btn-danger' :
      type === 'success' ? 'btn-success' :
      'btn-primary'
    ));

    cancelBtn.textContent = options.cancelText || 'Abbrechen';
    cancelBtn.style.display = options.showCancel === false ? 'none' : '';

    const close = (value) => {
      backdrop.classList.remove('is-open');
      backdrop.setAttribute('aria-hidden', 'true');

      confirmBtn.removeEventListener('click', onConfirm);
      cancelBtn.removeEventListener('click', onCancel);
      backdrop.removeEventListener('click', onBackdropClick);
      document.removeEventListener('keydown', onKeyDown);

      resolve(value);
    };

    const onConfirm = () => close(true);
    const onCancel = () => close(false);

    const onBackdropClick = (event) => {
      if (event.target === backdrop && options.closeOnBackdrop !== false) {
        close(false);
      }
    };

    const onKeyDown = (event) => {
      if (event.key === 'Escape') {
        close(false);
      }
    };

    confirmBtn.addEventListener('click', onConfirm);
    cancelBtn.addEventListener('click', onCancel);
    backdrop.addEventListener('click', onBackdropClick);
    document.addEventListener('keydown', onKeyDown);

    setTimeout(() => {
      confirmBtn.focus();
    }, 40);
  });
}

/**
 * Ersetzt alle normalen data-confirm Browsermeldungen durch den mittigen Dialog.
 * Betrifft z. B.:
 * - Erinnerung senden
 * - Maßnahme löschen
 */
document.addEventListener('click', async (ev) => {
  const confirmElement = ev.target.closest('[data-confirm]');

  if (!confirmElement) {
    return;
  }

  // Serviceeinsatz hat seinen eigenen Dialog weiter unten.
  if (confirmElement.classList.contains('btn-create-service-from-measure')) {
    return;
  }

  ev.preventDefault();
  ev.stopPropagation();

  const message = confirmElement.getAttribute('data-confirm') || 'Aktion wirklich ausführen?';
  const lowerMessage = message.toLowerCase();

  const isDelete = lowerMessage.includes('löschen') || lowerMessage.includes('delete');
  const isReminder = lowerMessage.includes('erinnerung') || lowerMessage.includes('erinnern') || lowerMessage.includes('e-mail');

  const ok = await serviceDialog({
    type: isDelete ? 'warning' : 'info',
    icon: isDelete ? '🗑️' : (isReminder ? '📧' : '❓'),
    title: isDelete ? 'Wirklich löschen?' : (isReminder ? 'Erinnerung senden?' : 'Bitte bestätigen'),
    message: message,
    confirmText: isDelete ? 'Ja, löschen' : (isReminder ? 'Ja, senden' : 'Ja'),
    cancelText: 'Abbrechen',
    confirmClass: isDelete ? 'btn-danger' : 'btn-primary'
  });

  if (!ok) {
    return;
  }

  const form = confirmElement.closest('form');

  if (form) {
    if (form.requestSubmit) {
      form.requestSubmit();
    } else {
      form.submit();
    }
    return;
  }

  const href = confirmElement.getAttribute('href');

  if (href) {
    window.location.href = href;
  }
}, true);

document.addEventListener('click', async (ev) => {
  const btn = ev.target.closest('.btn-create-service-from-measure');

  if (!btn) {
    return;
  }

  ev.preventDefault();
  ev.stopPropagation();

  const row = btn.closest('tr');

  const measureId = Number(
    btn.dataset.measureId ||
    btn.getAttribute('data-measure-id') ||
    row?.dataset.measureId ||
    row?.dataset.actionId ||
    row?.dataset.id ||
    0
  );

  if (!measureId) {
    console.error('Button ohne Maßnahmen-ID:', btn);
    console.error('Zeile:', row);

    await serviceDialog({
      type: 'error',
      title: 'Maßnahmen-ID fehlt',
      message: 'Bitte prüfen: Der Button braucht data-measure-id="ID".',
      confirmText: 'OK',
      showCancel: false
    });

    return;
  }

  const shouldCreate = await serviceDialog({
    type: 'info',
    icon: '🚐',
    title: 'Serviceeinsatz erstellen?',
    message: 'Aus dieser 8D-Maßnahme einen Serviceeinsatz in der Workbench erstellen?',
    confirmText: 'Ja, erstellen',
    cancelText: 'Abbrechen',
    confirmClass: 'btn-primary'
  });

  if (!shouldCreate) {
    return;
  }

  const oldText = btn.innerHTML;

  try {
    btn.disabled = true;
    btn.innerHTML = 'Erstelle ...';

    const res = await fetch('./create_service_from_measure.php', {
      method: 'POST',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        measure_id: measureId
      })
    });

    const responseText = await res.text();

    let json;

    try {
      json = JSON.parse(responseText);
    } catch (e) {
      console.error('Keine JSON-Antwort vom Server:', responseText);
      throw new Error('Server liefert kein JSON. Antwort beginnt mit: ' + responseText.slice(0, 300));
    }

    console.log('Serviceeinsatz-Antwort:', json);

    if (!res.ok || !json.ok) {
      throw new Error(json.error || 'Serviceeinsatz konnte nicht erstellt werden.');
    }

    const targetUrl = json.service_url || json.url || '';

    if (!targetUrl) {
      throw new Error('Workbench hat keine Service-URL zurückgegeben. Antwort: ' + JSON.stringify(json).slice(0, 500));
    }

    const copied = Number(json.copied_images || 0);

    const successMessage = copied > 0
      ? 'Serviceeinsatz wurde erstellt. ' + copied + ' Bild(er) wurden übernommen. Jetzt öffnen?'
      : 'Serviceeinsatz wurde erstellt. Jetzt öffnen?';

    const shouldOpen = await serviceDialog({
      type: 'success',
      icon: '✅',
      title: 'Serviceeinsatz erstellt',
      message: successMessage,
      confirmText: 'Jetzt öffnen',
      cancelText: 'Schließen',
      confirmClass: 'btn-success'
    });

    if (shouldOpen) {
      window.location.href = targetUrl;
    }

  } catch (e) {
    await serviceDialog({
      type: 'error',
      title: 'Fehler',
      message: e.message,
      confirmText: 'OK',
      showCancel: false,
      confirmClass: 'btn-danger'
    });
  } finally {
    btn.disabled = false;
    btn.innerHTML = oldText;
  }
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('claimMetaEditModal');
    const openButtons = document.querySelectorAll('[data-claim-meta-open]');
    const closeButtons = document.querySelectorAll('[data-claim-meta-close]');
    let backdrop = null;
    let lastFocus = null;

    if (!modal || !openButtons.length) {
        return;
    }

    function createBackdrop() {
        backdrop = document.createElement('div');
        backdrop.className = 'modal-backdrop fade show claim-meta-edit-backdrop';
        backdrop.setAttribute('data-claim-meta-backdrop', '1');
        document.body.appendChild(backdrop);
        backdrop.addEventListener('click', closeModal);
    }

    function openModal(trigger) {
        lastFocus = trigger;

        if (!backdrop) {
            createBackdrop();
        }

        modal.style.display = 'block';
        modal.removeAttribute('aria-hidden');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('role', 'dialog');

        void modal.offsetWidth;

        modal.classList.add('show');
        document.body.classList.add('modal-open');

        const target = trigger.dataset.claimMetaOpen ? document.getElementById(trigger.dataset.claimMetaOpen) : null;
        const editable = 'input:not([type="hidden"]):not(:disabled), select:not(:disabled), textarea:not(:disabled), button:not(:disabled)';
        const firstInput = target && modal.contains(target)
            ? (target.matches(editable) ? target : (target.querySelector(editable) || target))
            : modal.querySelector('.modal-body').querySelector(editable);
        if (firstInput) {
            setTimeout(function () {
                if (modal.classList.contains('show')) {
                    firstInput.focus();
                }
            }, 60);
        }
    }

    function closeModal() {
        modal.classList.remove('show');
        modal.setAttribute('aria-hidden', 'true');
        modal.removeAttribute('aria-modal');
        modal.removeAttribute('role');
        modal.style.display = 'none';

        document.body.classList.remove('modal-open');

        if (backdrop) {
            backdrop.remove();
            backdrop = null;
        }

        if (lastFocus && typeof lastFocus.focus === 'function') {
            lastFocus.focus();
        }
    }

    openButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            openModal(button);
        });
    });

    closeButtons.forEach(function (button) {
        button.addEventListener('click', function (event) {
            event.preventDefault();
            closeModal();
        });
    });

    modal.addEventListener('click', function (event) {
        if (event.target === modal) {
            closeModal();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && modal.classList.contains('show')) {
            closeModal();
        }
    });
});
</script>


<script>
(function () {
    document.documentElement.classList.add('claimview-reveal-ready');

    const revealTargets = Array.from(document.querySelectorAll('.claimview-reveal-target'));
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.07, rootMargin: '0px 0px -25px 0px' });
        revealTargets.forEach(function (el, index) {
            el.style.transitionDelay = Math.min(index * 24, 150) + 'ms';
            observer.observe(el);
        });
    } else {
        revealTargets.forEach(function (el) { el.classList.add('is-visible'); });
    }

    const hero = document.querySelector('.claimview-hero');
    if (hero && window.matchMedia('(hover:hover) and (pointer:fine)').matches && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        hero.addEventListener('pointermove', function (event) {
            const rect = hero.getBoundingClientRect();
            hero.style.setProperty('--cv-x', (((event.clientX - rect.left) / rect.width) * 100).toFixed(1) + '%');
            hero.style.setProperty('--cv-y', (((event.clientY - rect.top) / rect.height) * 100).toFixed(1) + '%');
        });
        hero.addEventListener('pointerleave', function () {
            hero.style.setProperty('--cv-x', '84%');
            hero.style.setProperty('--cv-y', '18%');
        });
    }

    const popover = document.getElementById('claimViewInfoPopover');
    const backdrop = document.getElementById('claimViewInfoBackdrop');
    const titleEl = document.getElementById('claimViewInfoTitle');
    const bodyEl = document.getElementById('claimViewInfoBody');
    const closeBtn = document.getElementById('claimViewInfoClose');
    const buttons = Array.from(document.querySelectorAll('.claimview-info-icon'));
    let activeButton = null;
    let pinned = false;
    let hideTimer = null;

    if (!popover || !backdrop || !titleEl || !bodyEl || !buttons.length) return;
    const isMobile = () => window.matchMedia('(max-width: 767.98px)').matches;

    function render(button) {
        const title = button.dataset.cvTitle || 'Info';
        const text = button.dataset.cvInfo || '';
        const example = button.dataset.cvExample || '';
        titleEl.textContent = title;
        bodyEl.innerHTML = '';
        text.split('||').filter(Boolean).forEach(function (part) {
            const p = document.createElement('p'); p.textContent = part; bodyEl.appendChild(p);
        });
        if (example) {
            const box = document.createElement('div'); box.className = 'claimview-info-example'; box.textContent = example.startsWith('Beispiel:') ? example : 'Beispiel: ' + example; bodyEl.appendChild(box);
        }
    }

    function position(button) {
        if (isMobile()) return;
        const r = button.getBoundingClientRect();
        const margin = 12;
        const w = Math.min(410, window.innerWidth - 24);
        popover.style.width = w + 'px';
        const h = Math.min(popover.scrollHeight || 260, Math.min(window.innerHeight * .70, 600));
        let left = r.right + 10;
        if (left + w > window.innerWidth - margin) left = r.left - w - 10;
        left = Math.max(margin, Math.min(left, window.innerWidth - w - margin));
        let top = r.top + (r.height / 2) - (h / 2);
        top = Math.max(margin, Math.min(top, window.innerHeight - h - margin));
        popover.style.left = Math.round(left) + 'px';
        popover.style.top = Math.round(top) + 'px';
        popover.style.right = 'auto'; popover.style.bottom = 'auto';
    }

    function show(button, makePinned) {
        window.clearTimeout(hideTimer);
        if (activeButton && activeButton !== button) activeButton.setAttribute('aria-expanded','false');
        activeButton = button; pinned = !!makePinned;
        render(button); button.setAttribute('aria-expanded','true');
        popover.classList.add('is-open'); popover.setAttribute('aria-hidden','false');
        if (isMobile()) {
            backdrop.classList.add('is-open'); backdrop.setAttribute('aria-hidden','false'); document.body.classList.add('claimview-info-open');
            popover.setAttribute('aria-modal','true');
        } else {
            backdrop.classList.remove('is-open'); document.body.classList.remove('claimview-info-open'); popover.setAttribute('aria-modal','false');
            requestAnimationFrame(function(){ position(button); });
        }
    }

    function hide(force) {
        if (!force && pinned) return;
        if (activeButton) activeButton.setAttribute('aria-expanded','false');
        activeButton = null; pinned = false;
        popover.classList.remove('is-open'); popover.setAttribute('aria-hidden','true'); popover.setAttribute('aria-modal','false');
        backdrop.classList.remove('is-open'); backdrop.setAttribute('aria-hidden','true'); document.body.classList.remove('claimview-info-open');
    }

    function scheduleHide() { window.clearTimeout(hideTimer); hideTimer = window.setTimeout(function(){ hide(false); }, 120); }

    buttons.forEach(function (button) {
        if (button.form) button.tabIndex = -1;
        button.addEventListener('mouseenter', function(){ if (!isMobile()) show(button, false); });
        button.addEventListener('mouseleave', function(){ if (!isMobile()) scheduleHide(); });
        button.addEventListener('focus', function(){ if (!isMobile()) show(button, false); });
        button.addEventListener('blur', function(){ if (!isMobile()) scheduleHide(); });
        button.addEventListener('click', function(event){
            event.preventDefault(); event.stopPropagation();
            if (activeButton === button && pinned) { hide(true); return; }
            show(button, true);
        });
    });
    popover.addEventListener('mouseenter', function(){ window.clearTimeout(hideTimer); });
    popover.addEventListener('mouseleave', function(){ if (!isMobile()) scheduleHide(); });
    closeBtn.addEventListener('click', function(){ hide(true); });
    backdrop.addEventListener('click', function(){ hide(true); });
    document.addEventListener('keydown', function(event){ if (event.key === 'Escape') hide(true); });
    document.addEventListener('click', function(event){ if (!isMobile() && !event.target.closest('.claimview-info-popover') && !event.target.closest('.claimview-info-icon')) hide(true); });
    window.addEventListener('resize', function(){ if (activeButton) { if (isMobile()) show(activeButton, pinned); else { backdrop.classList.remove('is-open'); document.body.classList.remove('claimview-info-open'); position(activeButton); } } });
    window.addEventListener('scroll', function(){ if (activeButton && !isMobile()) position(activeButton); }, true);
})();
</script>


<script>
(function () {
    function formatBytes(bytes) {
        const value = Number(bytes || 0);
        if (value < 1024) return value + ' B';
        if (value < 1024 * 1024) return (value / 1024).toFixed(1).replace('.', ',') + ' KB';
        return (value / (1024 * 1024)).toFixed(1).replace('.', ',') + ' MB';
    }

    document.querySelectorAll('[data-step-edit-form]').forEach(function (form) {
        const input = form.querySelector('[data-step-file-input]');
        const preview = form.querySelector('[data-step-file-preview]');
        const count = form.querySelector('[data-step-pending-count]');
        if (!input || !preview || !count) return;

        let selectedFiles = [];
        let objectUrls = [];

        function revokeUrls() {
            objectUrls.forEach(function (url) { URL.revokeObjectURL(url); });
            objectUrls = [];
        }

        function syncInputFiles() {
            if (typeof DataTransfer === 'undefined') {
                input.value = '';
                selectedFiles = [];
                return false;
            }
            const transfer = new DataTransfer();
            selectedFiles.forEach(function (file) { transfer.items.add(file); });
            input.files = transfer.files;
            return true;
        }

        function render() {
            revokeUrls();
            preview.innerHTML = '';
            count.textContent = selectedFiles.length === 1
                ? '1 ausgewählt'
                : selectedFiles.length + ' ausgewählt';
            preview.hidden = selectedFiles.length === 0;

            selectedFiles.forEach(function (file, index) {
                const card = document.createElement('div');
                card.className = 'claim-step-preview-card';

                const media = document.createElement('div');
                media.className = 'claim-step-preview-media';

                if ((file.type || '').startsWith('image/')) {
                    const url = URL.createObjectURL(file);
                    objectUrls.push(url);
                    const img = document.createElement('img');
                    img.src = url;
                    img.alt = '';
                    media.appendChild(img);
                } else {
                    const icon = document.createElement('span');
                    icon.className = 'claim-step-preview-fileicon';
                    icon.setAttribute('aria-hidden', 'true');
                    icon.textContent = '📄';
                    media.appendChild(icon);
                }

                const meta = document.createElement('div');
                meta.className = 'claim-step-preview-meta';
                const name = document.createElement('div');
                name.className = 'claim-step-preview-name';
                name.title = file.name;
                name.textContent = file.name;
                const size = document.createElement('div');
                size.className = 'claim-step-preview-size';
                size.textContent = formatBytes(file.size) + ' · noch nicht gespeichert';
                meta.appendChild(name);
                meta.appendChild(size);

                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'claim-step-preview-remove';
                remove.setAttribute('aria-label', file.name + ' entfernen');
                remove.title = 'Aus Auswahl entfernen';
                remove.textContent = '×';
                remove.addEventListener('click', function () {
                    selectedFiles.splice(index, 1);
                    syncInputFiles();
                    render();
                });

                card.appendChild(media);
                card.appendChild(meta);
                card.appendChild(remove);
                preview.appendChild(card);
            });
        }

        input.addEventListener('change', function () {
            selectedFiles = Array.from(input.files || []);
            render();
        });

        form.addEventListener('reset', function () {
            selectedFiles = [];
            setTimeout(render, 0);
        });

        window.addEventListener('beforeunload', revokeUrls, { once: true });
    });
})();
</script>

<?php if ($claimViewCanEdit): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const ref = document.getElementById('claimMetaReferenceType');
    const fields = document.getElementById('claimMetaArticleFields');
    if (!ref || !fields) return;
    const inputs = Array.from(fields.querySelectorAll('input, select, textarea'));
    const update = () => {
        const article = ref.value === 'article';
        fields.classList.toggle('d-none', !article);
        inputs.forEach(input => { input.disabled = !article; });
        const nr = fields.querySelector('[name="article_number"]');
        if (nr) nr.required = article;
    };
    ref.addEventListener('change', function () {
        if (ref.value !== 'article' && ref.dataset.original === 'article') {
            if (!window.confirm('Artikelbezug entfernen? Beim Speichern werden die Artikeldaten einschließlich Charge und Lieferschein entfernt.')) {
                ref.value = 'article';
            }
        }
        update();
    });
    update();
});
</script>
<?php endif; ?>

<script src="assets/8d-documents.js?v=20261202-v15"></script>
<script src="assets/8d-partner-catalog.js?v=20261203-162"></script>
<?php require __DIR__ . '/footer.php'; ?>
