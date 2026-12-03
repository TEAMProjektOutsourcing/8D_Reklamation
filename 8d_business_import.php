<?php
/** Betriebsnummern-Import, ausschließlich für Administratoren. */
declare(strict_types=1);
require_once __DIR__.'/auth.php';
require_once __DIR__.'/includes/8d_extension.php';
require_once __DIR__.'/includes/8d_business_import.php';
require_admin();
$db=pdo();
$ready=eightd_business_code_ready($db)&&locations_enabled();
$error='';$summary=$_SESSION['qm8d_business_import_summary']??null;
unset($_SESSION['qm8d_business_import_summary']);
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    require_csrf();
    try {
        if(!$ready) throw new InvalidArgumentException('Bitte SQL 11 und die Standortverwaltung prüfen.');
        if(($_POST['confirm']??null)!=='1') throw new InvalidArgumentException('Bitte die Zuordnungen bestätigen.');
        if(!is_array($_POST['site']??null)||!is_array($_POST['acl']??null)) throw new InvalidArgumentException('Ungültige Auswahl.');
        $_SESSION['qm8d_business_import_summary']=eightd_business_import($db,$_POST['site'],$_POST['acl']);
        redirect('8d_business_import.php');
    } catch(Throwable $e) {
        if($db->inTransaction()) $db->rollBack();
        $error=$e instanceof InvalidArgumentException?$e->getMessage():'Import fehlgeschlagen. Keine Änderungen aus dieser Transaktion übernommen. Bitte Serverprotokoll prüfen.';
        if(!($e instanceof InvalidArgumentException)) error_log('8D Betriebsnummernimport: '.$e->getMessage());
    }
}
$sources=eightd_business_sources();
$snapshot=['sites'=>[],'locations'=>[],'maps'=>[]];
if($ready) {
    try {$snapshot=eightd_business_snapshot($db);}catch(Throwable $e){$ready=false;$error='Stammdaten konnten nicht geladen werden.';error_log('8D Betriebsnummern Vorschau: '.$e->getMessage());}
}
$siteIndex=eightd_business_index($snapshot['sites']);$mapBySite=eightd_business_index($snapshot['maps'],'site_id');
$locIndex=eightd_business_index($snapshot['locations']);$mapByLoc=eightd_business_index($snapshot['maps'],'standort_id');
require __DIR__.'/header.php';
?>
<div class="container-fluid py-2">
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
 <div><h1 class="h3 mb-1">Betriebsnummern übernehmen</h1><p class="text-muted mb-0">12 Betriebe · 28 Leistungsbereiche / Abteilungen · Quelle: aktive Betriebsnummern, Stand 14.10.2026</p></div>
 <a href="8d_catalog_admin.php" class="btn btn-outline-secondary">Zur Standortverwaltung</a>
