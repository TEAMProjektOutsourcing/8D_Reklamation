<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/includes/8d_partner_import.php';
require_admin();
$db=pdo();$sites=[];
foreach(get_locations(false) as $loc)$sites[(int)$loc['id']]=(string)$loc['name'];
$siteRaw=$_GET['site']??(string)(array_key_first($sites)??0);
$site=is_scalar($siteRaw)?(int)$siteRaw:0;
if(!isset($sites[$site]))$site=(int)(array_key_first($sites)??0);
$type=is_string($_GET['type']??null)&&in_array($_GET['type'],['customer','supplier','internal'],true)?$_GET['type']:'customer';
if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
    require_csrf();
    try{
        $postSite=(int)qm8d_pa_id($_POST['site']??null);
        if(!isset($sites[$postSite]))throw new Qm8dPartnerException('Standort nicht verfügbar.');
        $postType=qm8d_partner_type(qm8d_partner_scalar($_POST,'type'));
        if(qm8d_partner_scalar($_POST,'confirm')!=='yes')throw new Qm8dPartnerException('Bitte die Übernahme bestätigen.');
        $keys=qm8d_pi_selection($_POST['keys']??null);
        $site=$postSite;$type=$postType;
        $db->beginTransaction();$result=qm8d_pi_import($db,$site,$type,$keys,(int)current_user()['id']);$db->commit();
        flash('success',$result['created'].' Partner übernommen. '.$result['skipped'].' bereits vorhandene oder nicht mehr verfügbare Vorschläge übersprungen.');
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if(!($e instanceof Qm8dPartnerException))error_log('8D Partnerimport: '.$e->getMessage());flash('danger',$e instanceof Qm8dPartnerException?$e->getMessage():'Import fehlgeschlagen. Keine Teilübernahme gespeichert. Bitte SQL 09/10 und Datenbank prüfen.');}
    redirect('partner_catalog_import.php?'.http_build_query(['site'=>$site,'type'=>$type]));
}
$data=null;$error=false;$hints=[];
if($site){try{qm8d_partner_scope($site);$data=qm8d_pi_read($db,$site,$type);$hints=qm8d_pi_hints($data);}catch(Throwable $e){error_log('8D Partnerimport Vorschau: '.$e->getMessage());$error=true;}}
$search=is_string($_GET['q']??null)?trim(substr($_GET['q'],0,300)):'';
$rows=$data['missing']??[];
if($search!=='')$rows=array_filter($rows,static fn($g)=>stripos(implode(' ',array_keys($g['variants'])),$search)!==false);
$total=count($rows);$pages=max(1,(int)ceil($total/100));$page=max(1,min($pages,is_scalar($_GET['page']??null)?(int)$_GET['page']:1));$visible=array_slice($rows,($page-1)*100,100,true);
require __DIR__.'/header.php';
?>
<div class="container-fluid py-3">
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3"><div><div class="small text-muted">Administration · 8D v1.6.4</div><h1 class="h3 fw-bold">Partner aus Reklamationen übernehmen</h1><p class="text-muted mb-0">Vorhandene Namen prüfen und gezielt als Stammdaten übernehmen.</p></div><a class="btn btn-outline-secondary" href="partner_catalog_admin.php?<?= e(http_build_query(['site'=>$site,'type'=>$type])) ?>">Zur Partnerverwaltung</a></div>
<div class="card mb-3"><div class="card-body"><form method="get" class="row g-2 align-items-end"><div class="col-md-4"><label class="form-label">Standort</label><select name="site" class="form-select"><?php foreach($sites as $id=>$name): ?><option value="<?= $id ?>" <?= $site===$id?'selected':'' ?>><?= e($name) ?></option><?php endforeach; ?></select></div><div class="col-md-3"><label class="form-label">Reklamationsart</label><select name="type" class="form-select"><?php foreach(['customer','supplier','internal'] as $t): ?><option value="<?= $t ?>" <?= $type===$t?'selected':'' ?>><?= e(qm8d_pa_type_label($t)) ?></option><?php endforeach; ?></select></div><div class="col-md-3"><label class="form-label">Name suchen</label><input name="q" class="form-control" value="<?= e($search) ?>"></div><div class="col-md-2"><button class="btn btn-primary w-100">Anzeigen</button></div></form></div></div>
<?php if($error): ?><div class="alert alert-danger">Vorschau konnte nicht geladen werden. Bitte SQL 09 und 10 sowie die Datenbank prüfen.</div>
<?php elseif(!$site): ?><div class="alert alert-warning">Kein Standort vorhanden.</div>
<?php elseif($data!==null): ?>
<div class="row g-2 mb-3"><?php foreach(['Neue Vorschläge'=>count($data['missing']),'Bereits zugeordnete Reklamationen'=>$data['known'],'Reklamationen ohne gültigen Namen'=>$data['invalid']] as $label=>$n): ?><div class="col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-muted"><?= e($label) ?></div><div class="fs-3 fw-bold"><?= (int)$n ?></div></div></div></div><?php endforeach; ?></div>
<div class="alert alert-light border small">Es werden ausschließlich Reklamationen des ausgewählten Standorts und Typs berücksichtigt. Identische normalisierte Namen, auch frühere Namen und deaktivierte Partner, werden nicht nochmals angelegt. Ähnliche Namen sind lediglich Hinweise; bitte fachlich prüfen und gegebenenfalls in der Partnerverwaltung zusammenführen. Historische Reklamationen und Freigaben bleiben unverändert. Fälle ohne Standort werden hier nicht automatisch zugeordnet.</div>
<div class="card"><div class="card-body"><h2 class="h5">Importvorschläge (<?= $total ?>)</h2>
<?php if(!$visible): ?><p class="text-muted mb-0">Keine neuen passenden Partner gefunden.</p><?php else: ?>
<form method="post" id="partnerImportForm"><?= csrf_field() ?><input type="hidden" name="site" value="<?= $site ?>"><input type="hidden" name="type" value="<?= e($type) ?>">
<div class="d-flex gap-2 flex-wrap mb-2"><button type="button" class="btn btn-sm btn-outline-secondary" id="piSelectAll">Alle auf dieser Seite auswählen</button><button type="button" class="btn btn-sm btn-outline-secondary" id="piClearAll">Auswahl aufheben</button></div>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Übernehmen</th><th>Partnername</th><th>Reklamationen</th><th>Prüfhinweis</th></tr></thead><tbody>
<?php foreach($visible as $key=>$g): ?><tr><td><input class="form-check-input pi-choice" type="checkbox" name="keys[]" value="<?= e($key) ?>" aria-label="<?= e($g['name'].' übernehmen') ?>"></td><td><strong><?= e($g['name']) ?></strong><?php if(count($g['variants'])>1): ?><div class="small text-muted">Schreibweisen: <?= e(implode(' · ',array_keys($g['variants']))) ?></div><?php endif; ?></td><td><?= (int)$g['total'] ?></td><td><?php if(!empty($hints[$key])): ?><span class="badge bg-warning text-dark">Ähnlicher Name</span><div class="small"><?= e(implode(' · ',$hints[$key])) ?></div><?php else: ?><span class="text-muted">–</span><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div><label class="form-check mb-3"><input type="checkbox" class="form-check-input" name="confirm" value="yes" required><span class="form-check-label">Ich habe die ausgewählten Namen geprüft und möchte sie als feste Partner übernehmen.</span></label><button class="btn btn-primary" type="submit">Ausgewählte Partner übernehmen</button></form>
<script src="assets/8d-partner-import.js?v=164" defer></script>
<?php endif; ?>
<?php if($pages>1): ?><div class="d-flex align-items-center gap-3 mt-3"><?php if($page>1): ?><a href="?<?= e(http_build_query(['site'=>$site,'type'=>$type,'q'=>$search,'page'=>$page-1])) ?>">Zurück</a><?php endif; ?><span>Seite <?= $page ?> von <?= $pages ?></span><?php if($page<$pages): ?><a href="?<?= e(http_build_query(['site'=>$site,'type'=>$type,'q'=>$search,'page'=>$page+1])) ?>">Weiter</a><?php endif; ?></div><?php endif; ?>
</div></div><?php endif; ?></div>
<?php require __DIR__.'/footer.php'; ?>
