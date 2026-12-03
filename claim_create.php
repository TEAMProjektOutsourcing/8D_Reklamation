<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/claim_group_helper.php';
require_once __DIR__ . '/qm_helper.php';
require_once __DIR__ . '/includes/8d_extension.php';
require_once __DIR__ . '/includes/8d_email_helper.php';
require_once __DIR__ . '/includes/8d_documents.php';
require_once __DIR__ . '/includes/8d_partner_catalog.php';
require_login();

if (!can_edit()) {
    http_response_code(403);
    die('Keine Berechtigung.');
}

$selectedLocationId = selected_location_id();
$locations = user_allowed_locations((int)current_user()['id']);


function claim_group_canonical_key(array $group): string
{
    $name = strtolower(trim((string)($group['name'] ?? '')));

    if (strpos($name, 'logistik') !== false) {
        return 'logistik';
    }

    if (strpos($name, 'qualität') !== false || strpos($name, 'qualitaet') !== false || strpos($name, 'quality') !== false) {
        return 'qualitaet';
    }

    if (strpos($name, 'verkauf') !== false || strpos($name, 'vertrieb') !== false || strpos($name, 'sales') !== false) {
        return 'verkauf';
    }

    if (strpos($name, 'management') !== false || strpos($name, 'managment') !== false) {
        return 'management';
    }

    return $name;
}

function claim_group_dedupe_for_select(array $groups): array
{
    $out = [];

    foreach ($groups as $group) {
        $key = claim_group_canonical_key($group);

        if ($key === '') {
            $key = 'group_' . (int)($group['id'] ?? 0);
        }

        if (!isset($out[$key])) {
            $out[$key] = $group;
            continue;
        }

        $current = $out[$key];

        $groupHasLocation = !empty($group['standort_id']);
        $currentHasLocation = !empty($current['standort_id']);

        // Wenn globale und Standortgruppe doppelt existieren, bevorzugen wir die Standortgruppe.
        if ($groupHasLocation && !$currentHasLocation) {
            $out[$key] = $group;
            continue;
        }

        // Falls beide gleich sind, behalten wir die ältere ID.
        if ((int)($group['id'] ?? 0) < (int)($current['id'] ?? PHP_INT_MAX)) {
            $out[$key] = $group;
        }
    }

    $order = ['logistik' => 10, 'qualitaet' => 20, 'verkauf' => 30, 'management' => 40];

    uasort($out, static function (array $a, array $b) use ($order): int {
        $ak = claim_group_canonical_key($a);
        $bk = claim_group_canonical_key($b);

        $ao = $order[$ak] ?? 999;
        $bo = $order[$bk] ?? 999;

        if ($ao === $bo) {
            return strcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
        }

        return $ao <=> $bo;
    });

    return array_values($out);
}

function claim_group_owner_label(array $group): string
{
    $name = strtolower((string)($group['name'] ?? ''));
    $description = trim((string)($group['description'] ?? ''));

    if (strpos($name, 'logistik') !== false) {
        return 'Operations Leitung · Manuel Edel';
    }

    if (strpos($name, 'qualität') !== false || strpos($name, 'qualitaet') !== false || strpos($name, 'quality') !== false) {
        return 'Moritz Maucher';
    }

    if (strpos($name, 'verkauf') !== false || strpos($name, 'vertrieb') !== false || strpos($name, 'sales') !== false) {
        return 'Marvin Maier · Rachid Kadi';
    }

    if (strpos($name, 'management') !== false || strpos($name, 'managment') !== false) {
        return 'Christian Besier · Andreas Klug';
    }

    return $description !== '' ? $description : (!empty($group['standort_id']) ? 'Standortgruppe' : 'Globale Gruppe');
}

function claim_group_is_mandatory_quality(array $group): bool
{
    $name = strtolower((string)($group['name'] ?? ''));

    return strpos($name, 'qualität') !== false
        || strpos($name, 'qualitaet') !== false
        || strpos($name, 'quality') !== false;
}

function claim_create_info(string $title, string $text, string $example = ''): string
{
    $html = '<span class="claimcreate-info-wrap no-print">';
    $html .= '<button type="button" class="claimcreate-info-icon" aria-label="Erklärung zu ' . e($title) . ' anzeigen" aria-expanded="false"';
    $html .= ' data-cc-info-title="' . e($title) . '" data-cc-info="' . e($text) . '"';
    if ($example !== '') {
        $html .= ' data-cc-info-example="' . e($example) . '"';
    }
    $html .= '>i</button></span>';
    return $html;
}

$eightdCatalog = eightd_catalog(pdo());
$eightdCatalog['sites'] = eightd_allowed_sites(pdo(), $eightdCatalog['sites'], $locations, locations_enabled());
$siteIds = array_map('intval', array_column($eightdCatalog['sites'], 'id'));
$eightdCatalog['areas'] = array_values(array_filter($eightdCatalog['areas'], static fn($r)=>in_array((int)$r['site_id'],$siteIds,true)));
$eightdCatalog['siteCategories'] = array_values(array_filter($eightdCatalog['siteCategories'], static fn($r)=>in_array((int)$r['site_id'],$siteIds,true)));
$selectedSite = '';
$siteUsers = []; $siteGroups = []; $partnerSiteMap = [];
foreach ($eightdCatalog['sites'] as $siteRow) {
    $sid = (int)$siteRow['id'];
    $lid = locations_enabled() ? (int)$siteRow['standort_id'] : null;
    $partnerSiteMap[(string)$sid] = (int)$lid;
    if ($lid !== null && $lid === (int)$selectedLocationId) $selectedSite = (string)$sid;
    $siteUsers[$sid] = get_users_for_select($lid);
    $siteGroups[$sid] = claim_group_dedupe_for_select(active_claim_groups_for_select($lid));
}
if ($selectedSite === '' && count($eightdCatalog['sites']) === 1) $selectedSite = (string)$eightdCatalog['sites'][0]['id'];
$eightdCatalog['siteUsers'] = [];
foreach ($siteUsers as $sid=>$rows) foreach ($rows as $u) $eightdCatalog['siteUsers'][]=['site_id'=>$sid,'id'=>(int)$u['id'],'name'=>$u['name'].' ('.$u['role'].')'];
$groups = array_merge([], ...array_values($siteGroups));

require __DIR__ . '/header.php';
?>