</div>
<?php if($error): ?><div class="alert alert-danger" role="alert"><?=e($error)?></div><?php endif; ?>
<?php if(is_array($summary)): $s=$summary['stats']; ?>
<div class="card mb-3"><div class="card-body"><h2 class="h5 text-success">Import gespeichert</h2>
<p><?= (int)$s['inserted'] ?> neue Bereiche · <?= (int)$s['assigned'] ?> Betriebsnummern an vorhandenen Bereichen ergänzt · <?= (int)$s['kept'] ?> bereits vorhanden · <?= (int)$s['skipped'] ?> übersprungen.</p>
<p><?= (int)$s['sites'] ?> Werke und <?= (int)$s['locations'] ?> Berechtigungsstandorte neu · <?= (int)$s['maps'] ?> neue Berechtigungszuordnungen.</p>
<?php if($s['inactive']): ?><p class="text-warning"><?= (int)$s['inactive'] ?> vorhandene deaktivierte Bereiche bleiben deaktiviert.</p><?php endif; ?>
<ul class="mb-0 small"><?php foreach($summary['results'] as $line): ?><li><?=e($line)?></li><?php endforeach; ?></ul></div></div>
<?php endif; ?>
<?php if(!$ready): ?><div class="alert alert-warning">Vor dem Import SQL 11 ausführen und die Standortverwaltung prüfen. Bestehende Reklamationen werden nicht verändert.</div>
<?php else: ?>
<div class="alert alert-info"><strong>Bitte die Vorschläge prüfen.</strong> Bereits zugeordnete Berechtigungsstandorte werden nicht verändert. Neu angelegte Standorte benötigen anschließend Benutzerberechtigungen und einen Freigabeprüfer. Bestehende Leistungsbereiche und deren historische Reklamationen bleiben erhalten. Identische Nummern bei unterschiedlichen Tätigkeiten sind zulässig.</div>
<form method="post">
<?=csrf_field()?>
<?php foreach($sources as $source): $g=$source['id'];$proposal=eightd_business_suggest($source,$snapshot);
$postedSites=is_array($_POST['site']??null)?$_POST['site']:[];
$postedAcls=is_array($_POST['acl']??null)?$_POST['acl']:[];
$selectedSite=is_string($postedSites[$g]??null)?$postedSites[$g]:$proposal['site'];
$selectedAcl=is_string($postedAcls[$g]??null)?$postedAcls[$g]:$proposal['acl']; ?>
<div class="card mb-3"><div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap"><strong><?=e($source['name'])?></strong><span class="text-muted small"><?=count($source['areas'])?> Leistungsbereiche · Betrieb <?=e($g)?></span></div><div class="card-body">
 <div class="row g-3">
  <div class="col-lg-6"><label class="form-label" for="werk_<?=e($g)?>">Zielwerk / Unternehmen im 8D-Tool</label>
   <select class="form-select" id="werk_<?=e($g)?>" name="site[<?=e($g)?>]" required>
    <option value="" <?=$selectedSite===''?'selected':''?>>Bitte ausdrücklich auswählen</option>
    <option value="new" <?=$selectedSite==='new'?'selected':''?>>Neues Werk anlegen: <?=e($source['name'])?></option>
    <option value="skip" <?=$selectedSite==='skip'?'selected':''?>>Diesen Betrieb überspringen</option>
    <?php foreach($snapshot['sites'] as $site): $sid=(int)$site['id'];$mapped=(int)($mapBySite[$sid]['standort_id']??0); ?>
     <option value="<?=$sid?>" <?=($selectedSite===(string)$sid?'selected':'')?> <?=((int)$site['active']!==1?'disabled':'')?> ><?=e($site['name'].' · '.$site['code'].($mapped?' · Berechtigung: '.($locIndex[$mapped]['kuerzel']??('ID '.$mapped)):' · nicht zugeordnet').((int)$site['active']!==1?' · deaktiviert':''))?></option>
    <?php endforeach; ?>
   </select>
  </div>
  <div class="col-lg-6"><label class="form-label" for="acl_<?=e($g)?>">Berechtigungsstandort (nur wenn noch nicht zugeordnet)</label>
   <select class="form-select" id="acl_<?=e($g)?>" name="acl[<?=e($g)?>]" required>
    <option value="keep" <?=$selectedAcl==='keep'?'selected':''?>>Beibehalten / keine neue Zuordnung</option>
    <option value="new" <?=$selectedAcl==='new'?'selected':''?>>Neuen Berechtigungsstandort anlegen · <?=e($source['new_acl_code'])?></option>
    <?php foreach($snapshot['locations'] as $loc): $lid=(int)$loc['id'];$linked=(int)($mapByLoc[$lid]['site_id']??0); ?>
    <option value="<?=$lid?>" <?=($selectedAcl===(string)$lid?'selected':'')?> <?=((int)$loc['aktiv']!==1?'disabled':'')?> ><?=e($loc['kuerzel'].' · '.$loc['name'].($linked?' · zugeordnet an '.($siteIndex[$linked]['name']??('Werk-ID '.$linked)):' · frei').((int)$loc['aktiv']!==1?' · deaktiviert':''))?></option>
    <?php endforeach; ?>
   </select>
  </div>
 </div>
 <p class="text-muted small mt-2 mb-2"><?=e(implode(' ',$proposal['notes']))?></p>
 <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th scope="col" style="width:13rem">Betriebsnummer / Kürzel</th><th scope="col">Leistungsbereich / Abteilung</th></tr></thead><tbody>
 <?php foreach($source['areas'] as $area): ?><tr><td class="font-monospace"><?=e($area['number'])?></td><td><?=e($area['name'])?></td></tr><?php endforeach; ?>
 </tbody></table></div>
</div></div>
<?php endforeach; ?>
<div class="card mb-4"><div class="card-body"><div class="form-check mb-3"><input type="checkbox" class="form-check-input" name="confirm" id="confirm_import" value="1" required><label class="form-check-label" for="confirm_import">Ich habe alle Werks- und Berechtigungszuordnungen geprüft und bestätige auch die ausgewählten Neuanlagen.</label></div><button class="btn btn-primary" type="submit">Bestätigte Zuordnungen importieren</button> <a class="btn btn-outline-secondary" href="8d_catalog_admin.php">Abbrechen</a><p class="text-muted small mb-0 mt-2">Der Import läuft in einer Transaktion. Bei Konflikten werden keine Teiländerungen gespeichert. Keine historischen Fälle werden umgeschrieben.</p></div></div>
</form>
<?php endif; ?>
</div>
<?php require __DIR__.'/footer.php'; ?>
