<?php
/** Ergänzung zum bestehenden 8D-Bericht. Nur nach require_claim_access($id) einbinden. */
if (!isset($db, $id, $claim)) { throw new RuntimeException('8D-Berichtskontext fehlt.'); }
$extraStmt = $db->prepare('SELECT d.*, s.name AS site_name, a.name AS area_name FROM qm8d_claim_details d JOIN qm8d_site_units s ON s.id=d.site_unit_id JOIN qm8d_service_areas a ON a.id=d.service_area_id WHERE d.claim_id=?');
$extraStmt->execute([(int)$id]);
$extra = $extraStmt->fetch(PDO::FETCH_ASSOC);
if ($extra):
    require_once __DIR__.'/8d_extension.php';
    $catalog = eightd_catalog($db);
    $nameOf = static function(array $rows, ?string $code): string {
        if ($code === null || $code === '') return '-';
        foreach ($rows as $row) { if ((string)($row['code'] ?? '') === $code) return (string)$row['name']; }
        return $code;
    };
    $escExtra = static fn($value): string => htmlspecialchars((string)($value === null || $value === '' ? '-' : $value), ENT_QUOTES, 'UTF-8');
    $lookupImpact = ['yes'=>'Ja','no'=>'Nein','unknown'=>'Ungeklärt'];
    $lookupChannel = eightd_notification_channels();
    $itemFields = [
        'Standort / Unternehmen' => $extra['site_name'],
        'Leistungsbereich' => $extra['area_name'],
        'Vorfall-ID' => $claim['claim_number'],
        'Artikelbezug' => $extra['case_reference_type']==='article' ? 'Ja' : 'Nein',
        'Kundenbetroffenheit' => $lookupImpact[$extra['customer_impact']] ?? '-',
        'Meldekanal' => $lookupChannel[$extra['notification_channel']] ?? '-',
        'Gemeldet von' => $extra['notified_by'],
        'Externe Vorfall-ID' => $extra['external_incident_id'],
        'Weitere beteiligte Partei' => $extra['involved_party'],
        'Vorfallzeitpunkt' => $extra['event_at'],
        'Vorfallort' => $extra['event_location'],
        'Charge / Referenz' => $extra['article_reference'],
        'Lieferschein' => $extra['delivery_note'],
        'Fehlerkategorie' => $nameOf($catalog['categories'], $extra['error_category']),
        'Fehlerbild' => $nameOf($catalog['patterns'], $extra['error_pattern']),
        'Prozessbereich' => $nameOf($catalog['processes'], $extra['process_area']),
        'Ursachenkategorie (vorläufig)' => $nameOf($catalog['causes'], $extra['root_cause_category']),
        'Melder' => $extra['reporter_name'],
        'Möglicher Verursacher (Bereich / Organisation)' => eightd_causer_label($extra['suspected_causer']),
    ];
    if (eightd_decision_schema_present($extra)) {
        foreach (eightd_decision_definitions() as $key=>$def) $itemFields[$def['label']]=eightd_decision_labels()[$extra[$key]]??'-';
    }
    foreach (eightd_risk_labels() as $key=>$label) $itemFields[$label]=eightd_risk_label($extra[$key]??null);
    if (eightd_risk_legacy_pending($extra,'safety')) $itemFields['Frühere Sicherheits-Sammelbewertung']='Ja – Einzelkriterien prüfen';
    if (eightd_risk_legacy_pending($extra,'environment')) $itemFields['Frühere Umwelt-Sammelbewertung']='Ja – Einzelkriterien prüfen';
    $texts = [
        'Auswirkungen' => $extra['impact_description'],
        'Sofortmaßnahmen' => $extra['immediate_action'],
        'Historische Nachweisnotizen' => $extra['evidence_notes'],
    ];
    foreach (eightd_decision_definitions() as $key=>$def) {
        if (in_array($extra[$key]??'open',['yes','no'],true)) $texts[$def['reason_label']]=$extra[$def['reason']]??'';
    }
?>
<style>
@media print {
    .qm8d-report-extra { break-inside:auto !important; page-break-inside:auto !important; }
    .qm8d-report-extra .claimreport-meta-item, .qm8d-report-extra .claimreport-text-block { break-inside:avoid-page !important; }
}
</style>
<section class="card claimreport-card qm8d-report-extra mb-3 claimreport-reveal is-visible" data-print-section="kopf">
    <div class="card-header"><h2 class="claimreport-section-title">Vorfall, Werk, Fehlerklassifizierung &amp; Verantwortung</h2>
        <div class="claimreport-section-copy">Erweiterte Angaben aus der Reklamationserfassung. Die bestätigte Ursache wird weiterhin im D4-Schritt dokumentiert.</div>
    </div>
    <div class="card-body p-3">
        <div class="claimreport-meta-grid">
            <?php foreach ($itemFields as $label => $value): ?>
            <div class="claimreport-meta-item"><div class="claimreport-meta-label"><?= $escExtra($label) ?></div><div class="claimreport-meta-value"><?= $escExtra($value) ?></div></div>
            <?php endforeach; ?>
        </div>
        <?php if (array_filter($texts, static fn($v) => trim((string)$v) !== '')): ?>
        <div class="claimreport-text-grid mt-3">
            <?php foreach ($texts as $label => $value): ?>
                <?php if (trim((string)$value) !== ''): ?>
                <div class="claimreport-text-block"><div class="claimreport-text-title"><?= $escExtra($label) ?></div><div><?= nl2br($escExtra($value)) ?></div></div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>