<style>
/* claim_create.php – page-scoped Apple-/mobile-first layer */
.claimcreate-shell {
    --cc-surface: rgba(255,255,255,.88);
    --cc-border: rgba(15,23,42,.10);
    --cc-shadow: 0 18px 52px rgba(15,23,42,.08);
    --cc-radius: 24px;
    position: relative;
}
.claimcreate-hero {
    position: relative;
    overflow: hidden;
    border: 1px solid var(--cc-border) !important;
    border-radius: 30px !important;
    background:
        radial-gradient(circle at var(--cc-x, 82%) var(--cc-y, 18%), rgba(13,110,253,.18), transparent 30%),
        radial-gradient(circle at 12% 90%, rgba(99,102,241,.12), transparent 34%),
        linear-gradient(145deg, rgba(255,255,255,.98), rgba(245,248,255,.90));
    box-shadow: var(--cc-shadow);
    isolation: isolate;
}
.claimcreate-hero::after {
    content: "";
    position: absolute;
    width: 220px;
    height: 220px;
    right: -70px;
    bottom: -110px;
    border-radius: 50%;
    background: rgba(13,110,253,.08);
    filter: blur(2px);
    z-index: -1;
}
.claimcreate-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: .5rem;
    padding: .45rem .7rem;
    border-radius: 999px;
    border: 1px solid rgba(13,110,253,.14);
    background: rgba(13,110,253,.065);
    color: #0b5ed7;
    font-size: .78rem;
    font-weight: 800;
    letter-spacing: .04em;
    text-transform: uppercase;
}
.claimcreate-hero .page-title { letter-spacing: -.035em; }
.claimcreate-hero .page-subtitle { max-width: 780px; line-height: 1.65; }
.claimcreate-hero-actions { display:flex; justify-content:flex-end; }
.claimcreate-hero-actions .btn { min-height: 46px; display:inline-flex; align-items:center; }
.claimcreate-form { border:0 !important; background:transparent !important; box-shadow:none !important; margin-bottom:0 !important; }
.claimcreate-section {
    position: relative;
    margin-bottom: 1rem;
    padding: 1.35rem;
    border: 1px solid var(--cc-border);
    border-radius: var(--cc-radius);
    background: var(--cc-surface);
    box-shadow: 0 10px 32px rgba(15,23,42,.055);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    transition: transform .28s ease, box-shadow .28s ease, border-color .28s ease;
}
@media (hover:hover) {
    .claimcreate-section:hover {
        transform: translateY(-2px);
        box-shadow: 0 18px 42px rgba(15,23,42,.075);
        border-color: rgba(13,110,253,.18);
    }
}
.claimcreate-section-head {
    display:flex;
    align-items:flex-start;
    gap:.85rem;
    margin-bottom: 1.15rem;
}
.claimcreate-section-number {
    width: 36px;
    height: 36px;
    flex:0 0 36px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    border-radius: 12px;
    background: linear-gradient(145deg,#0d6efd,#5a8fff);
    color:#fff;
    font-weight:800;
    box-shadow: 0 8px 18px rgba(13,110,253,.24);
}
.claimcreate-section-copy { min-width:0; flex:1; }
.claimcreate-section-title-row,
.claimcreate-label-with-info,
.claimcreate-qm-title-row {
    display:flex;
    align-items:center;
    flex-wrap:wrap;
    gap:.38rem;
}
.claimcreate-section-title {
    margin:0;
    font-size:1.05rem;
    font-weight:800;
    letter-spacing:-.015em;
}
.claimcreate-section-subtitle { margin-top:.2rem; color:#6b7280; font-size:.9rem; line-height:1.5; }
.claimcreate-form .form-label { margin-bottom:.46rem; font-weight:700; color:#273244; }
.claimcreate-form .form-control,
.claimcreate-form .form-select,
.claim-group-select-button {
    min-height: 48px;
    border-radius: 13px;
    border-color: rgba(15,23,42,.14);
    background-color: rgba(255,255,255,.94);
    box-shadow: 0 1px 0 rgba(255,255,255,.7) inset;
    transition: border-color .2s ease, box-shadow .2s ease, background-color .2s ease;
}
.claimcreate-form textarea.form-control { min-height: 126px; resize: vertical; }
.claimcreate-form .form-control:focus,
.claimcreate-form .form-select:focus,
.claim-group-select-button:focus {
    border-color: rgba(13,110,253,.48);
    box-shadow: 0 0 0 .22rem rgba(13,110,253,.11);
    background:#fff;
}
.claimcreate-form .form-text { margin-top:.42rem; color:#778190; line-height:1.45; }
.claimcreate-readonly { display:flex; align-items:center; }
.claimcreate-qm-box {
    padding: 1.05rem;
    border-radius: 18px;
    border:1px solid rgba(13,202,240,.18);
    background: linear-gradient(145deg,rgba(235,250,255,.72),rgba(255,255,255,.88));
}
.claimcreate-qm-title { font-weight:800; }
.claimcreate-qm-subtitle { margin-top:.35rem; color:#64748b; font-size:.9rem; line-height:1.5; }
.claim-group-select { position:relative; width:100%; }
.claim-group-select-button {
    width:100%;
    padding:.72rem .9rem;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:.75rem;
    text-align:left;
    color:#253046;
}
.claim-group-select-arrow { transition:transform .22s ease; }
.claim-group-select.is-open .claim-group-select-arrow { transform:rotate(180deg); }
.claim-group-select-menu {
    position:absolute;
    z-index:1060;
    left:0;
    right:0;
    top:calc(100% + 8px);
    overflow:hidden;
    border:1px solid rgba(15,23,42,.12);
    border-radius:18px;
    background:rgba(255,255,255,.98);
    box-shadow:0 24px 64px rgba(15,23,42,.18);
    backdrop-filter:blur(18px);
}
.claim-group-select.is-dropup .claim-group-select-menu { top:auto; bottom:calc(100% + 8px); }
.claim-group-select-menu-head { display:flex; align-items:center; justify-content:space-between; gap:1rem; padding:.85rem .9rem .5rem; }
.claim-group-select-menu-title { font-weight:800; }
.claim-group-select-menu-close {
    width:38px; height:38px; border:0; border-radius:999px; background:#f1f5f9; color:#334155;
    display:none; align-items:center; justify-content:center; font-size:1.25rem; line-height:1;
}
.claim-group-select-search-wrap { padding:.45rem .8rem .65rem; }
.claim-group-select-options { max-height:285px; overflow:auto; padding:.2rem .55rem .55rem; overscroll-behavior:contain; }
.claim-group-select-option {
    display:flex; gap:.75rem; align-items:flex-start; padding:.8rem; border-radius:13px; cursor:pointer;
    transition:background .18s ease, transform .18s ease;
}
.claim-group-select-option[hidden] { display:none !important; }
.claim-group-select-option:hover { background:#f6f8fb; }
.claim-group-select-option.is-mandatory { background:rgba(13,110,253,.055); }
.claim-group-select-option .form-check-input { width:1.18rem; height:1.18rem; flex:0 0 auto; margin-top:.12rem; }
.claim-group-option-content { display:flex; min-width:0; flex-direction:column; gap:.12rem; }
.claim-group-option-title { font-weight:750; color:#253046; }
.claim-group-option-owner,.claim-group-option-note { color:#778190; font-size:.83rem; }
.claim-group-option-note { color:#0b5ed7; font-weight:700; }
.claim-group-select-footer { display:flex; justify-content:space-between; gap:.65rem; padding:.75rem .8rem; border-top:1px solid #edf0f4; background:#fbfcfe; }
.claimcreate-actions {
    position:sticky;
    bottom:12px;
    z-index:25;
    margin-top:1rem;
    padding:.8rem;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:.75rem;
    border:1px solid rgba(15,23,42,.10);
    border-radius:18px;
    background:rgba(255,255,255,.90);
    box-shadow:0 18px 50px rgba(15,23,42,.12);
    backdrop-filter:blur(18px);
    -webkit-backdrop-filter:blur(18px);
}
.claimcreate-actions .btn { min-height:48px; padding-inline:1rem; }
.claimcreate-info-wrap { display:inline-flex; align-items:center; flex:0 0 auto; }
.claimcreate-info-icon {
    width:21px; height:21px; flex:0 0 21px; padding:0; border:1px solid rgba(13,110,253,.28); border-radius:50%;
    background:rgba(13,110,253,.07); color:#0b5ed7; display:inline-flex; align-items:center; justify-content:center;
    font-size:.73rem; font-weight:900; font-family:system-ui,sans-serif; line-height:1; cursor:pointer;
    transition:transform .18s ease, background .18s ease, box-shadow .18s ease;
}
.claimcreate-info-icon:hover,.claimcreate-info-icon:focus-visible { transform:translateY(-1px); background:rgba(13,110,253,.13); box-shadow:0 6px 16px rgba(13,110,253,.14); outline:none; }
.claimcreate-info-popover {
    position:fixed; z-index:13040; width:min(410px,calc(100vw - 24px)); max-height:min(70vh,600px); overflow:hidden;
    border:1px solid rgba(255,255,255,.13); border-radius:20px; background:rgba(17,24,39,.97); color:#f8fafc;
    box-shadow:0 30px 80px rgba(0,0,0,.32); backdrop-filter:blur(22px); opacity:0; visibility:hidden; pointer-events:none;
    transform:translateY(6px) scale(.985); transition:opacity .18s ease, transform .18s ease, visibility .18s ease;
}
.claimcreate-info-popover.is-open { opacity:1; visibility:visible; pointer-events:auto; transform:none; }
.claimcreate-info-head { display:grid; grid-template-columns:1fr auto; gap:.8rem; align-items:start; padding:1rem 1rem .6rem; border-bottom:1px solid rgba(255,255,255,.09); }
.claimcreate-info-kicker { color:#93c5fd; font-size:.72rem; font-weight:800; letter-spacing:.08em; text-transform:uppercase; }
.claimcreate-info-title { margin-top:.14rem; font-size:1rem; font-weight:800; }
.claimcreate-info-close { width:38px; height:38px; border:0; border-radius:50%; background:rgba(255,255,255,.09); color:#fff; font-size:1.25rem; display:flex; align-items:center; justify-content:center; }
.claimcreate-info-body { padding:.85rem 1rem 1rem; overflow:auto; max-height:calc(min(70vh,600px) - 70px); overscroll-behavior:contain; }
.claimcreate-info-body p { margin:0 0 .7rem; color:#dbe4ef; line-height:1.55; }
.claimcreate-info-body p:last-child { margin-bottom:0; }
.claimcreate-info-example { margin-top:.8rem; padding:.8rem; border-radius:13px; background:rgba(59,130,246,.13); border:1px solid rgba(96,165,250,.20); }
.claimcreate-info-example strong { color:#bfdbfe; }
.claimcreate-info-example div { margin-top:.25rem; color:#e5edf7; line-height:1.5; }
html.claimcreate-reveal-ready .claimcreate-reveal:not(.is-visible) { opacity:0; transform:translateY(16px); }
.claimcreate-reveal { transition:opacity .55s ease, transform .55s cubic-bezier(.2,.7,.2,1); }
.claimcreate-reveal.is-visible { opacity:1; transform:none; }
body.claim-group-overlay-open, body.claim-info-overlay-open { overflow:hidden; }
.claimcreate-backdrop {
    position:fixed;
    inset:0;
    z-index:13000;
    background:rgba(15,23,42,.48);
    backdrop-filter:blur(3px);
    -webkit-backdrop-filter:blur(3px);
    opacity:0;
    visibility:hidden;
    pointer-events:none;
    transition:opacity .18s ease, visibility .18s ease;
    touch-action:none;
}
.claimcreate-backdrop.is-open {
    opacity:1;
    visibility:visible;
    pointer-events:auto;
}
.claimcreate-backdrop.is-info { z-index:13030; }
@media (max-width: 991.98px) {
    .claimcreate-hero-actions { justify-content:flex-start; }
    .claimcreate-hero-actions .btn { width:100%; justify-content:center; }
    .claimcreate-section { padding:1.1rem; }
}
@media (max-width: 767.98px) {
    .claimcreate-shell { margin-inline:-2px; }
    .claimcreate-hero { border-radius:24px !important; }
    .claimcreate-hero .card-body { padding:1.35rem !important; }
    .claimcreate-hero .page-title { font-size:2rem; line-height:1.08; }
    .claimcreate-hero .page-subtitle { font-size:.95rem; }
    .claimcreate-section { border-radius:20px; padding:1rem; margin-bottom:.85rem; backdrop-filter:none; -webkit-backdrop-filter:none; }
    .claimcreate-section-head { gap:.7rem; margin-bottom:1rem; }
    .claimcreate-section-number { width:34px; height:34px; flex-basis:34px; }
    .claimcreate-form .form-control,
    .claimcreate-form .form-select,
    .claim-group-select-button { min-height:50px; font-size:16px; }
    .claimcreate-form textarea.form-control { font-size:16px; min-height:138px; }
    .claimcreate-qm-box { padding:.9rem; }
    .claimcreate-qm-title-row .badge { width:100%; white-space:normal; text-align:left; line-height:1.35; }
    .claim-group-select-menu {
        position:fixed; top:auto !important; bottom:max(10px,env(safe-area-inset-bottom)); left:10px; right:10px;
        width:auto; max-height:calc(100dvh - 76px); border-radius:22px; z-index:13020;
    }
    .claim-group-select-menu.is-mobile-portal {
        margin:0 !important;
        transform:none !important;
    }
    .claim-group-select-menu-close { display:flex; }
    .claim-group-select-options { max-height:calc(100dvh - 245px); }
    .claim-group-select-footer { position:sticky; bottom:0; padding-bottom:max(.75rem,env(safe-area-inset-bottom)); }
    .claim-group-select-footer .btn { flex:1; min-height:46px; }
    .claimcreate-actions {
        position:static; bottom:auto; margin-top:.9rem; flex-direction:column; padding:.65rem; border-radius:17px;
    }
    .claimcreate-actions .btn { width:100%; justify-content:center; }
    .claimcreate-actions .btn-primary { order:-1; }
    .claimcreate-info-popover {
        left:10px !important; right:10px !important; bottom:max(10px,env(safe-area-inset-bottom)) !important; top:auto !important;
        width:auto; max-height:calc(100dvh - 74px); border-radius:22px;
    }
    .claimcreate-info-body { max-height:calc(100dvh - 150px); }
    .claimcreate-info-close { width:42px; height:42px; }
}
@media (prefers-reduced-motion: reduce) {
    .claimcreate-reveal,.claimcreate-section,.claimcreate-info-popover,.claim-group-select-arrow,.claimcreate-info-icon,.claimcreate-backdrop { transition:none !important; transform:none !important; }
    html.claimcreate-reveal-ready .claimcreate-reveal:not(.is-visible) { opacity:1; transform:none; }
}
</style>

<div class="claimcreate-shell">
    <div class="card page-hero claim-create-hero claimcreate-hero mb-4 claimcreate-reveal">
        <div class="card-body p-4 p-lg-5">
            <div class="row g-4 align-items-center">
                <div class="col-lg-8">
                    <div class="claimcreate-eyebrow mb-3">8D-Reklamation<?= locations_enabled() ? ' · ' . e(selected_location()['name'] ?? 'Alle Standorte') : '' ?></div>
                    <h1 class="page-title display-6 fw-bold mb-2">Neue Reklamation erstellen</h1>
                    <div class="page-subtitle">
                        Erfasse den Fall strukturiert und smartphonefreundlich. Nach dem Speichern werden D1 bis D8 automatisch aus der aktiven Vorlage angelegt.
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="claimcreate-hero-actions">
                        <a href="claims.php" class="btn btn-outline-primary">Zurück zur Übersicht</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <form method="post" action="claim_store.php" enctype="multipart/form-data" class="claim-create-form claimcreate-form" id="claimCreateForm">
        <?= csrf_field() ?>
        <div class="alert alert-light border">Jede Reklamation beschreibt einen <strong>Vorfall</strong>. Kundenbetroffenheit, Meldungsquelle, beteiligte Partei und Verursacher sind getrennte Angaben. Eine bestätigte Kundenauswirkung wird als Kundenreklamation eingeordnet.</div>

        <section class="claim-form-section claimcreate-section claimcreate-reveal">
            <div class="claim-form-section-title"><span class="section-icon">1</span><span>Reklamationsart, Standort und Beteiligte</span></div>
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label" for="siteUnitSelect">Standort / Unternehmen *</label>
                    <select class="form-select" name="site_unit_id" id="siteUnitSelect" required><?= eightd_option_html($eightdCatalog['sites'],'id','name',$selectedSite) ?></select>
                    <?php if (!$eightdCatalog['sites']): ?><div class="alert alert-warning mt-2 mb-0">Kein zugeordnetes Werk verfügbar. <?php if (is_admin()): ?><a href="8d_catalog_admin.php">Standortzuordnung verwalten</a><?php else: ?>Bitte die Administration kontaktieren.<?php endif; ?></div><?php endif; ?>
                    <div class="form-text">Berechtigung, Leistungsbereiche und Fehlerkatalog folgen diesem Standort.</div></div>
                <div class="col-md-6"><label class="form-label">Leistungsbereich / Abteilung *</label>
                    <select class="form-select" name="service_area_id" id="serviceAreaSelect" required><option value="">Bitte zuerst Werk wählen</option></select></div>
                <div class="col-md-4"><label class="form-label">Reklamationsart *</label>
                    <select class="form-select" name="claim_type" id="claimTypeSelect" required>
                        <option value="internal" selected>Interne Reklamation</option>
                        <option value="customer">Kundenreklamation</option>
                        <option value="supplier">Lieferantenreklamation</option>
                    </select></div>
                <div class="col-md-4"><label class="form-label">Kundenbetroffenheit *</label>
                    <select class="form-select" name="customer_impact" id="customerImpactSelect" required>
                        <option value="unknown" selected>Noch ungeklärt</option><option value="yes">Ja</option><option value="no">Nein</option>
                    </select><div class="form-text" id="customerImpactHint">Interne Entdeckung kann trotzdem eine Kundenauswirkung haben.</div></div>
                <div class="col-md-4"><label class="form-label">Kunde / Lieferant / interner Bereich *</label>
                    <?php qm8d_partner_widget(pdo(), $partnerSiteMap, (string)$selectedSite, 'internal', '', 'siteUnitSelect'); ?></div>
                <div class="col-md-4"><label class="form-label">Weitere beteiligte Partei</label>
                    <input class="form-control" name="involved_party" maxlength="180" placeholder="z. B. VW als Kunde und Materiallieferant"></div>
                <div class="col-md-4"><label class="form-label">Reklamationsdatum *</label>
                    <input class="form-control" type="date" name="claim_date" required value="<?= e(date('Y-m-d')) ?>"></div>
                <div class="col-md-4"><label class="form-label">Priorität *</label>
                    <select class="form-select" name="priority" id="claimPrioritySelect" required>
                        <option value="low">Niedrig · 10 Tage</option><option value="medium" selected>Mittel · 7 Tage</option>
                        <option value="high">Hoch · 5 Tage</option><option value="critical">Kritisch · 2 Tage</option>
                    </select></div>
            </div>
        </section>

        <section class="claim-form-section claimcreate-section claimcreate-reveal">
            <div class="claim-form-section-title"><span class="section-icon">2</span><span>Vorfall / optionaler Artikelbezug</span></div>
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label">Bezug *</label>
                    <select class="form-select" name="case_reference_type" id="caseReferenceType" required>
                        <option value="incident" selected>Vorfall ohne Artikelbezug</option>
                        <option value="article">Vorfall mit Artikelbezug</option>
                    </select></div>
                <div class="col-md-4"><label class="form-label">Ort des Vorfalls</label><input class="form-control" name="event_location" maxlength="180" placeholder="Halle / Tor / Anlage / Bereich"></div>
                <div class="col-md-4"><label class="form-label">Zeitpunkt des Vorfalls</label><input class="form-control" name="event_at" type="datetime-local"></div>
            </div>
            <div class="row g-3 mt-1 d-none" id="articleSection">
                <div class="col-md-3"><label class="form-label">Artikelnummer *</label><input name="article_number" class="form-control" maxlength="120"></div>
                <div class="col-md-3"><label class="form-label">Artikelbezeichnung</label><input name="article_name" class="form-control" maxlength="255"></div>
                <div class="col-md-2"><label class="form-label">Menge betroffen</label><input type="number" step="0.01" min="0" name="quantity_affected" class="form-control"></div>
                <div class="col-md-2"><label class="form-label">Lieferdatum</label><input type="date" name="delivery_date" class="form-control"></div>
                <div class="col-md-2"><label class="form-label">Charge / Referenz</label><input name="article_reference" class="form-control" maxlength="120"></div>
                <div class="col-md-4"><label class="form-label">Lieferschein</label><input name="delivery_note" class="form-control" maxlength="120"></div>
            </div>
        </section>

        <section class="claim-form-section claimcreate-section claimcreate-reveal">
            <div class="claim-form-section-title"><span class="section-icon">3</span><span>Meldungsquelle und Vorfall-ID</span></div>
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label">Wie wurde der Vorfall gemeldet? *</label>
                    <select name="notification_channel" class="form-select" required>
                        <?= qm_select_options(eightd_notification_channels(),'internal_detection') ?>
                    </select></div>
                <div class="col-md-4"><label class="form-label">Gemeldet von</label><input name="notified_by" class="form-control" maxlength="180" placeholder="Name / Firma / Abteilung"></div>
                <div class="col-md-4"><label class="form-label">Vorfall-ID</label>
                    <input class="form-control" value="Automatisch bei Erstellung (8D-Fallnummer)" disabled>
                    <div class="form-text">Die Nummer wird beim Speichern eindeutig erzeugt.</div></div>
                <div class="col-md-4"><label class="form-label">Externe Vorfall-ID (optional)</label><input name="external_incident_id" class="form-control" maxlength="120" placeholder="z. B. Kundenticket / Reklamationsnummer"></div>
                <div class="col-md-4"><label class="form-label">Quelle / Workbench-Modul</label>
                    <select name="source_module" class="form-select"><option value="">Keine</option><option value="warenausgang">Warenausgang</option>
                        <option value="wareneingang">Wareneingang</option><option value="kommi">Kommissionierung</option><option value="cmr">CMR</option>
                        <option value="urlaub">Urlaub</option><option value="mitarbeiter">Mitarbeiter</option><option value="schadensmeldung">Schadensmeldung</option><option value="sonstiges">Sonstiges</option></select></div>
                <div class="col-md-4"><label class="form-label">Quellnummer / E-Mail-Betreff</label><input name="source_number" class="form-control" maxlength="120" placeholder="z. B. WB-Nr. oder Mail-Betreff"></div>
                <div class="col-12"><label class="form-label">Quell-Link (optional)</label><input name="source_url" class="form-control" type="url" placeholder="https://..."></div>
                <div class="col-12">
                    <?php if (eightd_mail_ready(pdo())): ?>
                        <?php require __DIR__ . '/includes/8d_email_fields.php'; ?>
                    <?php else: ?>
                        <div class="alert alert-light border mb-0">E-Mail-Ablage noch nicht verfügbar. <?= is_admin() ? 'Bitte sql/05_8d_original_email.sql ausführen.' : 'Bitte Administration informieren.' ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section class="claim-form-section claimcreate-section claimcreate-reveal">
            <div class="claim-form-section-title"><span class="section-icon">4</span><span>Beschreibung &amp; Verantwortung</span></div>
            <div class="claim-form-section-subtitle mb-3">Beschreibung, Auswirkung, Meldung, Bearbeitung und mutmaßlicher Verursacher werden getrennt dokumentiert.</div>
            <div class="row g-3">
                <div class="col-12"><label class="form-label">Kurztitel *</label><input name="short_description" class="form-control" maxlength="255" required placeholder="z. B. Big Bag bei Feststoffabfüllung beschädigt"></div>
                <div class="col-12"><label class="form-label">A. Vorfallbeschreibung *</label>
                    <textarea name="problem_description" class="form-control" required rows="4" maxlength="20000" placeholder="Was ist passiert, wann, wo und bei welchem Arbeitsschritt? Was wurde festgestellt?"></textarea></div>
                <div class="col-12"><label class="form-label">B. Auswirkungen / betroffener Kunde oder Prozess</label>
                    <textarea name="impact_description" class="form-control" rows="3" maxlength="20000" placeholder="Welche Folgen sind bekannt? Kunde, Menge, Betrieb, Kosten, Verzögerung ..."></textarea></div>
                <div class="col-md-4"><label class="form-label">C. Melder / feststellende Person</label><input name="reporter_name" class="form-control" maxlength="180"></div>
                <div class="col-md-4"><label class="form-label">C. Bearbeitungsverantwortlich</label><select name="responsible_user_id" class="form-select">
                    <option value="">Bitte wählen</option>
                </select></div>
                <div class="col-md-4"><label class="form-label">C. Möglicher Verursacher (Bereich / Organisation)</label><select name="suspected_causer" class="form-select"><?= qm_select_options(eightd_causer_options(),'unknown') ?></select><div class="form-text">Keine Mitarbeiter- oder Personennamen.</div></div>
                <?= eightd_decision_fields_html('create') ?>
                <div class="col-md-8"><label class="form-label">D. Sofortmaßnahme / erste Eingrenzung</label><textarea name="immediate_action" class="form-control" rows="2" maxlength="20000" placeholder="z. B. Gebinde gesperrt, Lieferung gestoppt; nicht mit der späteren D4-Ursache verwechseln"></textarea></div>
                <div class="col-12"><label class="form-label fw-semibold">E. Nachweise / Dokumente</label>
                    <?php if (qm8d_doc_schema_ready()): ?>
                    <?php require __DIR__.'/includes/8d_document_fields.php'; ?>
                    <div class="form-text">Die Dateien werden zunächst ohne D-Zuordnung in der Reklamation gesammelt und können später D1–D8 zugeordnet werden.</div>
                    <?php else: ?><div class="alert alert-warning small mb-0">Die vorhandene Fotodoku-Erweiterung ist noch nicht installiert. Bitte Administration informieren.</div><?php endif; ?></div>
            </div>
        </section>

        <section class="claim-form-section claimcreate-section claimcreate-reveal">
            <div class="claim-form-section-title"><span class="section-icon">5</span><span>Fehlerklassifizierung</span></div>
            <div class="row g-3">
                <div class="col-md-3"><label class="form-label">Fehlerkategorie</label><select name="error_category" id="errorCategorySelect" class="form-select"><option value="">Bitte Werk auswählen</option></select></div>
                <div class="col-md-3"><label class="form-label">Fehlerbild</label><select name="error_pattern" id="errorPatternSelect" class="form-select"><option value="">Bitte Kategorie auswählen</option></select></div>
                <div class="col-md-3"><label class="form-label">Prozessbereich</label><select name="process_area" class="form-select"><?= eightd_option_html($eightdCatalog['processes'],'code','name') ?></select></div>
                <div class="col-md-3"><label class="form-label">Vorläufige Ursachenkategorie</label><select name="root_cause_category" class="form-select"><?= eightd_option_html($eightdCatalog['causes'],'code','name','unklar',false) ?></select>
                    <div class="form-text">Die bestätigte Ursache wird erst im 8D-Schritt D4 ermittelt.</div></div>
            </div>
        </section>

        <section class="claim-form-section claimcreate-section claimcreate-reveal">
            <div class="claim-form-section-title"><span class="section-icon">6</span><span>Sicherheit &amp; Umwelt</span></div>
            <div class="row g-3">
                <?php foreach (eightd_risk_labels() as $key=>$label): ?>
                <div class="col-md-4"><label class="form-label" for="risk_<?= e($key) ?>"><?= e($label) ?></label><select class="form-select" id="risk_<?= e($key) ?>" name="<?= e($key) ?>"><?= eightd_risk_options() ?></select></div>
                <?php endforeach; ?>
            </div><div class="form-text">Jedes Kriterium wird unabhängig bewertet: Ja, Nein oder noch ungeklärt.</div>
        </section>

        <section class="claim-form-section claimcreate-section claimcreate-reveal">
            <div class="claim-form-section-title"><span class="section-icon">7</span><span>Beteiligte Gruppen</span></div>
            <div class="row g-3">
                <div class="col-12">
                    <div class="claimcreate-label-with-info"><label class="form-label mb-0">Gruppen</label><?= claim_create_info('Gruppen', 'Gruppen steuern, welche Bereiche zusätzlich am Fall beteiligt werden. Qualität ist als Pflichtgruppe fest ausgewählt.||Je nach Gruppenkonfiguration können beim Anlegen automatisch Maßnahmen und E-Mail-Benachrichtigungen erzeugt werden.', 'Beispiel: Qualität + Logistik → zuständige Mitglieder erhalten die konfigurierte Gruppenautomatik.') ?></div>
                    <?php if ($groups): ?>
                        <div class="claim-group-select mt-2" id="claimGroupSelect">
                            <button type="button" class="claim-group-select-button" id="claimGroupSelectButton" aria-expanded="false"><span id="claimGroupSelectText">Gruppen auswählen</span><span class="claim-group-select-arrow">▾</span></button>
                            <div class="claim-group-select-menu" id="claimGroupSelectMenu" hidden>
                                <div class="claim-group-select-menu-head"><div class="claim-group-select-menu-title">Gruppen auswählen</div><button type="button" class="claim-group-select-menu-close" id="claimGroupMenuClose" aria-label="Gruppenauswahl schließen">×</button></div>
                                <div class="claim-group-select-search-wrap"><input type="search" class="form-control claim-group-select-search" id="claimGroupSearch" placeholder="Gruppe suchen..." autocomplete="off"></div>
                                <div class="claim-group-select-options">
                                    <?php foreach ($siteGroups as $groupSiteId=>$siteGroupRows): foreach ($siteGroupRows as $group): ?>
                                        <?php $groupName=(string)($group['name']??''); $ownerLabel=claim_group_owner_label($group); $groupLabel=$groupName.' · '.$ownerLabel; $mandatoryQuality=claim_group_is_mandatory_quality($group); ?>
                                        <?php if ($mandatoryQuality): ?><input type="hidden" name="group_ids[]" data-group-site="<?= (int)$groupSiteId ?>" value="<?= (int)$group['id'] ?>" disabled><?php endif; ?>
                                        <label class="claim-group-select-option <?= $mandatoryQuality ? 'is-mandatory' : '' ?>" data-group-option data-group-site="<?= (int)$groupSiteId ?>" hidden data-group-search="<?= e(strtolower($groupLabel)) ?>">
                                            <input class="form-check-input" type="checkbox" name="<?= $mandatoryQuality ? 'group_ids_quality_locked[]' : 'group_ids[]' ?>" value="<?= (int)$group['id'] ?>" data-group-checkbox data-group-label="<?= e($groupLabel) ?>" <?= $mandatoryQuality ? 'checked data-group-locked' : '' ?> disabled>
                                            <span class="claim-group-option-content"><span class="claim-group-option-title"><?= e($groupName) ?></span><span class="claim-group-option-owner"><?= e($ownerLabel) ?></span><?php if ($mandatoryQuality): ?><span class="claim-group-option-note">Pflichtgruppe · immer angewählt</span><?php endif; ?></span>
                                        </label>
                                    <?php endforeach; endforeach; ?>
                                </div>
                                <div class="claim-group-select-footer"><button type="button" class="btn btn-sm btn-outline-secondary" id="claimGroupClear">Auswahl löschen</button><button type="button" class="btn btn-sm btn-primary" id="claimGroupDone">Fertig</button></div>
                            </div>
                        </div>
                        <div class="form-text">Doppelte Gruppen werden automatisch zusammengeführt. Qualität ist immer fest angewählt.</div>
                    <?php else: ?>
                        <div class="form-control bg-light text-muted claimcreate-readonly mt-2">Noch keine Gruppen vorhanden.</div><div class="form-text"><a href="groups.php">Gruppen jetzt anlegen</a></div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    <div class="claimcreate-actions claimcreate-reveal">
        <a href="claims.php" class="btn btn-outline-secondary">Abbrechen</a>
        <button type="submit" class="btn btn-primary" <?= !$eightdCatalog['sites'] ? 'disabled' : '' ?>>Reklamation erstellen</button>
    </div>
</form>
</div>

<div class="claimcreate-info-popover" id="claimCreateInfoPopover" role="dialog" aria-modal="false" aria-hidden="true">
    <div class="claimcreate-info-head"><div><div class="claimcreate-info-kicker">Info</div><div class="claimcreate-info-title" id="claimCreateInfoTitle"></div></div><button type="button" class="claimcreate-info-close" id="claimCreateInfoClose" aria-label="Info schließen">×</button></div>
    <div class="claimcreate-info-body" id="claimCreateInfoBody"></div>
</div>




<script>
document.addEventListener('DOMContentLoaded', function () {
    const sourceSelect = document.getElementById('sourceModuleSelect') || document.querySelector('[name="source_module"]');
    const sourceNumberWrap = document.getElementById('sourceNumberWrap');
    const sourceNumberLabel = document.getElementById('sourceNumberLabel');
    const sourceNumberInput = document.getElementById('sourceNumberInput') || document.querySelector('[name="source_number"]');
    const sourceNumberHint = document.getElementById('sourceNumberHint');

    function isOtherSource(value) {
        value = (value || '').toString().toLowerCase().trim();
        return value === 'other' || value === 'sonstiges' || value === 'sonstige' || value === 'manual' || value === 'manuell';
    }

    function updateSourceFields() {
        if (!sourceSelect || !sourceNumberInput) {
            return;
        }

        const other = isOtherSource(sourceSelect.value);

        if (sourceNumberWrap) {
            sourceNumberWrap.classList.toggle('is-other-source', other);
        }

        if (sourceNumberLabel) {
            sourceNumberLabel.textContent = other ? 'Quellenangabe *' : 'Quellnummer / Bezug';
        }

        sourceNumberInput.placeholder = other
            ? 'z. B. E-Mail vom Kunden, Telefonat, Audit, interner Vorfall, manuelle Meldung'
            : 'z. B. Workbench-Nr., Schadensmeldung, Lieferschein, Mail-Betreff';

        sourceNumberInput.required = other;

        if (sourceNumberHint) {
            sourceNumberHint.textContent = other
                ? 'Bitte die Quelle so eintragen, dass später nachvollziehbar ist, woher die Reklamation/Vorfallmeldung kam.'
                : 'Bei Workbench-Quelle z. B. Schadensmeldungsnummer oder Vorgangsnummer eintragen.';
        }
    }

    if (sourceSelect) {
        sourceSelect.addEventListener('change', updateSourceFields);
        updateSourceFields();
    }
});
</script>


<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('claimCreateForm');

    if (!form) {
        return;
    }

    form.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter') {
            return;
        }

        const target = event.target;
        const tagName = target && target.tagName ? target.tagName.toLowerCase() : '';
        const type = target && target.type ? target.type.toLowerCase() : '';

        const allowedEnterTypes = ['textarea', 'submit', 'button'];
        const isAllowed = allowedEnterTypes.indexOf(tagName) !== -1 || allowedEnterTypes.indexOf(type) !== -1;

        if (!isAllowed) {
            event.preventDefault();
        }
    });
});
</script>


<script>
document.addEventListener('DOMContentLoaded', function () {
    const groupSelect = document.getElementById('claimGroupSelect');
    const button = document.getElementById('claimGroupSelectButton');
    const buttonText = document.getElementById('claimGroupSelectText');
    const menu = document.getElementById('claimGroupSelectMenu');
    const search = document.getElementById('claimGroupSearch');
    const clearButton = document.getElementById('claimGroupClear');
    const doneButton = document.getElementById('claimGroupDone');
    const closeButton = document.getElementById('claimGroupMenuClose');
    const checkboxes = document.querySelectorAll('[data-group-checkbox]');
    const options = document.querySelectorAll('[data-group-option]');
    const form = document.getElementById('claimCreateForm');

    if (!groupSelect || !button || !menu) {
        return;
    }

    const originalParent = menu.parentNode;
    const originalNextSibling = menu.nextSibling;
    const mobileQuery = window.matchMedia('(max-width: 767.98px)');
    const backdrop = document.createElement('div');
    backdrop.className = 'claimcreate-backdrop claimcreate-group-backdrop';
    backdrop.setAttribute('aria-hidden', 'true');
    document.body.appendChild(backdrop);

    // Sobald das Auswahlfenster mobil in <body> verschoben wird, bleiben alle
    // Formularfelder über das form-Attribut sicher dem Reklamationsformular zugeordnet.
    if (form && form.id) {
        menu.querySelectorAll('input, select, textarea, button').forEach(function (field) {
            if ((field.tagName || '').toLowerCase() !== 'button') {
                field.setAttribute('form', form.id);
            }
        });
    }

    function isMobile() {
        return mobileQuery.matches;
    }

    function portalToBody(enable) {
        if (enable) {
            if (menu.parentNode !== document.body) {
                document.body.appendChild(menu);
            }
            menu.classList.add('is-mobile-portal');
            return;
        }

        menu.classList.remove('is-mobile-portal');
        if (menu.parentNode !== originalParent) {
            if (originalNextSibling && originalNextSibling.parentNode === originalParent) {
                originalParent.insertBefore(menu, originalNextSibling);
            } else {
                originalParent.appendChild(menu);
            }
        }
    }

    function setBackdrop(open) {
        backdrop.classList.toggle('is-open', open);
        backdrop.setAttribute('aria-hidden', open ? 'false' : 'true');
        document.body.classList.toggle('claim-group-overlay-open', open);
    }

    function updateDropdownDirection() {
        if (!button || !menu || menu.hidden || isMobile()) {
            return;
        }

        groupSelect.classList.remove('is-dropup');

        const buttonRect = button.getBoundingClientRect();
        const viewportHeight = window.innerHeight || document.documentElement.clientHeight;
        const menuHeight = Math.min(menu.scrollHeight || 320, 360);
        const spaceBelow = viewportHeight - buttonRect.bottom;
        const spaceAbove = buttonRect.top;

        if (spaceBelow < menuHeight + 24 && spaceAbove > spaceBelow) {
            groupSelect.classList.add('is-dropup');
        }
    }

    function setOpen(open) {
        const mobile = isMobile();

        if (open && mobile) {
            portalToBody(true);
        } else if (!mobile) {
            portalToBody(false);
        }

        menu.hidden = !open;
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        groupSelect.classList.toggle('is-open', open);
        setBackdrop(open && mobile);

        if (open) {
            updateDropdownDirection();

            setTimeout(function () {
                updateDropdownDirection();
                if (search) {
                    try { search.focus({preventScroll:true}); } catch (e) { search.focus(); }
                }
            }, 80);
        } else {
            groupSelect.classList.remove('is-dropup');
            portalToBody(false);
        }
    }

    function updateText() {
        const selected = Array.from(checkboxes).filter(function (checkbox) {
            return checkbox.checked && checkbox.closest('[data-group-option]').dataset.groupSite === document.getElementById('siteUnitSelect').value;
        });

        const selectableSelected = selected.filter(function (checkbox) {
            return !checkbox.disabled;
        });

        if (!buttonText) {
            return;
        }

        if (selected.length === 0) {
            buttonText.textContent = 'Gruppen auswählen';
            return;
        }

        if (selectableSelected.length === 0) {
            buttonText.textContent = 'Qualität fest ausgewählt';
            return;
        }

        if (selectableSelected.length === 1) {
            buttonText.textContent = selectableSelected[0].getAttribute('data-group-label') || '1 Gruppe ausgewählt';
            return;
        }

        buttonText.textContent = selectableSelected.length + ' Gruppen ausgewählt + Qualität';
    }

    function applySearch() {
        const value = (search && search.value ? search.value : '').toString().toLowerCase().trim();

        options.forEach(function (option) {
            const haystack = (option.getAttribute('data-group-search') || '').toLowerCase();
            option.hidden = option.dataset.groupSite !== document.getElementById('siteUnitSelect').value || (value !== '' && haystack.indexOf(value) === -1);
        });
    }

    function syncGroups() {
        const selected = document.getElementById('siteUnitSelect').value;
        if (search) search.value = '';
        options.forEach(option => {
            const checkbox = option.querySelector('[data-group-checkbox]');
            const active = option.dataset.groupSite === selected;
            checkbox.disabled = !active || checkbox.hasAttribute('data-group-locked');
            if (!active && !checkbox.hasAttribute('data-group-locked')) checkbox.checked = false;
        });
        menu.querySelectorAll('input[type=hidden][data-group-site]').forEach(field=>{field.disabled=field.dataset.groupSite!==selected;});
        applySearch(); updateText();
    }
    document.getElementById('siteUnitSelect').addEventListener('change',syncGroups);
    syncGroups();
    button.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        setOpen(menu.hidden);
    });

    checkboxes.forEach(function (checkbox) {
        checkbox.addEventListener('change', updateText);
    });

    if (search) {
        search.addEventListener('input', applySearch);
    }

    if (clearButton) {
        clearButton.addEventListener('click', function () {
            checkboxes.forEach(function (checkbox) {
                if (!checkbox.disabled) {
                    checkbox.checked = false;
                }
            });
            updateText();
        });
    }

    if (doneButton) {
        doneButton.addEventListener('click', function () {
            setOpen(false);
        });
    }

    if (closeButton) {
        closeButton.addEventListener('click', function () {
            setOpen(false);
        });
    }

    backdrop.addEventListener('click', function () {
        setOpen(false);
    });

    menu.addEventListener('click', function (event) {
        event.stopPropagation();
    });

    document.addEventListener('click', function (event) {
        if (!menu.hidden && !groupSelect.contains(event.target) && !menu.contains(event.target)) {
            setOpen(false);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            setOpen(false);
        }
    });

    window.addEventListener('resize', function () {
        if (menu.hidden) {
            portalToBody(false);
            setBackdrop(false);
            return;
        }

        if (isMobile()) {
            portalToBody(true);
            setBackdrop(true);
        } else {
            portalToBody(false);
            setBackdrop(false);
            updateDropdownDirection();
        }
    });

    window.addEventListener('scroll', updateDropdownDirection, true);
    updateText();
});
</script>


<script>
document.addEventListener('DOMContentLoaded', function () {
    const prioritySelect = document.getElementById('claimPrioritySelect');
    const priorityHint = document.getElementById('priorityProcessingHint');

    if (!prioritySelect || !priorityHint) {
        return;
    }

    function updatePriorityHint() {
        const selectedOption = prioritySelect.options[prioritySelect.selectedIndex];
        const processing = selectedOption ? selectedOption.getAttribute('data-processing') : '';

        priorityHint.textContent = processing
            ? 'Bearbeitungszeitraum: ' + processing
            : '';
    }

    prioritySelect.addEventListener('change', updatePriorityHint);
    updatePriorityHint();
});
</script>


<script>
(function () {
    const popover = document.getElementById('claimCreateInfoPopover');
    const titleEl = document.getElementById('claimCreateInfoTitle');
    const bodyEl = document.getElementById('claimCreateInfoBody');
    const closeBtn = document.getElementById('claimCreateInfoClose');
    const buttons = Array.from(document.querySelectorAll('.claimcreate-info-icon'));
    let activeButton = null;
    let pinned = false;
    let hideTimer = null;

    if (!popover || !titleEl || !bodyEl || !buttons.length) return;

    // Das Info-Fenster liegt direkt unter <body>, damit kein Karten-/Parallax-Layer
    // auf Smartphones davor liegen oder Klicks abfangen kann.
    document.body.appendChild(popover);
    const infoBackdrop = document.createElement('div');
    infoBackdrop.className = 'claimcreate-backdrop is-info claimcreate-info-backdrop';
    infoBackdrop.setAttribute('aria-hidden', 'true');
    document.body.appendChild(infoBackdrop);

    const isMobile = () => window.matchMedia('(max-width: 767.98px)').matches;

    function buildContent(button) {
        titleEl.textContent = button.getAttribute('data-cc-info-title') || 'Information';
        bodyEl.replaceChildren();
        const text = button.getAttribute('data-cc-info') || '';
        text.split('||').map(v => v.trim()).filter(Boolean).forEach(function (part) {
            const p = document.createElement('p');
            p.textContent = part;
            bodyEl.appendChild(p);
        });
        const example = (button.getAttribute('data-cc-info-example') || '').trim();
        if (example) {
            const box = document.createElement('div');
            box.className = 'claimcreate-info-example';
            const strong = document.createElement('strong');
            strong.textContent = 'Beispiel';
            const div = document.createElement('div');
            div.textContent = example;
            box.append(strong, div);
            bodyEl.appendChild(box);
        }
    }

    function position(button) {
        if (isMobile()) {
            popover.style.left = '10px'; popover.style.right = '10px'; popover.style.top = 'auto';
            return;
        }
        popover.style.right = 'auto'; popover.style.bottom = 'auto';
        const r = button.getBoundingClientRect();
        const width = Math.min(410, window.innerWidth - 24);
        const left = Math.max(12, Math.min(window.innerWidth - width - 12, r.left + r.width / 2 - width / 2));
        const topCandidate = r.bottom + 10;
        const estHeight = Math.min(520, popover.scrollHeight || 280);
        const top = (topCandidate + estHeight > window.innerHeight - 12) ? Math.max(12, r.top - estHeight - 10) : topCandidate;
        popover.style.width = width + 'px'; popover.style.left = left + 'px'; popover.style.top = top + 'px';
    }

    function show(button, makePinned) {
        clearTimeout(hideTimer); activeButton = button; pinned = !!makePinned;
        buttons.forEach(b => b.setAttribute('aria-expanded', b === button ? 'true' : 'false'));
        buildContent(button); popover.classList.add('is-open'); popover.setAttribute('aria-hidden','false');
        position(button);
        const mobile = isMobile();
        document.body.classList.toggle('claim-info-overlay-open', mobile);
        infoBackdrop.classList.toggle('is-open', mobile);
        infoBackdrop.setAttribute('aria-hidden', mobile ? 'false' : 'true');
        popover.setAttribute('aria-modal', mobile ? 'true' : 'false');
        if (mobile) closeBtn.focus({preventScroll:true});
    }

    function hide(restoreFocus) {
        if (!popover.classList.contains('is-open')) return;
        const previous = activeButton;
        popover.classList.remove('is-open'); popover.setAttribute('aria-hidden','true');
        buttons.forEach(b => b.setAttribute('aria-expanded','false'));
        document.body.classList.remove('claim-info-overlay-open');
        infoBackdrop.classList.remove('is-open');
        infoBackdrop.setAttribute('aria-hidden', 'true');
        popover.setAttribute('aria-modal', 'false');
        activeButton = null; pinned = false;
        if (restoreFocus && previous && !isMobile()) previous.focus({preventScroll:true});
    }

    buttons.forEach(function (button) {
        button.addEventListener('mouseenter', function () { if (!isMobile() && !pinned) show(button, false); });
        button.addEventListener('mouseleave', function () { if (!isMobile() && !pinned) hideTimer = setTimeout(() => hide(false), 120); });
        button.addEventListener('focus', function () { if (!isMobile() && !pinned) show(button, false); });
        button.addEventListener('blur', function () { if (!isMobile() && !pinned) hideTimer = setTimeout(() => hide(false), 120); });
        button.addEventListener('click', function (event) {
            event.preventDefault(); event.stopPropagation();
            if (activeButton === button && popover.classList.contains('is-open') && pinned) hide(false);
            else show(button, true);
        });
    });
    popover.addEventListener('mouseenter', () => clearTimeout(hideTimer));
    popover.addEventListener('mouseleave', function () { if (!pinned && !isMobile()) hideTimer = setTimeout(() => hide(false), 120); });
    closeBtn.addEventListener('click', () => hide(false));
    infoBackdrop.addEventListener('click', function () { hide(false); });
    document.addEventListener('click', function (event) { if (pinned && !popover.contains(event.target) && !event.target.closest('.claimcreate-info-icon')) hide(false); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') hide(false); });
    window.addEventListener('resize', function () { if (activeButton) position(activeButton); });
    window.addEventListener('scroll', function () { if (activeButton && !isMobile()) position(activeButton); }, true);
})();
</script>

<script>
(function () {
    const revealItems = Array.from(document.querySelectorAll('.claimcreate-reveal'));
    const hero = document.querySelector('.claimcreate-hero');
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (!reduced && revealItems.length && 'IntersectionObserver' in window) {
        const observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: .08, rootMargin: '0px 0px -28px 0px' });
        revealItems.forEach((el, index) => { el.style.transitionDelay = Math.min(index * 45, 180) + 'ms'; observer.observe(el); });
        document.documentElement.classList.add('claimcreate-reveal-ready');
    } else {
        revealItems.forEach(el => el.classList.add('is-visible'));
    }

    if (hero && !reduced && window.matchMedia('(pointer:fine)').matches) {
        hero.addEventListener('pointermove', function (event) {
            const r = hero.getBoundingClientRect();
            hero.style.setProperty('--cc-x', (((event.clientX - r.left) / r.width) * 100).toFixed(1) + '%');
            hero.style.setProperty('--cc-y', (((event.clientY - r.top) / r.height) * 100).toFixed(1) + '%');
        });
    }
})();
</script>

<script id="eightdCatalogData" type="application/json"><?= json_encode($eightdCatalog, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
<script src="assets/8d-claim-form.js?v=20261202"></script>
<script src="assets/8d-partner-catalog.js?v=20261203-162"></script>
<script src="assets/8d-documents.js?v=20261202-v15"></script>
<script defer src="assets/8d-email-paste.js?v=20261202-13"></script>
<script defer src="assets/8d-decisions.js?v=20261202-14"></script>
<style>
.claimcreate-section > .claim-form-section-title {display:flex;align-items:center;gap:.75rem;font-weight:800;font-size:1.08rem;margin-bottom:1rem;color:#23304b}
.claimcreate-section > .claim-form-section-title > .section-icon {display:inline-flex;align-items:center;justify-content:center;flex:0 0 34px;width:34px;height:34px;border-radius:12px;background:linear-gradient(145deg,#0d6efd,#5a8fff);color:#fff}
.claimcreate-section .form-label {font-weight:700}
.claimcreate-section .form-check {min-height:30px}
</style>
<?php require __DIR__ . '/footer.php'; ?>
