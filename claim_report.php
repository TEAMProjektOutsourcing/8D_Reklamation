<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/includes/8d_documents.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$db = pdo();
require_claim_access($id);

$stmt = $db->prepare("SELECT c.*, u.name AS responsible_name, creator.name AS creator_name, closer.name AS closer_name
    FROM claims c
    LEFT JOIN users u ON u.id = c.responsible_user_id
    LEFT JOIN users creator ON creator.id = c.created_by
    LEFT JOIN users closer ON closer.id = c.closed_by
    WHERE c.id = ?");
$stmt->execute([$id]);
$claim = $stmt->fetch();

if (!$claim) {
    http_response_code(404);
    die('Reklamation nicht gefunden.');
}

$stepsStmt = $db->prepare('SELECT * FROM claim_steps WHERE claim_id = ? ORDER BY step_key');
$stepsStmt->execute([$id]);
$steps = $stepsStmt->fetchAll();

$actionsStmt = $db->prepare("SELECT a.*, u.name AS responsible_name
    FROM claim_actions a
    LEFT JOIN users u ON u.id = a.responsible_user_id
    WHERE a.claim_id = ?
    ORDER BY a.step_key, a.due_date ASC");
$actionsStmt->execute([$id]);
$actions = $actionsStmt->fetchAll();

$filesStmt = $db->prepare("SELECT * FROM claim_files WHERE claim_id = ? ORDER BY created_at DESC");
$filesStmt->execute([$id]);
$files = $filesStmt->fetchAll();

$fileMetaEnabled = db_column_exists('claim_files', 'step_key')
    && db_column_exists('claim_files', 'category')
    && db_column_exists('claim_files', 'caption');

$reportStepKeys = [];
foreach ($steps as $stepRow) {
    $reportStepKeys[] = strtoupper((string)$stepRow['step_key']);
}

$filesByStep = [];
$generalReportFiles = [];

foreach ($files as $fileRow) {
    $rawStepKey = $fileMetaEnabled ? strtoupper(trim((string)($fileRow['step_key'] ?? ''))) : '';
    $hasStepAssignment = $rawStepKey !== '' && in_array($rawStepKey, $reportStepKeys, true);

    if ($hasStepAssignment) {
        $filesByStep[$rawStepKey][] = $fileRow;
    } else {
        $generalReportFiles[] = $fileRow;
    }
}


function render_report_file_card(array $file): void
{
    ?>
    <div class="col-md-4 col-xl-3">
        <div class="p-3 h-100 report-file-card">
            <div class="d-flex flex-wrap gap-1 mb-2">
                <?= file_step_badge($file['step_key'] ?? null) ?>
                <?= file_category_badge($file['category'] ?? 'other') ?>
            </div>

            <div class="fw-bold small mb-2"><?= e($file['original_name']) ?></div>

            <?php if (is_image_mime($file['mime_type'])): ?>
                <img src="<?= e(qm8d_doc_url($file)) ?>" class="img-fluid rounded report-photo" alt="<?= e($file['original_name']) ?>">
            <?php else: ?>
                <div class="report-attachment-placeholder">
                    Dateianhang: <?= e($file['mime_type'] ?: 'unbekannt') ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($file['caption'])): ?>
                <div class="small text-muted mt-2"><?= nl2br(e((string)$file['caption'])) ?></div>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

function claim_report_info(string $title, string $text, string $example = ''): string
{
    $attrs = ' data-report-info-title="' . e($title) . '" data-report-info="' . e($text) . '"';
    if ($example !== '') {
        $attrs .= ' data-report-info-example="' . e($example) . '"';
    }

    return '<span class="claimreport-info-wrap no-print">'
        . '<button type="button" class="claimreport-info-icon" aria-label="Erklärung zu ' . e($title) . ' anzeigen" aria-expanded="false"' . $attrs . '>i</button>'
        . '</span>';
}

function claim_report_claim_tone(array $claim): string
{
    $status = strtolower((string)($claim['status'] ?? ''));
    $priority = strtolower((string)($claim['priority'] ?? ''));

    if (in_array($status, ['closed', 'rejected', 'archived'], true)) {
        return 'neutral';
    }
    if ($status === 'overdue' || $priority === 'critical') {
        return 'critical';
    }
    if ($status === 'waiting' || $priority === 'high') {
        return 'warning';
    }
    return 'neutral';
}

function claim_report_action_tone(array $action): string
{
    $status = strtolower((string)($action['status'] ?? ''));
    if (in_array($status, ['done', 'cancelled'], true)) {
        return 'neutral';
    }

    $level = function_exists('action_traffic_level') ? action_traffic_level($action) : 'green';
    return $level === 'red' ? 'critical' : ($level === 'yellow' ? 'warning' : 'neutral');
}

function claim_report_step_tone(array $step): string
{
    $status = strtolower((string)($step['status'] ?? ''));
    if ($status === 'done') {
        return 'done';
    }
    if ($status === 'in_progress') {
        return 'active';
    }
    return 'open';
}

$claimReportTone = claim_report_claim_tone($claim);
$doneStepCount = 0;
foreach ($steps as $stepCountRow) {
    if ((string)($stepCountRow['status'] ?? '') === 'done') {
        $doneStepCount++;
    }
}
$reportGeneratedAt = date('d.m.Y H:i');

$openActionCount = 0;
foreach ($actions as $actionCountRow) {
    if (in_array((string)($actionCountRow['status'] ?? ''), ['open', 'in_progress'], true)) {
        $openActionCount++;
    }
}

require __DIR__ . '/header.php';
?>

<style>
/* claim_report.php – Apple-artige Bildschirmansicht, druckstabil und page-scoped */
.claimreport-shell {
    --cr-ink: #0f172a;
    --cr-muted: #64748b;
    --cr-line: rgba(15,23,42,.11);
    --cr-surface: rgba(255,255,255,.91);
    --cr-shadow: 0 18px 48px rgba(15,23,42,.08);
    max-width: 1320px;
    margin: 0 auto;
    position: relative;
}
.claimreport-tone-neutral { --cr-accent:#111827; --cr-soft:rgba(17,24,39,.045); --cr-glow:rgba(17,24,39,.12); }
.claimreport-tone-warning { --cr-accent:#d97706; --cr-soft:rgba(245,158,11,.075); --cr-glow:rgba(245,158,11,.22); }
.claimreport-tone-critical { --cr-accent:#dc2626; --cr-soft:rgba(220,38,38,.06); --cr-glow:rgba(220,38,38,.24); }

.claimreport-hero {
    position: relative;
    overflow: hidden;
    border: 2px solid var(--cr-accent) !important;
    border-radius: 28px !important;
    background:
        radial-gradient(circle at var(--cr-x,82%) var(--cr-y,20%), rgba(13,110,253,.14), transparent 28%),
        radial-gradient(circle at 12% 90%, var(--cr-soft), transparent 34%),
        linear-gradient(145deg,rgba(255,255,255,.99),rgba(247,249,253,.94));
    box-shadow: var(--cr-shadow);
    isolation: isolate;
}
.claimreport-hero::after {
    content:"";
    position:absolute;
    width:240px;height:240px;
    right:-90px;bottom:-135px;
    border-radius:50%;
    background:var(--cr-soft);
    z-index:-1;
}
.claimreport-tone-critical.claimreport-hero { animation: claimreportCriticalPulse 2.8s ease-in-out infinite; }
@keyframes claimreportCriticalPulse {
    0%,100% { box-shadow:0 18px 48px rgba(15,23,42,.08),0 0 0 rgba(220,38,38,0); }
    50% { box-shadow:0 20px 52px rgba(15,23,42,.09),0 0 0 5px rgba(220,38,38,.07); }
}
.claimreport-kicker {
    display:inline-flex;align-items:center;gap:.45rem;
    padding:.38rem .7rem;border-radius:999px;
    background:rgba(13,110,253,.07);border:1px solid rgba(13,110,253,.12);
    color:#0b5ed7;font-size:.78rem;font-weight:850;letter-spacing:.04em;text-transform:uppercase;
}
.claimreport-title-row,.claimreport-heading-row,.claimreport-label-row {
    display:flex;align-items:center;flex-wrap:wrap;gap:.38rem;
}
.claimreport-title { color:var(--cr-ink);letter-spacing:-.035em; }
.claimreport-subtitle { max-width:860px;color:var(--cr-muted);line-height:1.55; }
.claimreport-actions { display:flex;justify-content:flex-end;flex-wrap:wrap;gap:.55rem; }
.claimreport-actions .btn { min-height:44px;border-radius:999px;font-weight:750;display:inline-flex;align-items:center;justify-content:center; }
.claimreport-summary {
    display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.65rem;margin-top:1rem;
}
.claimreport-summary-item {
    min-width:0;padding:.72rem .8rem;border:1px solid var(--cr-line);border-radius:16px;background:rgba(255,255,255,.82);
}
.claimreport-summary-label { color:var(--cr-muted);font-size:.74rem;font-weight:750; }
.claimreport-summary-value { margin-top:.12rem;color:var(--cr-ink);font-size:1.18rem;font-weight:900;line-height:1.1; }

.claimreport-card,
.claimreport-step,
.claimreport-action-section,
.claimreport-files,
.claimreport-print-panel,
.claimreport-signature {
    border:1px solid var(--cr-line) !important;
    border-radius:22px !important;
    background:var(--cr-surface);
    box-shadow:0 12px 34px rgba(15,23,42,.055);
    overflow:hidden;
}
.claimreport-card > .card-header,
.claimreport-step > .card-header,
.claimreport-action-section > .card-header,
.claimreport-files > .card-header,
.claimreport-print-panel > .card-header {
    padding:.9rem 1rem;background:rgba(255,255,255,.94);border-bottom:1px solid rgba(15,23,42,.08);
}
.claimreport-section-title { margin:0;font-size:1rem;font-weight:850;color:var(--cr-ink);letter-spacing:-.01em; }
.claimreport-section-copy { margin-top:.16rem;color:var(--cr-muted);font-size:.84rem;line-height:1.45; }

.claimreport-print-panel { border-color:rgba(13,110,253,.2) !important;overflow:visible; }
.claimreport-print-panel[hidden] { display:none !important; }
.claimreport-print-note { padding:.78rem .85rem;border-radius:15px;background:#f5f9ff;border:1px solid #dbeafe;color:#334e75;font-size:.88rem; }
.claimreport-print-grid { display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.6rem; }
.claimreport-print-option {
    display:flex;align-items:flex-start;gap:.55rem;min-height:58px;padding:.72rem .78rem;border:1px solid var(--cr-line);border-radius:15px;background:#fff;cursor:pointer;
    transition:border-color .18s ease,box-shadow .18s ease,transform .18s ease;
}
.claimreport-print-option:hover { border-color:rgba(13,110,253,.32);box-shadow:0 10px 24px rgba(15,23,42,.06);transform:translateY(-1px); }
.claimreport-print-option-title { display:block;color:var(--cr-ink);font-weight:800;line-height:1.25; }
.claimreport-print-option-sub { display:block;color:var(--cr-muted);font-size:.77rem;line-height:1.35;margin-top:.12rem; }

.claimreport-meta-grid { display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.65rem; }
.claimreport-meta-item { min-width:0;padding:.78rem .82rem;border:1px solid var(--cr-line);border-radius:15px;background:#fafbfc; }
.claimreport-meta-item.is-accent { border-color:color-mix(in srgb,var(--cr-accent) 46%,white);background:var(--cr-soft); }
.claimreport-meta-label { display:flex;align-items:center;gap:.3rem;flex-wrap:wrap;color:var(--cr-muted);font-size:.74rem;font-weight:750; }
.claimreport-meta-value { margin-top:.2rem;color:var(--cr-ink);font-weight:850;word-break:break-word; }
.claimreport-text-grid { display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.75rem; }
.claimreport-text-block { padding:.95rem 1rem;border:1px solid var(--cr-line);border-radius:17px;background:#fafbfc;line-height:1.55;color:#263244; }
.claimreport-text-title { display:flex;align-items:center;gap:.35rem;flex-wrap:wrap;margin-bottom:.42rem;color:#475569;font-size:.77rem;font-weight:850;text-transform:uppercase;letter-spacing:.04em; }

.claimreport-step { --step-accent:#cbd5e1; }
.claimreport-step.is-done { --step-accent:#111827; }
.claimreport-step.is-active { --step-accent:#0d6efd; }
.claimreport-step.is-open { --step-accent:#cbd5e1; }
.claimreport-step { border-left:4px solid var(--step-accent) !important; }
.claimreport-step-head { display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap; }
.claimreport-step-title { display:flex;align-items:center;gap:.55rem;min-width:0; }
.claimreport-step-key { width:42px;height:32px;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;background:var(--step-accent);color:#fff;font-weight:900;flex:0 0 auto; }
.claimreport-step.is-open .claimreport-step-key { color:#334155;background:#e2e8f0; }
.claimreport-step-name { font-weight:850;color:var(--cr-ink); }
.claimreport-step-description { margin-bottom:.75rem;padding:.7rem .8rem;border-radius:13px;background:#f8fafc;border:1px solid rgba(15,23,42,.08);color:var(--cr-muted);font-size:.88rem;line-height:1.45; }
.claimreport-step-content { color:#263244;line-height:1.58; }
.claimreport-step-files-title { display:flex;align-items:center;gap:.38rem;flex-wrap:wrap;font-size:.85rem;font-weight:800;color:#475569; }

.claimreport-file-card { border:1px solid var(--cr-line) !important;border-radius:16px !important;background:#fff;box-shadow:none !important; }
.claimreport-file-card .report-photo { border-radius:12px !important; }

.claimreport-actions-list { display:grid;gap:.65rem;padding:.85rem; }
.claimreport-action-row {
    --action-accent:#111827;--action-soft:rgba(17,24,39,.035);
    display:grid;grid-template-columns:70px minmax(180px,1.35fr) minmax(180px,1.6fr) minmax(130px,.9fr) 125px 125px;
    gap:.7rem;align-items:start;padding:.78rem .85rem;border:2px solid var(--action-accent);border-radius:17px;background:linear-gradient(145deg,#fff,var(--action-soft));
}
.claimreport-action-row.is-warning { --action-accent:#d97706;--action-soft:rgba(245,158,11,.055); }
.claimreport-action-row.is-critical { --action-accent:#dc2626;--action-soft:rgba(220,38,38,.045);animation:claimreportActionPulse 2.8s ease-in-out infinite; }
@keyframes claimreportActionPulse { 0%,100%{box-shadow:0 0 0 rgba(220,38,38,0)} 50%{box-shadow:0 0 0 4px rgba(220,38,38,.07)} }
.claimreport-action-field { min-width:0; }
.claimreport-action-label { color:var(--cr-muted);font-size:.69rem;font-weight:800;text-transform:uppercase;letter-spacing:.045em;margin-bottom:.22rem; }
.claimreport-action-value { color:var(--cr-ink);font-size:.88rem;line-height:1.4;overflow-wrap:anywhere; }
.claimreport-action-title { font-weight:850; }
.claimreport-action-due { color:var(--action-accent);font-weight:850; }

.claimreport-files .card-body { padding:1rem; }
.claimreport-signature { min-height:112px;display:flex;align-items:flex-end;padding:1rem;background:#fff; }
.claimreport-signature-line { width:100%;padding-top:.65rem;border-top:1px solid #94a3b8;color:#475569;font-weight:750; }

.claimreport-info-wrap { display:inline-flex;align-items:center;flex:0 0 auto; }
.claimreport-info-icon {
    width:20px;height:20px;padding:0;border:1px solid rgba(13,110,253,.27);border-radius:50%;background:rgba(13,110,253,.065);color:#0b5ed7;
    display:inline-flex;align-items:center;justify-content:center;font-size:.71rem;font-weight:900;line-height:1;cursor:pointer;
    transition:transform .16s ease,background .16s ease,box-shadow .16s ease;
}
.claimreport-info-icon:hover,.claimreport-info-icon:focus-visible { transform:translateY(-1px);background:rgba(13,110,253,.12);box-shadow:0 6px 15px rgba(13,110,253,.12);outline:none; }
.claimreport-info-popover {
    position:fixed;z-index:13050;width:min(400px,calc(100vw - 24px));max-height:min(70vh,580px);overflow:hidden;
    border:1px solid rgba(255,255,255,.12);border-radius:19px;background:rgba(17,24,39,.98);color:#f8fafc;box-shadow:0 30px 80px rgba(0,0,0,.32);
    opacity:0;visibility:hidden;pointer-events:none;transform:translateY(6px) scale(.985);transition:opacity .17s ease,transform .17s ease,visibility .17s ease;
}
.claimreport-info-popover.is-open { opacity:1;visibility:visible;pointer-events:auto;transform:none; }
.claimreport-info-head { display:grid;grid-template-columns:1fr auto;gap:.7rem;align-items:start;padding:.9rem .95rem .58rem;border-bottom:1px solid rgba(255,255,255,.09); }
.claimreport-info-kicker { color:#93c5fd;font-size:.7rem;font-weight:850;letter-spacing:.08em;text-transform:uppercase; }
.claimreport-info-title { margin-top:.12rem;font-weight:850; }
.claimreport-info-close { width:38px;height:38px;border:0;border-radius:50%;background:rgba(255,255,255,.09);color:#fff;font-size:1.2rem;display:flex;align-items:center;justify-content:center; }
.claimreport-info-body { padding:.78rem .95rem .95rem;overflow:auto;max-height:calc(min(70vh,580px) - 66px);overscroll-behavior:contain; }
.claimreport-info-body p { margin:0 0 .62rem;color:#dbe4ef;line-height:1.52; }
.claimreport-info-body p:last-child { margin-bottom:0; }
.claimreport-info-example { margin-top:.72rem;padding:.72rem;border-radius:12px;background:rgba(59,130,246,.13);border:1px solid rgba(96,165,250,.19);color:#e5edf7; }
.claimreport-info-backdrop { position:fixed;inset:0;z-index:13040;background:rgba(15,23,42,.42);backdrop-filter:blur(2px);-webkit-backdrop-filter:blur(2px);display:none; }
.claimreport-info-backdrop.is-open { display:block; }
body.claimreport-info-open { overflow:hidden; }

html.claimreport-reveal-ready .claimreport-reveal:not(.is-visible) { opacity:0;transform:translateY(14px); }
.claimreport-reveal { transition:opacity .5s ease,transform .5s cubic-bezier(.2,.7,.2,1); }
.claimreport-reveal.is-visible { opacity:1;transform:none; }
.report-print-hide { display:none !important; }
.claimreport-print-header,
.claimreport-print-footer { display:none; }
.claimreport-final-area { display:contents; }

@media (max-width:1199.98px) {
    .claimreport-action-row { grid-template-columns:70px minmax(180px,1.2fr) minmax(180px,1.4fr) 130px; }
    .claimreport-action-row .claimreport-action-field:nth-child(5),
    .claimreport-action-row .claimreport-action-field:nth-child(6) { grid-column:auto; }
}
@media (max-width:991.98px) {
    .claimreport-actions { justify-content:flex-start; }
    .claimreport-summary { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .claimreport-meta-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .claimreport-print-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .claimreport-action-row { grid-template-columns:repeat(2,minmax(0,1fr)); }
}
@media (max-width:767.98px) {
    .claimreport-shell { margin-inline:-2px; }
    .claimreport-hero { border-radius:22px !important; }
    .claimreport-hero .card-body { padding:1.15rem !important; }
    .claimreport-title { font-size:1.85rem;line-height:1.08; }
    .claimreport-subtitle { font-size:.92rem; }
    .claimreport-actions { display:grid;grid-template-columns:1fr; }
    .claimreport-actions .btn { width:100%; }
    .claimreport-card,.claimreport-step,.claimreport-action-section,.claimreport-files,.claimreport-print-panel,.claimreport-signature { border-radius:18px !important; }
    .claimreport-meta-grid,.claimreport-text-grid,.claimreport-print-grid,.claimreport-action-row { grid-template-columns:1fr; }
    .claimreport-action-row { gap:.52rem;padding:.78rem; }
    .claimreport-action-field { display:grid;grid-template-columns:102px minmax(0,1fr);gap:.55rem;align-items:start; }
    .claimreport-action-label { margin:0;padding-top:.1rem; }
    .claimreport-info-popover { left:10px !important;right:10px !important;top:auto !important;bottom:max(10px,env(safe-area-inset-bottom)) !important;width:auto;max-height:calc(100dvh - 72px);border-radius:21px; }
    .claimreport-info-body { max-height:calc(100dvh - 145px); }
    .claimreport-info-close { width:42px;height:42px; }
}
@media (max-width:420px) {
    .claimreport-summary { grid-template-columns:1fr 1fr;gap:.48rem; }
    .claimreport-summary-item { padding:.62rem .66rem; }
    .claimreport-summary-value { font-size:1.05rem; }
    .claimreport-action-field { grid-template-columns:88px minmax(0,1fr); }
}
@media (prefers-reduced-motion:reduce) {
    .claimreport-tone-critical.claimreport-hero,.claimreport-action-row.is-critical { animation:none !important; }
    .claimreport-reveal,.claimreport-info-popover,.claimreport-print-option,.claimreport-info-icon { transition:none !important;transform:none !important; }
    html.claimreport-reveal-ready .claimreport-reveal:not(.is-visible) { opacity:1;transform:none; }
}

@media print {
    @page {
        size: A4 portrait;
        margin: 24mm 12mm 18mm 12mm;

        @top-left {
            content: "";
            width: 44mm;
            height: 14mm;
            background-image: url("assets/logo-reklamation8d-light.png");
            background-repeat: no-repeat;
            background-position: left center;
            background-size: contain;
            border-bottom: .45mm solid #0f172a;
        }

        @top-center {
            content: "";
            border-bottom: .45mm solid #0f172a;
        }

        @top-right {
            content:
                <?= json_encode((string)$claim['claim_number'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
                "\A "
                <?= json_encode((string)$claim['short_description'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
            white-space: pre-line;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 7pt;
            font-weight: 700;
            line-height: 1.2;
            color: #0f172a;
            vertical-align: middle;
            text-align: right;
            border-bottom: .45mm solid #0f172a;
        }

        @bottom-left {
            content: "Reklamation8D · Internes QM-Dokument";
            font-family: Arial, Helvetica, sans-serif;
            font-size: 6.5pt;
            font-weight: 700;
            color: #64748b;
            border-top: .25mm solid #cbd5e1;
            vertical-align: middle;
        }

        @bottom-center {
            content: "Seite " counter(page) " / " counter(pages);
            font-family: Arial, Helvetica, sans-serif;
            font-size: 6.5pt;
            font-weight: 700;
            color: #64748b;
            border-top: .25mm solid #cbd5e1;
            vertical-align: middle;
        }

        @bottom-right {
            content: <?= json_encode('VERTRAULICH · ' . (string)$claim['claim_number'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 6.5pt;
            font-weight: 700;
            color: #475569;
            border-top: .25mm solid #cbd5e1;
            vertical-align: middle;
            text-align: right;
        }
    }

    *, *::before, *::after {
        box-sizing: border-box !important;
    }

    html,
    body {
        background: #fff !important;
        color: #111827 !important;
        font-family: Arial, Helvetica, sans-serif !important;
        font-size: 8.8pt !important;
        line-height: 1.38 !important;
        margin: 0 !important;
        padding: 0 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    body > nav,
    body > footer,
    .navbar,
    .app-navbar-light,
    .app-footer,
    .footer,
    .alert,
    .claimreport-info-popover,
    .claimreport-info-backdrop,
    .no-print {
        display: none !important;
    }

    main,
    .container,
    .container-fluid {
        width: 100% !important;
        max-width: none !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    .claimreport-shell {
        width: 100% !important;
        max-width: none !important;
        margin: 0 !important;
        padding: 0 !important;
        color: #111827 !important;
    }

    .claimreport-reveal,
    .claimreport-reveal:not(.is-visible),
    html.claimreport-reveal-ready .claimreport-reveal:not(.is-visible) {
        opacity: 1 !important;
        transform: none !important;
        transition: none !important;
    }

    /* Kopf- und Fußzeilen werden über die CSS-Seitenränder (@page) auf jeder Seite wiederholt. */
    .claimreport-print-header,
    .claimreport-print-footer {
        display: none !important;
    }

    .claimreport-hero,
    .claimreport-card,
    .claimreport-step,
    .claimreport-action-section,
    .claimreport-files,
    .claimreport-signature,
    .claimreport-file-card,
    .claimreport-meta-item,
    .claimreport-text-block,
    .claimreport-step-description,
    .claimreport-action-row {
        box-shadow: none !important;
        animation: none !important;
        filter: none !important;
    }

    /* Der Titel steht in der wiederholten Kopfzeile; hier bleiben nur die Kennzahlen. */
    .claimreport-hero {
        border: 0 !important;
        border-radius: 0 !important;
        background: #fff !important;
        margin: 0 0 4mm !important;
        overflow: visible !important;
        break-inside: avoid-page;
        page-break-inside: avoid;
    }

    .claimreport-hero::after,
    .claimreport-hero .row.g-3.align-items-center {
        display: none !important;
    }

    .claimreport-hero .card-body {
        padding: 0 !important;
    }

    .claimreport-summary {
        display: grid !important;
        grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
        gap: 2.1mm !important;
        margin: 0 !important;
    }

    .claimreport-summary-item {
        min-width: 0 !important;
        padding: 2mm 2.3mm !important;
        border: .28mm solid #cfd6df !important;
        border-radius: 1.2mm !important;
        background: #f8fafc !important;
        break-inside: avoid-page;
        page-break-inside: avoid;
    }

    .claimreport-summary-label {
        font-size: 6.1pt !important;
        color: #64748b !important;
    }

    .claimreport-summary-value {
        margin-top: .65mm !important;
        font-size: 9.5pt !important;
        line-height: 1.12 !important;
        color: #111827 !important;
    }

    .claimreport-card,
    .claimreport-action-section,
    .claimreport-files,
    .claimreport-step {
        margin: 0 0 3mm !important;
        border: .3mm solid #aeb8c5 !important;
        border-radius: 1.35mm !important;
        background: #fff !important;
        overflow: visible !important;
    }

    .claimreport-card {
        break-inside: avoid-page;
        page-break-inside: avoid;
    }

    .claimreport-step {
        border-left: 1mm solid var(--step-accent) !important;
        break-inside: avoid-page;
        page-break-inside: avoid;
    }

    .claimreport-action-section {
        break-inside: auto;
        page-break-inside: auto;
    }

    .claimreport-files {
        break-inside: auto;
        page-break-inside: auto;
    }

    .claimreport-final-area {
        display: block !important;
    }

    .claimreport-final-area.is-compact {
        break-inside: avoid-page !important;
        page-break-inside: avoid !important;
    }

    .claimreport-card > .card-header,
    .claimreport-step > .card-header,
    .claimreport-action-section > .card-header,
    .claimreport-files > .card-header {
        padding: 2.35mm 2.8mm !important;
        background: #f4f6f9 !important;
        border-bottom: .25mm solid #d7dde5 !important;
        break-after: avoid-page;
        page-break-after: avoid;
    }

    .claimreport-card > .card-body,
    .claimreport-step > .card-body,
    .claimreport-files > .card-body {
        padding: 2.3mm !important;
    }

    .claimreport-section-title,
    .claimreport-step-name {
        font-size: 9.2pt !important;
        line-height: 1.18 !important;
        color: #111827 !important;
    }

    .claimreport-section-copy {
        margin-top: .5mm !important;
        font-size: 6.7pt !important;
        line-height: 1.25 !important;
        color: #64748b !important;
    }

    .claimreport-meta-grid {
        display: grid !important;
        grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
        gap: 1.8mm !important;
        margin: 0 0 2.3mm !important;
    }

    .claimreport-meta-item {
        min-width: 0 !important;
        padding: 1.9mm 2.15mm !important;
        border: .25mm solid #d8dee8 !important;
        border-radius: 1.1mm !important;
        background: #fff !important;
        break-inside: avoid-page;
        page-break-inside: avoid;
    }

    .claimreport-meta-item.is-accent {
        background: #f8fafc !important;
        border-color: #b8c1cc !important;
    }

    .claimreport-meta-label,
    .claimreport-action-label,
    .claimreport-text-title {
        font-size: 5.9pt !important;
        line-height: 1.18 !important;
        letter-spacing: .03em !important;
        color: #64748b !important;
    }

    .claimreport-meta-value {
        margin-top: .5mm !important;
        font-size: 7.7pt !important;
        line-height: 1.22 !important;
        color: #111827 !important;
        overflow-wrap: break-word !important;
        word-break: normal !important;
    }

    .claimreport-text-grid {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 1.8mm !important;
    }

    .claimreport-text-block {
        padding: 2.35mm !important;
        border: .25mm solid #d8dee8 !important;
        border-radius: 1.1mm !important;
        background: #fff !important;
        font-size: 7.7pt !important;
        line-height: 1.34 !important;
        break-inside: avoid-page;
        page-break-inside: avoid;
        orphans: 3;
        widows: 3;
    }

    .claimreport-step-head {
        flex-wrap: nowrap !important;
        gap: 2.2mm !important;
    }

    .claimreport-step-title {
        gap: 2mm !important;
    }

    .claimreport-step-key {
        width: 7.6mm !important;
        height: 5.7mm !important;
        border-radius: 1.05mm !important;
        background: var(--step-accent) !important;
        color: #fff !important;
        font-size: 7.1pt !important;
    }

    .claimreport-step.is-open .claimreport-step-key {
        color: #334155 !important;
        background: #e2e8f0 !important;
    }

    .claimreport-step-description {
        display: none !important;
    }

    .claimreport-step-content {
        font-size: 7.8pt !important;
        line-height: 1.35 !important;
        color: #111827 !important;
        overflow-wrap: break-word !important;
        word-break: normal !important;
        orphans: 3;
        widows: 3;
    }

    .claimreport-step-files-title {
        margin-top: 2.2mm !important;
        font-size: 6.8pt !important;
        break-after: avoid-page;
        page-break-after: avoid;
    }

    .claimreport-step .row.g-3,
    .claimreport-files .row.g-3 {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 2.2mm !important;
        margin: 1.8mm 0 0 !important;
    }

    .claimreport-step .row.g-3 > [class*='col-'],
    .claimreport-files .row.g-3 > [class*='col-'] {
        width: auto !important;
        max-width: none !important;
        padding: 0 !important;
        margin: 0 !important;
        break-inside: avoid-page;
        page-break-inside: avoid;
    }

    .claimreport-file-card,
    .report-file-card {
        padding: 2mm !important;
        border: .25mm solid #cfd6df !important;
        border-radius: 1.1mm !important;
        background: #fff !important;
        break-inside: avoid-page;
        page-break-inside: avoid;
    }

    .report-photo {
        display: block;
        width: 100% !important;
        max-width: 100% !important;
        max-height: 45mm !important;
        object-fit: contain !important;
        border-radius: .8mm !important;
        break-inside: avoid-page;
        page-break-inside: avoid;
    }

    .report-attachment-placeholder {
        min-height: auto !important;
        padding: 2.2mm !important;
        font-size: 6.8pt !important;
    }

    .claimreport-actions-list {
        display: grid !important;
        gap: 2mm !important;
        padding: 2.5mm !important;
    }

    .claimreport-action-row {
        display: grid !important;
        grid-template-columns: 18mm minmax(0, 1fr) 31mm 24mm !important;
        grid-auto-rows: auto !important;
        gap: 1.5mm 2.8mm !important;
        align-items: start !important;
        padding: 2.45mm 2.8mm !important;
        border: .35mm solid var(--action-accent) !important;
        border-left-width: .9mm !important;
        border-radius: 1.2mm !important;
        background: #fff !important;
        break-inside: avoid-page;
        page-break-inside: avoid;
    }

    .claimreport-action-row .claimreport-action-field {
        min-width: 0 !important;
        display: block !important;
    }

    .claimreport-action-row .claimreport-action-field:nth-child(1) { grid-column: 1; grid-row: 1; }
    .claimreport-action-row .claimreport-action-field:nth-child(2) { grid-column: 2 / 5; grid-row: 1; }
    .claimreport-action-row .claimreport-action-field:nth-child(3) {
        grid-column: 1 / 5;
        grid-row: 2;
        padding-top: 1.45mm;
        border-top: .22mm solid #e2e8f0;
    }
    .claimreport-action-row .claimreport-action-field:nth-child(4) { grid-column: 1 / 3; grid-row: 3; }
    .claimreport-action-row .claimreport-action-field:nth-child(5) { grid-column: 3; grid-row: 3; }
    .claimreport-action-row .claimreport-action-field:nth-child(6) { grid-column: 4; grid-row: 3; }

    .claimreport-action-label {
        margin: 0 0 .6mm !important;
        padding: 0 !important;
        white-space: normal !important;
    }

    .claimreport-action-value {
        font-size: 7.7pt !important;
        line-height: 1.3 !important;
        color: #111827 !important;
        overflow-wrap: break-word !important;
        word-break: normal !important;
        white-space: normal !important;
    }

    .claimreport-action-title {
        font-size: 8.2pt !important;
        font-weight: 800 !important;
    }

    .claimreport-action-due {
        color: var(--action-accent) !important;
        font-weight: 800 !important;
        white-space: nowrap !important;
    }

    [data-print-section='signaturen'] {
        margin-top: 2.5mm !important;
        break-inside: avoid-page !important;
        page-break-inside: avoid !important;
    }

    [data-print-section='signaturen'] .row {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 4mm !important;
        margin: 0 !important;
    }

    [data-print-section='signaturen'] .row > [class*='col-'] {
        width: auto !important;
        padding: 0 !important;
    }

    .claimreport-signature {
        min-height: 18mm !important;
        padding: 3.2mm !important;
        border: .3mm solid #98a2b3 !important;
        border-radius: 0 !important;
        background: #fff !important;
        break-inside: avoid-page;
        page-break-inside: avoid;
    }

    .claimreport-signature-line {
        padding-top: 1.7mm !important;
        border-top: .25mm solid #64748b !important;
        font-size: 6.8pt !important;
    }

    .badge {
        border-radius: .9mm !important;
        font-size: 6.1pt !important;
        line-height: 1.08 !important;
        padding: .8mm 1.25mm !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    a,
    a:visited {
        color: inherit !important;
        text-decoration: none !important;
    }
}



</style>
<script>document.documentElement.classList.add('claimreport-reveal-ready');</script>

<div class="claimreport-print-header" aria-hidden="true">
    <div class="claimreport-print-brand">
        <img src="assets/logo-reklamation8d-light.png" class="claimreport-print-logo" alt="Reklamation8D">
    </div>
    <div class="claimreport-print-header-meta">
        <strong><?= e($claim['claim_number']) ?></strong>
        <?= e($claim['short_description']) ?>
    </div>
</div>

<div class="claimreport-shell">
    <section class="card claimreport-hero claimreport-tone-<?= e($claimReportTone) ?> mb-3 claimreport-reveal is-visible" id="claimReportHero">
        <div class="card-body p-4 p-lg-4">
            <div class="row g-3 align-items-center">
                <div class="col-lg-8">
                    <div class="claimreport-kicker mb-2">8D-Bericht · <?= e($claim['claim_number']) ?></div>
                    <div class="claimreport-title-row">
                        <h1 class="claimreport-title h2 fw-bold mb-0">8D-Reklamationsbericht</h1>
                        <?= claim_report_info('8D-Reklamationsbericht', 'Der Bericht bündelt die aktuellen Kopfdaten, D1 bis D8, Maßnahmen und zugeordneten Nachweise dieser Reklamation. Die Bildschirmdarstellung ist interaktiv; beim Drucken werden Bedienelemente und Animationen automatisch entfernt.') ?>
                    </div>
                    <div class="claimreport-subtitle mt-2">
                        <?= e($claim['short_description']) ?> · erstellt am <?= e($reportGeneratedAt) ?>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="claimreport-actions no-print">
                        <a href="claim_view.php?id=<?= (int)$claim['id'] ?>" class="btn btn-outline-secondary">Zur Reklamation</a>
                        <button type="button" class="btn btn-primary" onclick="openReportPrintOptions()">Als PDF drucken</button>
                    </div>
                </div>
            </div>

            <div class="claimreport-summary">
                <div class="claimreport-summary-item">
                    <div class="claimreport-summary-label">Status</div>
                    <div class="claimreport-summary-value"><?= e(status_label($claim['status'])) ?></div>
                </div>
                <div class="claimreport-summary-item">
                    <div class="claimreport-summary-label">Priorität</div>
                    <div class="claimreport-summary-value"><?= e(priority_label($claim['priority'])) ?></div>
                </div>
                <div class="claimreport-summary-item">
                    <div class="claimreport-summary-label">8D erledigt</div>
                    <div class="claimreport-summary-value"><?= (int)$doneStepCount ?>/<?= count($steps) ?></div>
                </div>
                <div class="claimreport-summary-item">
                    <div class="claimreport-summary-label">Offene Maßnahmen</div>
                    <div class="claimreport-summary-value"><?= (int)$openActionCount ?></div>
                </div>
            </div>
        </div>
    </section>

    <section id="reportPrintPanel" class="card claimreport-print-panel no-print mb-3 claimreport-reveal" hidden>
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="claimreport-heading-row">
                        <h2 class="claimreport-section-title">Druckauswahl</h2>
                        <?= claim_report_info('Druckauswahl', 'Hier bestimmst du, welche Bereiche in der PDF- oder Papierausgabe erscheinen. Nicht ausgewählte Bereiche werden nur für den Druck ausgeblendet; im System werden keine Daten verändert.') ?>
                    </div>
                    <div class="claimreport-section-copy">Kundenversionen oder interne Berichte gezielt zusammenstellen.</div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="closeReportPrintOptions()">Schließen</button>
            </div>
        </div>
        <div class="card-body p-3">
            <div class="claimreport-print-note mb-3">Wähle die Bereiche aus, die im PDF erscheinen sollen. Die Druckansicht verwendet ein eigenes A4-Dokumentlayout mit Logo-Kopf, kompakten D-Schritten, sauberen Maßnahmenkarten und kontrollierten Seitenumbrüchen. Der Bericht besitzt eine eigene Kopfzeile mit Logo sowie eine eigene Fußzeile mit Seitennummer auf jeder A4-Seite. Für eine vollständig saubere PDF in Chrome/Edge bitte zusätzlich die Browser-Option „Kopf- und Fußzeilen“ deaktivieren; Skalierung 100 % verwenden.</div>
            <div class="claimreport-print-grid mb-3">
                <label class="claimreport-print-option"><input class="form-check-input mt-1" type="checkbox" data-report-print-option value="kopf" checked><span><span class="claimreport-print-option-title">Kopfdaten</span><span class="claimreport-print-option-sub">Nummer, Partner, Artikel, Status und Beschreibung</span></span></label>
                <?php foreach ($steps as $printStep): ?>
                    <label class="claimreport-print-option"><input class="form-check-input mt-1" type="checkbox" data-report-print-option value="<?= e($printStep['step_key']) ?>" checked><span><span class="claimreport-print-option-title"><?= e($printStep['step_key']) ?> · <?= e($printStep['title']) ?></span><span class="claimreport-print-option-sub">8D-Schritt im Bericht anzeigen</span></span></label>
                <?php endforeach; ?>
                <label class="claimreport-print-option"><input class="form-check-input mt-1" type="checkbox" data-report-print-option value="massnahmen" checked><span><span class="claimreport-print-option-title">Maßnahmen</span><span class="claimreport-print-option-sub">Aufgaben, Fristen und Status</span></span></label>
                <label class="claimreport-print-option"><input class="form-check-input mt-1" type="checkbox" data-report-print-option value="fotos" checked><span><span class="claimreport-print-option-title">Bilder / Anhänge</span><span class="claimreport-print-option-sub">Nachweise innerhalb der D-Punkte und allgemeine Anhänge</span></span></label>
                <label class="claimreport-print-option"><input class="form-check-input mt-1" type="checkbox" data-report-print-option value="signaturen" checked><span><span class="claimreport-print-option-title">Unterschriften</span><span class="claimreport-print-option-sub">Freigabefelder am Ende des Berichts</span></span></label>
            </div>
            <div class="d-flex flex-wrap justify-content-between gap-2">
                <div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-sm btn-outline-secondary" onclick="setReportPrintSelection(true)">Alle auswählen</button><button type="button" class="btn btn-sm btn-outline-secondary" onclick="setReportPrintSelection(false)">Alle abwählen</button></div>
                <div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-outline-secondary" onclick="closeReportPrintOptions()">Abbrechen</button><button type="button" class="btn btn-primary" onclick="printSelectedReport()">Auswahl drucken</button></div>
            </div>
        </div>
    </section>

    <section class="card claimreport-card claimreport-tone-<?= e($claimReportTone) ?> mb-3 claimreport-reveal" data-print-section="kopf">
        <div class="card-header">
            <div class="claimreport-heading-row">
                <h2 class="claimreport-section-title">Kopfdaten</h2>
                <?= claim_report_info('Kopfdaten', 'Die Kopfdaten beschreiben den Reklamationsfall unabhängig von den einzelnen D-Schritten. Sie werden aus dem aktuell gespeicherten Stand der Reklamation übernommen.') ?>
            </div>
            <div class="claimreport-section-copy">Identifikation, Einordnung, Partner und zentrale Beschreibung.</div>
        </div>
        <div class="card-body p-3">
            <div class="claimreport-meta-grid mb-3">
                <div class="claimreport-meta-item is-accent"><div class="claimreport-meta-label">Reklamationsnummer <?= claim_report_info('Reklamationsnummer', 'Eindeutige Kennung des Reklamationsfalls. Über diese Nummer wird der Fall in Übersichten, Berichten und Abstimmungen wiedergefunden.') ?></div><div class="claimreport-meta-value"><?= e($claim['claim_number']) ?></div></div>
                <div class="claimreport-meta-item"><div class="claimreport-meta-label">Standort</div><div class="claimreport-meta-value"><?= location_badge(isset($claim['standort_id']) ? (int)$claim['standort_id'] : null) ?></div></div>
                <div class="claimreport-meta-item"><div class="claimreport-meta-label">Art</div><div class="claimreport-meta-value"><?= e(status_label($claim['claim_type'])) ?></div></div>
                <div class="claimreport-meta-item is-accent"><div class="claimreport-meta-label">Status <?= claim_report_info('Status', 'Zeigt den aktuellen Bearbeitungsstand des gesamten Reklamationsfalls. Der Status des Falls ist unabhängig von einzelnen Maßnahmen oder D-Schritten.') ?></div><div class="claimreport-meta-value"><?= e(status_label($claim['status'])) ?></div></div>
                <div class="claimreport-meta-item is-accent"><div class="claimreport-meta-label">Priorität <?= claim_report_info('Priorität', 'Kennzeichnet die fachliche Dringlichkeit der Reklamation. Kritische aktive Fälle werden in der Bildschirmansicht rot hervorgehoben; abgeschlossene Fälle bleiben neutral.') ?></div><div class="claimreport-meta-value"><?= e(priority_label($claim['priority'])) ?></div></div>
                <?php if (!empty($claim['source_module']) || !empty($claim['source_number'])): ?>
                    <div class="claimreport-meta-item"><div class="claimreport-meta-label">Quelle <?= claim_report_info('Quelle', 'Dokumentiert, aus welchem Modul oder Vorgang die Reklamation entstanden ist. Die Quellnummer hilft bei der Rückverfolgung zum Ursprung.') ?></div><div class="claimreport-meta-value"><?= e($claim['source_module'] ?: '-') ?></div></div>
                    <div class="claimreport-meta-item"><div class="claimreport-meta-label">Quellnummer</div><div class="claimreport-meta-value"><?= e($claim['source_number'] ?: '-') ?></div></div>
                <?php endif; ?>
                <div class="claimreport-meta-item"><div class="claimreport-meta-label">Kunde / Lieferant / Bereich</div><div class="claimreport-meta-value"><?= e($claim['partner_name']) ?></div></div>
                <div class="claimreport-meta-item"><div class="claimreport-meta-label">Verantwortlich <?= claim_report_info('Verantwortlich', 'Zentrale verantwortliche Person für den Reklamationsfall. Einzelne Maßnahmen können zusätzlich andere Verantwortliche haben.') ?></div><div class="claimreport-meta-value"><?= e($claim['responsible_name'] ?? '-') ?></div></div>
                <div class="claimreport-meta-item"><div class="claimreport-meta-label">Erstellt von</div><div class="claimreport-meta-value"><?= e($claim['creator_name'] ?? '-') ?></div></div>
                <div class="claimreport-meta-item"><div class="claimreport-meta-label">Artikelnummer</div><div class="claimreport-meta-value"><?= e($claim['article_number'] ?: '-') ?></div></div>
                <div class="claimreport-meta-item"><div class="claimreport-meta-label">Artikelbezeichnung</div><div class="claimreport-meta-value"><?= e($claim['article_name'] ?: '-') ?></div></div>
                <div class="claimreport-meta-item"><div class="claimreport-meta-label">Menge betroffen</div><div class="claimreport-meta-value"><?= e((string)($claim['quantity_affected'] ?? '-')) ?></div></div>
                <div class="claimreport-meta-item"><div class="claimreport-meta-label">Reklamationsdatum</div><div class="claimreport-meta-value"><?= e($claim['claim_date']) ?></div></div>
            </div>

            <div class="claimreport-text-grid">
                <div class="claimreport-text-block"><div class="claimreport-text-title">Kurzbeschreibung <?= claim_report_info('Kurzbeschreibung', 'Kurzer Titel des Reklamationsfalls für Listen, Suche und schnelle Zuordnung.') ?></div><div><?= nl2br(e($claim['short_description'])) ?></div></div>
                <div class="claimreport-text-block"><div class="claimreport-text-title">Problembeschreibung <?= claim_report_info('Problembeschreibung', 'Ausführliche Beschreibung des gemeldeten Problems. Die detaillierte 8D-Bearbeitung erfolgt anschließend in D1 bis D8.') ?></div><div><?= nl2br(e($claim['problem_description'] ?: '-')) ?></div></div>
            </div>
        </div>
    </section>

    <?php require __DIR__ . '/includes/8d_report_extra.php'; ?>

    <?php foreach ($steps as $step): ?>
        <?php $stepTone = claim_report_step_tone($step); ?>
        <section class="card claimreport-step is-<?= e($stepTone) ?> mb-3 claimreport-reveal" data-print-section="<?= e($step['step_key']) ?>">
            <div class="card-header">
                <div class="claimreport-step-head">
                    <div class="claimreport-step-title">
                        <span class="claimreport-step-key"><?= e($step['step_key']) ?></span>
                        <div>
                            <div class="claimreport-heading-row"><span class="claimreport-step-name"><?= e($step['title']) ?></span><?= claim_report_info((string)$step['step_key'] . ' · ' . (string)$step['title'], (string)$step['description']) ?></div>
                            <div class="claimreport-section-copy"><?= e($step['description']) ?></div>
                        </div>
                    </div>
                    <span class="badge bg-light text-dark border"><?= e(status_label($step['status'])) ?></span>
                </div>
            </div>
            <div class="card-body p-3">
                <div class="claimreport-step-description">Soll/Inhalt des Schrittes: <?= e($step['description']) ?></div>
                <div class="claimreport-step-content"><?= nl2br(e($step['content'] ?: 'Keine Angabe.')) ?></div>

                <?php $stepFiles = $filesByStep[strtoupper((string)$step['step_key'])] ?? []; ?>
                <?php if ($stepFiles): ?>
                    <div class="mt-3" data-print-section="fotos">
                        <div class="claimreport-step-files-title">Bilder / Nachweise zu <?= e($step['step_key']) ?> <?= claim_report_info('Bilder / Nachweise', 'Hier erscheinen Dateien, die direkt diesem D-Schritt zugeordnet wurden. Sie können bei der Druckauswahl gemeinsam über „Bilder / Anhänge“ ein- oder ausgeblendet werden.') ?> <span class="badge bg-light text-dark border"><?= count($stepFiles) ?></span></div>
                        <div class="row g-3 mt-1">
                            <?php foreach ($stepFiles as $file): ?>
                                <?php ob_start(); render_report_file_card($file); $renderedFileCard = ob_get_clean(); echo str_replace('report-file-card', 'report-file-card claimreport-file-card', $renderedFileCard); ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endforeach; ?>

    <section class="card claimreport-action-section mb-3 claimreport-reveal" data-print-section="massnahmen">
        <div class="card-header">
            <div class="claimreport-heading-row"><h2 class="claimreport-section-title">Maßnahmen</h2><?= claim_report_info('Maßnahmen', 'Alle zum Reklamationsfall gespeicherten Maßnahmen. Die farbliche Außenkante folgt der zentralen Maßnahmen-Ampel: kritisch rot, Warnbereich gelb und unkritisch dunkel. Abgeschlossene Maßnahmen bleiben neutral.', 'Die Frist übernimmt in der Bildschirmansicht dieselbe Farbe wie die Border der Maßnahme.') ?></div>
            <div class="claimreport-section-copy"><?= count($actions) ?> Maßnahme<?= count($actions) === 1 ? '' : 'n' ?> · davon <?= (int)$openActionCount ?> offen/in Bearbeitung.</div>
        </div>
        <?php if ($actions): ?>
            <div class="claimreport-actions-list">
                <?php foreach ($actions as $action): ?>
                    <?php $actionTone = claim_report_action_tone($action); ?>
                    <div class="claimreport-action-row is-<?= e($actionTone) ?>">
                        <div class="claimreport-action-field"><div class="claimreport-action-label">D-Schritt</div><div class="claimreport-action-value"><span class="badge bg-secondary"><?= e($action['step_key']) ?></span></div></div>
                        <div class="claimreport-action-field"><div class="claimreport-action-label">Maßnahme</div><div class="claimreport-action-value claimreport-action-title"><?= e($action['title']) ?></div></div>
                        <div class="claimreport-action-field"><div class="claimreport-action-label">Beschreibung</div><div class="claimreport-action-value"><?= e($action['description'] ?: '-') ?></div></div>
                        <div class="claimreport-action-field"><div class="claimreport-action-label">Verantwortlich</div><div class="claimreport-action-value"><?= e($action['responsible_name'] ?? '-') ?></div></div>
                        <div class="claimreport-action-field"><div class="claimreport-action-label">Frist <?= claim_report_info('Frist', 'Fälligkeitsdatum der Maßnahme. In der Bildschirmansicht übernimmt die Frist die Farbe der Maßnahmen-Border; überschrittene Fristen werden durch die Ampellogik kritisch eingestuft.') ?></div><div class="claimreport-action-value claimreport-action-due"><?= e($action['due_date'] ?: '-') ?></div></div>
                        <div class="claimreport-action-field"><div class="claimreport-action-label">Status</div><div class="claimreport-action-value"><?= e(status_label($action['status'])) ?></div></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="p-4 text-center text-muted">Keine Maßnahmen vorhanden.</div>
        <?php endif; ?>
    </section>

    <div class="claimreport-final-area<?= count($generalReportFiles) <= 2 ? ' is-compact' : '' ?>">
    <section class="card claimreport-files mb-3 claimreport-reveal" data-print-section="fotos">
        <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <div>
                <div class="claimreport-heading-row"><h2 class="claimreport-section-title">Allgemeine Anhänge ohne D-Zuordnung</h2><?= claim_report_info('Allgemeine Anhänge', 'Dateien ohne direkte Zuordnung zu D1–D8 werden hier gesammelt. Bereits einem D-Schritt zugeordnete Nachweise erscheinen direkt beim jeweiligen Schritt.') ?></div>
                <div class="claimreport-section-copy">Nachweise, die keinem einzelnen D-Schritt zugeordnet wurden.</div>
            </div>
            <span class="badge bg-light text-dark border"><?= count($generalReportFiles) ?> Datei<?= count($generalReportFiles) === 1 ? '' : 'en' ?></span>
        </div>
        <div class="card-body">
            <?php if (!$files): ?>
                <div class="text-muted">Keine Anhänge vorhanden.</div>
            <?php elseif (!$generalReportFiles): ?>
                <div class="text-muted">Alle Bilder und Anhänge sind direkt den passenden D-Punkten zugeordnet.</div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($generalReportFiles as $file): ?>
                        <?php ob_start(); render_report_file_card($file); $renderedFileCard = ob_get_clean(); echo str_replace('report-file-card', 'report-file-card claimreport-file-card', $renderedFileCard); ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="claimreport-reveal" data-print-section="signaturen">
        <div class="claimreport-heading-row mb-2"><h2 class="claimreport-section-title">Freigaben / Unterschriften</h2><?= claim_report_info('Freigaben / Unterschriften', 'Diese Felder sind für eine ausgedruckte oder als PDF weitergegebene Berichtsversion vorgesehen. Sie verändern keine Freigaben im digitalen System.') ?></div>
        <div class="row g-3">
            <div class="col-md-6"><div class="claimreport-signature"><div class="claimreport-signature-line">Datum / Unterschrift Verantwortlicher</div></div></div>
            <div class="col-md-6"><div class="claimreport-signature"><div class="claimreport-signature-line">Datum / Freigabe Qualität</div></div></div>
        </div>
    </section>
    </div>
</div>

<div class="claimreport-print-footer" aria-hidden="true">
    <div class="claimreport-print-footer-main"><strong>Reklamation8D</strong> · Internes QM-Dokument · Stand <?= e($reportGeneratedAt) ?></div>
    <div class="claimreport-print-footer-meta">Vertraulich · <?= e($claim['claim_number']) ?></div>
</div>

<div class="claimreport-info-backdrop no-print" id="claimReportInfoBackdrop"></div>
<div class="claimreport-info-popover no-print" id="claimReportInfoPopover" role="dialog" aria-modal="false" aria-hidden="true">
    <div class="claimreport-info-head"><div><div class="claimreport-info-kicker">Info</div><div class="claimreport-info-title" id="claimReportInfoTitle"></div></div><button type="button" class="claimreport-info-close" id="claimReportInfoClose" aria-label="Info schließen">×</button></div>
    <div class="claimreport-info-body" id="claimReportInfoBody"></div>
</div>

<script>
function openReportPrintOptions() {
    const panel = document.getElementById('reportPrintPanel');
    if (!panel) { window.print(); return; }
    panel.hidden = false;
    panel.classList.add('is-visible');
    panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
}
function closeReportPrintOptions() {
    const panel = document.getElementById('reportPrintPanel');
    if (panel) panel.hidden = true;
    restoreReportPrintSections();
}
function setReportPrintSelection(checked) {
    document.querySelectorAll('[data-report-print-option]').forEach(function (input) { input.checked = checked; });
}
function restoreReportPrintSections() {
    document.querySelectorAll('[data-print-section]').forEach(function (section) { section.classList.remove('report-print-hide'); });
}
const claimReportOriginalTitle = document.title;
const claimReportPrintTitle = <?= json_encode('8D-Bericht_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)$claim['claim_number']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

function printSelectedReport() {
    const selected = Array.from(document.querySelectorAll('[data-report-print-option]:checked')).map(function (input) { return input.value; });
    if (!selected.length) { alert('Bitte mindestens einen Bereich für den Druck auswählen.'); return; }
    document.querySelectorAll('[data-print-section]').forEach(function (section) {
        const key = section.getAttribute('data-print-section');
        section.classList.toggle('report-print-hide', selected.indexOf(key) === -1);
    });
    document.title = claimReportPrintTitle;
    window.print();
}
window.addEventListener('afterprint', function () {
    restoreReportPrintSections();
    document.title = claimReportOriginalTitle;
});

(function () {
    const hero = document.getElementById('claimReportHero');
    if (hero && window.matchMedia('(hover:hover) and (pointer:fine)').matches) {
        hero.addEventListener('pointermove', function (event) {
            const rect = hero.getBoundingClientRect();
            hero.style.setProperty('--cr-x', ((event.clientX - rect.left) / rect.width * 100).toFixed(1) + '%');
            hero.style.setProperty('--cr-y', ((event.clientY - rect.top) / rect.height * 100).toFixed(1) + '%');
        });
        hero.addEventListener('pointerleave', function () {
            hero.style.setProperty('--cr-x','82%'); hero.style.setProperty('--cr-y','20%');
        });
    }

    const revealItems = Array.from(document.querySelectorAll('.claimreport-reveal'));
    if ('IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        const observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) { entry.target.classList.add('is-visible'); observer.unobserve(entry.target); }
            });
        }, { threshold:.08, rootMargin:'0px 0px -24px 0px' });
        revealItems.forEach(function (item, index) { item.style.transitionDelay = Math.min(index * 35, 175) + 'ms'; observer.observe(item); });
    } else {
        revealItems.forEach(function (item) { item.classList.add('is-visible'); });
    }

    const popover = document.getElementById('claimReportInfoPopover');
    const backdrop = document.getElementById('claimReportInfoBackdrop');
    const titleEl = document.getElementById('claimReportInfoTitle');
    const bodyEl = document.getElementById('claimReportInfoBody');
    const closeBtn = document.getElementById('claimReportInfoClose');
    const buttons = Array.from(document.querySelectorAll('.claimreport-info-icon'));
    let activeButton = null;
    let pinned = false;
    let hideTimer = null;
    const isMobile = () => window.matchMedia('(max-width:767.98px)').matches;

    function buildBody(button) {
        const parts = String(button.dataset.reportInfo || '').split('||').map(s => s.trim()).filter(Boolean);
        bodyEl.innerHTML = '';
        parts.forEach(function (part) { const p = document.createElement('p'); p.textContent = part; bodyEl.appendChild(p); });
        if (button.dataset.reportInfoExample) {
            const box = document.createElement('div'); box.className = 'claimreport-info-example'; box.textContent = button.dataset.reportInfoExample; bodyEl.appendChild(box);
        }
    }
    function position(button) {
        if (!button || isMobile()) return;
        const r = button.getBoundingClientRect();
        const w = popover.offsetWidth || 400, h = popover.offsetHeight || 220, margin = 10;
        let left = r.right + 10, top = r.top - 12;
        if (left + w > window.innerWidth - margin) left = r.left - w - 10;
        if (left < margin) left = Math.max(margin, (window.innerWidth - w) / 2);
        if (top + h > window.innerHeight - margin) top = window.innerHeight - h - margin;
        if (top < margin) top = margin;
        popover.style.left = Math.round(left) + 'px'; popover.style.top = Math.round(top) + 'px'; popover.style.right = 'auto'; popover.style.bottom = 'auto';
    }
    function show(button, pin) {
        clearTimeout(hideTimer);
        if (activeButton && activeButton !== button) activeButton.setAttribute('aria-expanded','false');
        activeButton = button; pinned = !!pin;
        titleEl.textContent = button.dataset.reportInfoTitle || 'Info'; buildBody(button);
        button.setAttribute('aria-expanded','true'); popover.classList.add('is-open'); popover.setAttribute('aria-hidden','false');
        if (isMobile()) { backdrop.classList.add('is-open'); document.body.classList.add('claimreport-info-open'); }
        requestAnimationFrame(function () { position(button); });
    }
    function hide(force) {
        if (!force && pinned) return;
        clearTimeout(hideTimer); pinned = false;
        if (activeButton) activeButton.setAttribute('aria-expanded','false');
        activeButton = null; popover.classList.remove('is-open'); popover.setAttribute('aria-hidden','true'); backdrop.classList.remove('is-open'); document.body.classList.remove('claimreport-info-open');
    }
    function scheduleHide() { clearTimeout(hideTimer); hideTimer = setTimeout(function () { hide(false); }, 120); }

    buttons.forEach(function (button) {
        button.addEventListener('mouseenter', function () { if (!isMobile()) show(button, false); });
        button.addEventListener('mouseleave', function () { if (!isMobile()) scheduleHide(); });
        button.addEventListener('focus', function () { if (!isMobile()) show(button, false); });
        button.addEventListener('blur', function () { if (!isMobile() && !pinned) scheduleHide(); });
        button.addEventListener('click', function (event) {
            event.preventDefault(); event.stopPropagation();
            if (activeButton === button && pinned) { hide(true); return; }
            show(button, true);
        });
    });
    popover.addEventListener('mouseenter', function () { clearTimeout(hideTimer); });
    popover.addEventListener('mouseleave', function () { if (!isMobile() && !pinned) scheduleHide(); });
    closeBtn.addEventListener('click', function () { hide(true); });
    backdrop.addEventListener('click', function () { hide(true); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') hide(true); });
    document.addEventListener('click', function (event) { if (!event.target.closest('.claimreport-info-icon') && !event.target.closest('.claimreport-info-popover')) hide(true); });
    window.addEventListener('resize', function () { if (activeButton) { if (isMobile()) { backdrop.classList.add('is-open'); document.body.classList.add('claimreport-info-open'); } else { backdrop.classList.remove('is-open'); document.body.classList.remove('claimreport-info-open'); position(activeButton); } } });
    window.addEventListener('scroll', function () { if (activeButton && !isMobile()) position(activeButton); }, true);
})();
</script>

<?php require __DIR__ . '/footer.php'; ?>
