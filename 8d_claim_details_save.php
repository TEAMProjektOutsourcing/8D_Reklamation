<?php
/** Aktualisiert fachliche 8D-Zusatzangaben; beansprucht keine D1–D8-Änderungen. */
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__.'/functions.php';
require_once __DIR__.'/qm_helper.php';
require_once __DIR__.'/analytics_access_helper.php';
require_once __DIR__.'/includes/8d_extension.php';
require_login();
require_csrf();
if (!can_edit()) {http_response_code(403);exit('Keine Bearbeitungsberechtigung.');}
$id=(int)($_POST['claim_id']??0);
if ($id <= 0) {http_response_code(400);exit('Fehlende Fallnummer.');}
$db=pdo();
require_claim_access($id);
$stmt=$db->prepare('SELECT * FROM claims WHERE id=?');$stmt->execute([$id]);$claim=$stmt->fetch(PDO::FETCH_ASSOC);
$stmt=$db->prepare('SELECT * FROM qm8d_claim_details WHERE claim_id=?');$stmt->execute([$id]);$old=$stmt->fetch(PDO::FETCH_ASSOC);
if (!$claim || !$old) {http_response_code(404);exit('Vorgang nicht gefunden oder noch ohne Erweiterung.');}

// Standort eines bestehenden Falles ist nicht über fachliche Angaben verschiebbar.
if (isset($_POST['site_unit_id']) && (string)$_POST['site_unit_id'] !== (string)$old['site_unit_id']) {
    flash('danger','Ein Standortwechsel ist hier nicht zulässig.'); redirect('claim_view.php?id='.$id);
}
// Vorhandenen 8D-Kern als Basis verwenden; nur ausdrücklich übermittelte Zusatzeigenschaften aktualisieren.
$combined=array_merge($claim,$old,$_POST);
// Wie im September-Metadateneditor: Klassifizierung nur bei Analytics-Berechtigung.
$canChangeClassification = analytics_can_view(current_user());
if (!$canChangeClassification) {
    foreach (['error_category', 'error_pattern', 'process_area', 'root_cause_category'] as $field) {
        $combined[$field] = $old[$field] ?? '';
    }
}
$combined['site_unit_id']=$old['site_unit_id'];
// Einzelbewertungen: leere Auswahl = ungeklärt, nicht pauschal Nein.
$combined['case_reference_type']=$old['case_reference_type'];
$combined['problem_description']=$claim['problem_description'];
$combined['article_number']=$claim['article_number'];
$combined['article_reference']=$old['article_reference']??'';
$combined['delivery_note']=$old['delivery_note']??'';
$combined['claim_type'] = (string)($_POST['claim_type'] ?? $claim['claim_type']);
try {
    eightd_require_decision_schema($db);
    // Bei einer ausdrücklich gesendeten Entscheidung muss deren Begründung mitgesendet werden.
    // Kein versehentliches Erben einer alten Begründung aus array_merge().
    foreach (eightd_decision_definitions() as $key=>$def) {
        unset($combined[$key],$combined[$def['reason']]);
        if (array_key_exists($key,$_POST)) {
            $combined[$key]=$_POST[$key];
            if (array_key_exists($def['reason'],$_POST)) $combined[$def['reason']]=$_POST[$def['reason']];
        }
    }
    $data=eightd_validate($db,$combined,$old);
    $newClaimType = $data['claim_type'];
    unset($data['claim_type']);
    $fields=array_keys($data);
    $sets=implode(', ',array_map(static fn($k)=>'`'.$k.'` = ?', $fields));
    $values=array_values($data);$values[]=$id;
    $db->beginTransaction();
    $db->prepare('UPDATE qm8d_claim_details SET '.$sets.' WHERE claim_id=?')->execute($values);
    $db->prepare('UPDATE claims SET claim_type=? WHERE id=?')->execute([$newClaimType,$id]);
    // Legacy-QM-Klassifizierung bleibt für ältere Reports lesbar.
    if ($canChangeClassification) {
        qm_save_claim_fields($db,$id,eightd_legacy_qm_post($combined));
    }
    log_history($id,'8D-Vorfalldaten aktualisiert','Fachliche Zuordnung und Klassifizierung aktualisiert.');
    $decisionChanges=[];
    foreach (eightd_decision_definitions() as $key=>$def) {
        $before=(string)($old[$key]??'open');
        $after=$data[$key];
        if ($before!==$after || (string)($old[$def['reason']]??'')!==(string)($data[$def['reason']]??'')) {
            $labels=eightd_decision_labels();
            $decisionChanges[]=$def['label'].' '.($labels[$before]??$before).' → '.$labels[$after].
                ((string)($old[$def['reason']]??'')!==(string)($data[$def['reason']]??'') ? ' (Begründung geändert)' : '');
        }
    }
    if ($decisionChanges) log_history($id,'Bewertung / Genehmigung geändert',implode("\n",$decisionChanges));
    $db->commit();
    flash('success','Erweiterte Vorfalldaten gespeichert.');
} catch(Throwable $e) {
    if($db->inTransaction()) $db->rollBack();
    error_log('8D Update fehlgeschlagen: '.$e->getMessage());
    flash('danger',$e instanceof InvalidArgumentException?$e->getMessage():'Vorfalldaten konnten nicht gespeichert werden.');
}
redirect('claim_view.php?id='.$id);
