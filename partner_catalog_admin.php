<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/includes/8d_partner_admin.php';
require_admin();
$db=pdo();
$locations=get_locations(false);
$siteNames=[];foreach ($locations as $loc) $siteNames[(int)$loc['id']]=(string)$loc['name'];
$siteRaw=$_GET['site']??(string)(array_key_first($siteNames)??0);
$site=is_scalar($siteRaw)?(int)$siteRaw:0;
if (!isset($siteNames[$site])) $site=(int)(array_key_first($siteNames)??0);
$type=is_string($_GET['type']??null)?$_GET['type']:'';
if (!in_array($type,['customer','supplier','internal'],true)) $type='';
$search=is_string($_GET['q']??null)?trim(substr($_GET['q'],0,500)):'';
$status=is_string($_GET['status']??null)?$_GET['status']:'';
if (!in_array($status,['active','inactive'],true)) $status='';
$ready=false;
try {
    $db->query('SELECT active,merged_into_id,revision FROM qm8d_partner_catalog LIMIT 0');
    $db->query('SELECT id FROM qm8d_partner_audit LIMIT 0');
    $ready=true;
} catch (Throwable $e) {error_log('8D Partnerverwaltung Schema: '.$e->getMessage());}
if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
    require_csrf();
    try {
        if (!$ready) throw new Qm8dPartnerException('Bitte zunächst SQL 10 installieren.');
        $postedSite=(int)qm8d_pa_id($_POST['site']??null);
        if (!isset($siteNames[$postedSite])) throw new Qm8dPartnerException('Standort nicht verfügbar.');
        $site=$postedSite;
        $db->beginTransaction();
        $msg=qm8d_pa_change($db,$_POST,(int)current_user()['id']);
        $db->commit();
        flash('success',$msg);
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        if (!($e instanceof Qm8dPartnerException)) error_log('8D Partnerverwaltung: '.$e->getMessage());
        flash('danger',$e instanceof Qm8dPartnerException?$e->getMessage():'Änderung fehlgeschlagen. Es wurden keine unvollständigen Änderungen gespeichert.');
    }
    redirect('partner_catalog_admin.php?'.http_build_query(['site'=>$site,'type'=>$type,'q'=>$search,'status'=>$status]));
}
$rows=[];$aliases=[];$countData=['counts'=>[],'unassigned'=>0];$audit=[];$readError=false;
if ($ready && $site) {
    try {
        $q=$db->prepare('SELECT * FROM qm8d_partner_catalog WHERE standort_id=? ORDER BY name,id');$q->execute([$site]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) if ($r['merged_into_id']!==null) $aliases[(string)$r['merged_into_id']][]=(string)$r['name'];
        $countData=qm8d_pa_counts($db,$site,$rows);
        $q=$db->prepare('SELECT a.*,u.name AS actor_name FROM qm8d_partner_audit a LEFT JOIN users u ON u.id=a.actor_user_id WHERE a.standort_id=? ORDER BY a.id DESC LIMIT 50');$q->execute([$site]);$audit=$q->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {error_log('8D Partnerverwaltung Liste: '.$e->getMessage());$readError=true;}
}
$canonical=array_values(array_filter($rows,static fn($r)=>$r['merged_into_id']===null));
$activeCount=count(array_filter($canonical,static fn($r)=>(int)$r['active']===1));
$visible=array_values(array_filter($canonical,static function($r)use($type,$status,$search,$aliases){
    if ($type!=='' && $r['partner_type']!==$type) return false;
    if ($status==='active' && (int)$r['active']!==1) return false;
    if ($status==='inactive' && (int)$r['active']!==0) return false;
    if ($search==='') return true;
    $hay=(string)$r['name'].' '.implode(' ',$aliases[(string)$r['id']]??[]);
    return function_exists('mb_stripos')?mb_stripos($hay,$search,0,'UTF-8')!==false:stripos($hay,$search)!==false;
}));
function qm8d_pa_hidden(array $row,int $site): void { ?>
    <?= csrf_field() ?><input type="hidden" name="site" value="<?= $site ?>"><input type="hidden" name="type" value="<?= e((string)$row['partner_type']) ?>"><input type="hidden" name="id" value="<?= e((string)$row['id']) ?>"><input type="hidden" name="revision" value="<?= e((string)$row['revision']) ?>">
<?php }
require __DIR__.'/header.php';
?>
<div class="container-fluid py-3">
    <div class="mb-3"><div class="small text-muted">Administration · 8D v1.6.4</div><h1 class="h3 fw-bold mb-1">Partner-Stammdaten</h1><p class="text-muted mb-0">Kunden, Lieferanten und interne Bereiche je Standort zentral verwalten.</p></div>
    <?php if (!$ready): ?><div class="alert alert-warning">Partnerverwaltung noch nicht installiert. Bitte SQL 09 und 10 ausführen.</div>
    <?php elseif (!$site): ?><div class="alert alert-warning">Keine Standorte eingerichtet.</div>
    <?php elseif ($readError): ?><div class="alert alert-danger">Partnerliste konnte nicht vollständig geladen werden. Bitte Datenbank prüfen.</div>
    <?php else: ?>
    <div class="row g-2 mb-3">
        <?php foreach (['Aktive Partner'=>$activeCount,'Deaktivierte Partner'=>count($canonical)-$activeCount,'Zugeordnete Reklamationen'=>array_sum($countData['counts']),'Ohne Namenszuordnung'=>$countData['unassigned']] as $label=>$number): ?>
        <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><div class="small text-muted"><?= e($label) ?></div><div class="fs-3 fw-bold"><?= (int)$number ?></div></div></div></div>
        <?php endforeach; ?>
    </div>
    <div class="alert alert-light border small">Die Anzahl wird anhand des Standorts, der Reklamationsart und des normalisierten Partnernamens einschließlich früherer Namen ermittelt. Es gibt bisher keine feste Partner-ID in den Reklamationen. Gleichnamige historische Freitexte werden mitgezählt. Alte Reklamationen, freigegebene Berichte und ihre Dokumente werden niemals umgeschrieben.</div>
    <div class="card mb-3"><div class="card-body">
      <form method="get" class="row g-2 align-items-end">
        <div class="col-md-3"><label class="form-label">Standort</label><select class="form-select" name="site"><?php foreach($siteNames as $id=>$name): ?><option value="<?= $id ?>" <?= $site===$id?'selected':'' ?>><?= e($name) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label">Reklamationsart</label><select class="form-select" name="type"><option value="">Alle</option><?php foreach(['customer','supplier','internal'] as $t): ?><option value="<?= $t ?>" <?= $type===$t?'selected':'' ?>><?= e(qm8d_pa_type_label($t)) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-2"><label class="form-label">Status</label><select class="form-select" name="status"><option value="">Alle</option><option value="active" <?= $status==='active'?'selected':'' ?>>Aktiv</option><option value="inactive" <?= $status==='inactive'?'selected':'' ?>>Deaktiviert</option></select></div>
        <div class="col-md-3"><label class="form-label">Name / früherer Name</label><input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Suchen"></div>
        <div class="col-md-1"><button class="btn btn-primary w-100">Filtern</button></div>
      </form>
    </div></div>
    <div class="card mb-3"><div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2"><div><h2 class="h6 fw-bold mb-1">Partner aus bestehenden Reklamationen</h2><p class="small text-muted mb-0">Vorhandene Freitextnamen prüfen und ohne Änderungen an alten Fällen übernehmen.</p></div><a class="btn btn-outline-primary" href="partner_catalog_import.php?<?= e(http_build_query(['site'=>$site,'type'=>$type?:'customer'])) ?>">Partner übernehmen</a></div></div>
    <div class="card mb-3"><div class="card-body"><h2 class="h6 fw-bold">Neuen Partner anlegen</h2>
      <form method="post" class="row g-2 align-items-end"><?= csrf_field() ?><input type="hidden" name="site" value="<?= $site ?>"><input type="hidden" name="operation" value="create">
        <div class="col-md-3"><label class="form-label">Art</label><select class="form-select" name="type" required><?php foreach(['customer','supplier','internal'] as $t): ?><option value="<?= $t ?>" <?= $type===$t?'selected':'' ?>><?= e(qm8d_pa_type_label($t)) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-7"><label class="form-label">Name *</label><input class="form-control" name="name" maxlength="180" required></div>
        <div class="col-md-2"><button class="btn btn-primary w-100">Anlegen</button></div>
      </form>
    </div></div>
    <div class="card mb-3"><div class="card-body"><h2 class="h5 mb-3">Partner · <?= e($siteNames[$site]) ?> (<?= count($visible) ?>)</h2>
      <?php if (!$visible): ?><p class="text-muted mb-0">Keine passenden Partner vorhanden.</p><?php endif; ?>
      <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Partner</th><th>Art</th><th>Reklamationen</th><th>Status</th><th>Verwaltung</th></tr></thead><tbody>
      <?php foreach ($visible as $row): $id=(string)$row['id'];$active=(int)$row['active']===1;$targets=array_filter($canonical,static fn($t)=>(string)$t['id']!==$id && (int)$t['active']===1 && $t['partner_type']===$row['partner_type']); ?>
        <tr><td><strong><?= e((string)$row['name']) ?></strong><?php if (!empty($aliases[$id])): ?><div class="small text-muted">Frühere Namen: <?= e(implode(' · ',$aliases[$id])) ?></div><?php endif; ?></td><td><?= e(qm8d_pa_type_label((string)$row['partner_type'])) ?></td><td><?= (int)($countData['counts'][$id]??0) ?></td><td><span class="badge <?= $active?'bg-success':'bg-secondary' ?>"><?= $active?'Aktiv':'Deaktiviert' ?></span></td><td>
        <details><summary class="text-primary" style="cursor:pointer">Bearbeiten</summary>
          <div class="border rounded p-3 mt-2" style="min-width:260px;max-width:520px">
            <form method="post" class="mb-3"><?= qm8d_pa_hidden($row,$site) ?><input type="hidden" name="operation" value="rename"><label class="form-label small">Name ändern</label><div class="input-group"><input class="form-control form-control-sm" name="name" maxlength="180" required value="<?= e((string)$row['name']) ?>"><button class="btn btn-sm btn-outline-primary">Speichern</button></div><div class="form-text">Alter Name bleibt für die Zuordnung reserviert.</div></form>
            <form method="post" class="mb-3"><?= qm8d_pa_hidden($row,$site) ?><button class="btn btn-sm btn-outline-secondary" name="operation" value="<?= $active?'disable':'enable' ?>"><?= $active?'Deaktivieren':'Reaktivieren' ?></button></form>
            <?php if ($targets): ?><form method="post"><?= qm8d_pa_hidden($row,$site) ?><input type="hidden" name="operation" value="merge"><label class="form-label small fw-bold">Mit anderem Partner zusammenführen</label><select class="form-select form-select-sm" name="target" required><option value="">Zielpartner auswählen</option><?php foreach($targets as $t): ?><option value="<?= e((string)$t['id'].':'.(string)$t['revision']) ?>"><?= e((string)$t['name']) ?></option><?php endforeach; ?></select><label class="form-check mt-2 mb-2"><input type="checkbox" class="form-check-input" name="confirm" value="yes" required><span class="form-check-label small">Ich bestätige: Dieser Name wird dauerhaft zum Alias des gewählten Ziels. Alte Fälle bleiben unverändert.</span></label><button class="btn btn-sm btn-outline-danger">Zusammenführen</button></form><?php endif; ?>
          </div>
        </details></td></tr>
      <?php endforeach; ?></tbody></table></div>
    </div></div>
    <div class="card"><div class="card-body"><h2 class="h6 fw-bold">Letzte Verwaltungsänderungen · Standort</h2><?php if (!$audit): ?><p class="text-muted mb-0">Noch keine Änderungen protokolliert.</p><?php else: ?><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Zeitpunkt</th><th>Benutzer</th><th>Aktion</th><th>Partner</th></tr></thead><tbody><?php foreach($audit as $a): ?><tr><td><?= e((string)$a['created_at']) ?></td><td><?= e((string)($a['actor_name']??('ID '.$a['actor_user_id']))) ?></td><td><?= e(['create'=>'Angelegt','import'=>'Importiert','rename'=>'Umbenannt','merge'=>'Zusammengeführt','enable'=>'Reaktiviert','disable'=>'Deaktiviert'][$a['operation']]??(string)$a['operation']) ?></td><td><?= e((string)($a['old_name']??'')) ?><?= $a['old_name']!==null && $a['old_name']!==$a['new_name']?' → ':'' ?><?= $a['old_name']!==$a['new_name']?e((string)$a['new_name']):'' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div></div>
    <?php endif; ?>
</div>
<?php require __DIR__.'/footer.php'; ?>
