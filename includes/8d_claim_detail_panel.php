<?php
/** Einbinden in claim_view.php NACH require_claim_access($id). Erwartet $db, $id, $claim. */
require_once __DIR__ . '/8d_extension.php';
$ext = eightd_claim_detail($db, (int)$id);
$eightdCatalog = eightd_catalog($db);
$eightdCatalog['sites'] = $ext ? array_values(array_filter($eightdCatalog['sites'],static fn($r)=>(int)$r['id']===(int)$ext['site_unit_id'])) : [];
$eightdCanEditClassification = function_exists('analytics_can_view') && analytics_can_view(current_user());

$extLabel = static function(array $items, ?string $key, string $field='code'): string {
    foreach($items as $item) {if ((string)$item[$field]===(string)$key) return (string)$item['name'];}
    return (string)($key??'');
};
$fmt = static fn($v) => htmlspecialchars((string)($v===null || $v===''?'-':$v),ENT_QUOTES,'UTF-8');
$yesNo=['yes'=>'Ja','no'=>'Nein','unknown'=>'Noch ungeklärt'];
$statusLabels=['open'=>'Noch ungeklärt','suspected'=>'Vermutet','confirmed'=>'Bestätigt'];
$channelLabels=eightd_notification_channels();
?>
<div class="card mb-4">
    <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
        <span>Erweiterte Vorfalldaten · Werk / Bereich / Beschreibung &amp; Verantwortung</span>
        <?php if($ext && ($claimViewCanEdit ?? can_edit())): ?><a href="#8dDetailEdit" class="btn btn-sm btn-outline-primary no-print">Fachliche Daten bearbeiten</a><?php endif; ?>
    </div>
    <div class="card-body">
    <?php if(!$ext): ?>
        <div class="alert alert-light mb-0">Historische Reklamation ohne neue Vorfalldaten. Der bestehende 8D-Fall bleibt unverändert.</div>
    <?php else: ?>
        <?php if (is_admin() && locations_enabled()): ?>
            <?php $currentMap=[]; foreach(eightd_site_location_map($db) as $mapping) $currentMap[(int)$mapping['site_id']]=(int)$mapping['standort_id']; ?>
            <?php if (($currentMap[(int)$ext['site_unit_id']]??0)!==(int)($claim['standort_id']??0)): ?><div class="alert alert-warning small">Historischer Fall: Die ursprüngliche Zugriffszuordnung weicht von der aktuellen Werkzuordnung ab oder diese fehlt. Die Zugriffsrechte des Falls wurden nicht verändert.</div><?php endif; ?>
        <?php endif; ?>
        <div class="row g-3">
            <div class="col-md-4"><div class="text-muted small">Standort / Unternehmen</div><strong><?= $fmt($ext['site_name']) ?></strong></div>
            <div class="col-md-4"><div class="text-muted small">Leistungsbereich</div><strong><?= $fmt($ext['area_name']) ?></strong></div>
            <div class="col-md-4"><div class="text-muted small">Vorfall-ID</div><strong><?= $fmt($claim['claim_number']) ?></strong></div>
            <div class="col-md-4"><div class="text-muted small">Bezug</div><strong><?= $ext['case_reference_type']==='article'?'Vorfall mit Artikel':'Vorfall ohne Artikel' ?></strong></div>
            <div class="col-md-4"><div class="text-muted small">Kundenbetroffenheit</div><strong><?= $fmt($yesNo[$ext['customer_impact']]??'-') ?></strong></div>
            <div class="col-md-4"><div class="text-muted small">Meldung</div><strong><?= $fmt($channelLabels[$ext['notification_channel']]??'-') ?></strong></div>
            <div class="col-md-4"><div class="text-muted small">Gemeldet von</div><strong><?= $fmt($ext['notified_by']) ?></strong></div>
            <div class="col-md-4"><div class="text-muted small">Weitere Partei</div><strong><?= $fmt($ext['involved_party']) ?></strong></div>
            <div class="col-md-4"><div class="text-muted small">Externe Vorfall-ID</div><strong><?= $fmt($ext['external_incident_id']) ?></strong></div>
            <div class="col-md-4"><div class="text-muted small">Vorfallzeitpunkt</div><strong><?= $fmt($ext['event_at']) ?></strong></div>
            <div class="col-md-4"><div class="text-muted small">Vorfallort</div><strong><?= $fmt($ext['event_location']) ?></strong></div>
            <div class="col-md-4"><div class="text-muted small">Artikelreferenz / Lieferschein</div><strong><?= $fmt($ext['article_reference']) ?> / <?= $fmt($ext['delivery_note']) ?></strong></div>
            <div class="col-md-4"><div class="text-muted small">Fehlerkategorie</div><strong><?= $fmt($extLabel($eightdCatalog['categories'],$ext['error_category'])) ?></strong></div>
            <div class="col-md-4"><div class="text-muted small">Fehlerbild</div><strong><?= $fmt($extLabel($eightdCatalog['patterns'],$ext['error_pattern'])) ?></strong></div>
            <div class="col-md-4"><div class="text-muted small">Prozessbereich</div><strong><?= $fmt($extLabel($eightdCatalog['processes'],$ext['process_area'])) ?></strong></div>
            <div class="col-md-4"><div class="text-muted small">Ursachenkategorie (vorläufig)</div><strong><?= $fmt($extLabel($eightdCatalog['causes'],$ext['root_cause_category'])) ?></strong></div>
            <?php foreach (eightd_risk_labels() as $key=>$label): ?>
            <div class="col-md-4"><div class="text-muted small"><?= $fmt($label) ?></div><strong><?= $fmt(eightd_risk_label($ext[$key]??null)) ?></strong></div>
            <?php endforeach; ?>
            <?php if (eightd_risk_legacy_pending($ext,'safety') || eightd_risk_legacy_pending($ext,'environment')): ?><div class="col-12 small text-muted">Eine frühere positive Sammelbewertung ist vorhanden; offene Einzelkriterien bitte prüfen.</div><?php endif; ?>
            <div class="col-md-4"><div class="text-muted small">Melder</div><strong><?= $fmt($ext['reporter_name']) ?></strong></div>
            <div class="col-md-4"><div class="text-muted small">Möglicher Verursacher (Bereich / Organisation)</div><strong><?= $fmt(eightd_causer_label($ext['suspected_causer'])) ?></strong></div>
            <?php if (!eightd_decision_schema_present($ext)): ?>
            <div class="col-12"><div class="alert alert-warning small mb-0">Bewertung und Genehmigung noch nicht installiert. Bitte SQL-Migration 06 ausführen.</div></div>
            <?php else: ?>
            <?php foreach (eightd_decision_definitions() as $key=>$def): $decision=(string)($ext[$key]??'open'); ?>
            <div class="col-12 col-md-6"><div class="border rounded p-3 h-100">
                <div class="text-muted small"><?= $fmt($def['label']) ?></div><strong><?= $fmt(eightd_decision_labels()[$decision]??'-') ?></strong>
                <?php if (in_array($decision,['yes','no'],true)): ?><div class="small text-muted mt-2"><?= $fmt($def['reason_label']) ?></div><div style="overflow-wrap:anywhere"><?= nl2br($fmt($ext[$def['reason']]??null)) ?></div><?php endif; ?>
            </div></div>
            <?php endforeach; ?>
            <?php endif; ?>
            <?php if (in_array($ext['responsibility_status']??'', ['suspected','confirmed'], true)): ?>
            <div class="col-12 small text-muted">Frühere Verantwortlichkeit (Altbestand): <?= $fmt($statusLabels[$ext['responsibility_status']]) ?>. Keine automatische Übertragung auf die neuen Bewertungen.</div>
            <?php endif; ?>
        </div>
        <?php foreach (['impact_description'=>'Auswirkungen','immediate_action'=>'Sofortmaßnahme','evidence_notes'=>'Historische Nachweisnotizen'] as $key=>$label): ?>
          <?php if(trim((string)$ext[$key])!==''): ?><hr><div class="small text-muted mb-1"><?= $fmt($label) ?></div><div><?= nl2br($fmt($ext[$key])) ?></div><?php endif; ?>
        <?php endforeach; ?>
        <?php if(($claimViewCanEdit ?? can_edit())): ?>
        <details class="mt-4 no-print" id="8dDetailEdit"><summary class="fw-bold btn btn-outline-primary btn-sm">Fachliche Angaben bearbeiten</summary>
            <form action="8d_claim_details_save.php" method="post" id="eightdDetailForm" class="mt-3 border rounded p-3">
                <?= csrf_field() ?><input type="hidden" name="claim_id" value="<?= (int)$id ?>">
                <?php
                $detailSiteId = (int)$ext['site_unit_id'];
                $detailAreas = array_values(array_filter($eightdCatalog['areas'], static fn($r)=>(int)$r['site_id']===$detailSiteId));
                $detailAllowedCodes = array_column(array_filter($eightdCatalog['siteCategories'], static fn($r)=>(int)$r['site_id']===$detailSiteId), 'category_code');
                $detailCategories = array_values(array_filter($eightdCatalog['categories'], static fn($r)=>in_array($r['code'],$detailAllowedCodes,true)));
                $detailPatterns = array_values(array_filter($eightdCatalog['patterns'], static fn($r)=>(string)$r['category_code']===(string)$ext['error_category']));
                ?>
                <div class="alert alert-warning" id="eightdDetailCatalogError" hidden>Fehlerkatalog konnte nicht geladen werden. Bitte Seite neu laden oder Administration informieren. Speichern wurde zum Schutz der vorhandenen Angaben deaktiviert.</div>
                <div class="row g-3">
                <div class="col-md-4"><label class="form-label">Standort / Unternehmen</label><input type="hidden" id="detailSiteSelect" name="site_unit_id" value="<?= (int)$ext['site_unit_id'] ?>"><div class="form-control bg-light"><?= $fmt($ext['site_name']) ?></div><div class="form-text">Standortwechsel bestehender Fälle nur über einen gesonderten berechtigten Vorgang.</div></div>
                <div class="col-md-4"><label class="form-label">Leistungsbereich</label><select class="form-select" name="service_area_id" id="detailAreaSelect" required><?= eightd_option_html($detailAreas,'id','name',(string)$ext['service_area_id']) ?></select></div>
                <div class="col-md-4"><label class="form-label">Reklamationsart</label><select name="claim_type" class="form-select">
                  <?php foreach (['internal'=>'Interne Reklamation','customer'=>'Kundenreklamation','supplier'=>'Lieferantenreklamation'] as $code=>$name): ?><option value="<?= $code ?>" <?= $claim['claim_type']===$code?'selected':'' ?>><?= $name ?></option><?php endforeach; ?></select></div>
                <div class="col-md-4"><label class="form-label">Kundenbetroffenheit</label><select name="customer_impact" class="form-select"><?php foreach($yesNo as $code=>$label): ?><option value="<?= $code ?>" <?= $ext['customer_impact']===$code?'selected':'' ?>><?= $fmt($label) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-4"><label class="form-label">Meldekanal</label><select name="notification_channel" class="form-select"><?php foreach($channelLabels as $code=>$label): ?><option value="<?= $code ?>" <?= $ext['notification_channel']===$code?'selected':'' ?>><?= $fmt($label) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-4"><label class="form-label">Gemeldet von</label><input class="form-control" name="notified_by" value="<?= $fmt($ext['notified_by'])==='-'?'':$fmt($ext['notified_by']) ?>"></div>
                <div class="col-md-4"><label class="form-label">Weitere Partei</label><input class="form-control" name="involved_party" value="<?= $fmt($ext['involved_party'])==='-'?'':$fmt($ext['involved_party']) ?>"></div>
                <div class="col-md-4"><label class="form-label">Externe Vorfall-ID</label><input class="form-control" name="external_incident_id" value="<?= $ext['external_incident_id']!==null?$fmt($ext['external_incident_id']):'' ?>"></div>
                <div class="col-md-4"><label class="form-label">Zeitpunkt</label><input class="form-control" type="datetime-local" name="event_at" value="<?= $ext['event_at']?e(str_replace(' ','T',substr($ext['event_at'],0,16))):'' ?>"></div>
                <div class="col-md-4"><label class="form-label">Ort</label><input class="form-control" name="event_location" value="<?= $ext['event_location']!==null?$fmt($ext['event_location']):'' ?>"></div>
                <?php if (!$eightdCanEditClassification): ?>
                <div class="col-12"><div class="alert alert-light border small mb-0">QM-Klassifizierung kann nur von berechtigten QM-/Analytics-Rollen geändert werden. Die bestehenden Werte bleiben erhalten.</div></div>
                <?php endif; ?>
                <div class="col-md-4"><label class="form-label">Fehlerkategorie</label><select class="form-select" id="detailCategorySelect" <?= !$eightdCanEditClassification ? 'disabled' : '' ?> name="error_category"><?= eightd_option_html($detailCategories,'code','name',(string)$ext['error_category']) ?></select></div>
                <div class="col-md-4"><label class="form-label">Fehlerbild</label><select class="form-select" id="detailPatternSelect" <?= !$eightdCanEditClassification ? 'disabled' : '' ?> name="error_pattern"><?= eightd_option_html($detailPatterns,'code','name',(string)$ext['error_pattern']) ?></select></div>
                <div class="col-md-4"><label class="form-label">Prozessbereich</label><select class="form-select" name="process_area" <?= !$eightdCanEditClassification ? 'disabled' : '' ?>><?= eightd_option_html($eightdCatalog['processes'],'code','name',(string)$ext['process_area']) ?></select></div>
                <div class="col-md-4"><label class="form-label">Vorläufige Ursache</label><select class="form-select" name="root_cause_category" <?= !$eightdCanEditClassification ? 'disabled' : '' ?>><?= eightd_option_html($eightdCatalog['causes'],'code','name',(string)$ext['root_cause_category'],false) ?></select></div>
                <div class="col-md-4"><label class="form-label">Melder</label><input class="form-control" name="reporter_name" value="<?= $ext['reporter_name']!==null?$fmt($ext['reporter_name']):'' ?>"></div>
                <div class="col-md-4"><label class="form-label">Möglicher Verursacher (Bereich / Organisation)</label><select class="form-select" name="suspected_causer"><?php $causerOptions=eightd_causer_options(); $oldCauser=(string)($ext['suspected_causer']??''); if ($oldCauser!=='' && !isset($causerOptions[$oldCauser])) {$causerOptions=['legacy'=>'Historische Angabe beibehalten (nicht angezeigt)']+$causerOptions; $oldCauser='legacy';} ?><?= qm_select_options($causerOptions,$oldCauser?:'unknown') ?></select></div>
                <?= eightd_decision_fields_html('detail',$ext) ?>
                <div class="col-12"><label class="form-label">Auswirkungen</label><textarea class="form-control" name="impact_description" rows="3"><?= htmlspecialchars((string)$ext['impact_description'],ENT_QUOTES,'UTF-8') ?></textarea></div>
                <div class="col-12"><label class="form-label">Sofortmaßnahme</label><textarea class="form-control" name="immediate_action" rows="3"><?= htmlspecialchars((string)$ext['immediate_action'],ENT_QUOTES,'UTF-8') ?></textarea></div>
                <?php foreach(eightd_risk_labels() as $key=>$label): ?>
                <div class="col-md-4"><label class="form-label"><?= $fmt($label) ?></label><select class="form-select" name="<?= $fmt($key) ?>"><?= eightd_risk_options($ext[$key]??null) ?></select></div>
                <?php endforeach; ?>
                </div><button type="submit" class="btn btn-primary mt-3">Fachliche Angaben speichern</button>
            </form>
        </details>
        <script id="eightdDetailCatalogData" type="application/json"><?= json_encode($eightdCatalog,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
        <script id="eightdSelectedData" type="application/json"><?= json_encode(['area'=>(string)$ext['service_area_id'],'category'=>(string)$ext['error_category'],'pattern'=>(string)$ext['error_pattern']],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
        <script src="assets/8d-detail-form.js?v=20261202-133"></script>
        <script defer src="assets/8d-decisions.js?v=20261202-14"></script>
        <?php endif; ?>
    <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . "/8d_email_panel.php"; ?>
