<?php
/** Erweiterte Stammdatenverwaltung – nur Admin. */
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {session_start();}
require_once __DIR__.'/functions.php';
require_once __DIR__.'/includes/8d_extension.php';
require_login();
if (!is_admin()) {http_response_code(403);exit('Zugriff verweigert.');}
$db = pdo();
$businessCodeReady = eightd_business_code_ready($db);
$error = '';
$success = '';
$permissionLocations = user_allowed_locations((int)current_user()['id']);

function admin_field(string $key, int $max=180): string {
    $raw=$_POST[$key]??'';
    if (!is_string($raw)) {throw new InvalidArgumentException('Ungültiges Feld '.$key);}
    $raw=trim($raw);
    if ($raw==='' || strlen($raw)>$max) {throw new InvalidArgumentException('Bitte '.$key.' korrekt ausfüllen.');}
    return $raw;
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    require_csrf();
    try {
        $action=(string)($_POST['action']??'');
        $id=(int)($_POST['id']??0);
        switch ($action) {
            case 'map_site':
                $siteId=(int)($_POST['site_id']??0);
                $locationId=(int)($_POST['standort_id']??0);
                $siteExists=$db->prepare('SELECT 1 FROM qm8d_site_units WHERE id=?'); $siteExists->execute([$siteId]);
                if (!$siteExists->fetchColumn() || $locationId<=0 || !in_array($locationId,array_map('intval',array_column($permissionLocations,'id')),true)) throw new InvalidArgumentException('Ungültige Standortzuordnung.');
                $db->beginTransaction();
                $check=$db->prepare('SELECT site_id FROM qm8d_site_location_map WHERE standort_id=? FOR UPDATE'); $check->execute([$locationId]);
                $other=$check->fetchColumn();
                if ($other && (int)$other!==$siteId) throw new InvalidArgumentException('Dieser Berechtigungsstandort ist bereits einem anderen Werk zugeordnet.');
                $db->prepare('DELETE FROM qm8d_site_location_map WHERE site_id=?')->execute([$siteId]);
                $db->prepare('INSERT INTO qm8d_site_location_map(site_id,standort_id) VALUES (?,?)')->execute([$siteId,$locationId]);
                $db->commit();
                break;
            case 'add_site':
                $name=admin_field('name');
                $code=admin_field('code',80);
                if (!preg_match('/^[a-z0-9_\-]+$/',$code)) {throw new InvalidArgumentException('Code nur klein a-z, 0-9, _ und -.');}
                $db->prepare('INSERT INTO qm8d_site_units(code,name) VALUES (?,?)')->execute([$code,$name]);
                // Neu angelegte Standorte erhalten die Alt-Kategorien als Startmenge.
                $newId=(int)$db->lastInsertId();
                $db->prepare('INSERT INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT ?,code,is_legacy FROM qm8d_error_categories')->execute([$newId]);
                break;
            case 'rename_site':
                $db->prepare('UPDATE qm8d_site_units SET name=? WHERE id=?')->execute([admin_field('name'),$id]);
                break;
            case 'toggle_site':
                $db->prepare('UPDATE qm8d_site_units SET active=NOT active WHERE id=?')->execute([$id]);
                break;
            case 'add_area':
                $siteId=(int)($_POST['site_id']??0);
                $name=admin_field('name');
                $code=admin_field('code',80);
                if (!preg_match('/^[a-z0-9_\-]+$/',$code)) {throw new InvalidArgumentException('Code nur klein a-z, 0-9, _ und -.');}
                if ($businessCodeReady) {
                    $businessCode = eightd_business_code_value($_POST['business_code'] ?? '');
                    $db->prepare('INSERT INTO qm8d_service_areas(site_id,code,name,business_code) VALUES (?,?,?,?)')->execute([$siteId,$code,$name,$businessCode]);
                } else {
                    $db->prepare('INSERT INTO qm8d_service_areas(site_id,code,name) VALUES (?,?,?)')->execute([$siteId,$code,$name]);
                }
                break;
            case 'rename_area':
                if ($businessCodeReady && array_key_exists('business_code',$_POST)) {
                    $businessCode = eightd_business_code_value($_POST['business_code']);
                    $db->prepare('UPDATE qm8d_service_areas SET name=?,business_code=? WHERE id=?')->execute([admin_field('name'),$businessCode,$id]);
                } else {
                    $db->prepare('UPDATE qm8d_service_areas SET name=? WHERE id=?')->execute([admin_field('name'),$id]);
                }
                break;
            case 'toggle_area':
                $db->prepare('UPDATE qm8d_service_areas SET active=NOT active WHERE id=?')->execute([$id]);
                break;
            case 'add_category':
                $code=admin_field('code',80);$name=admin_field('name');
                if(!preg_match('/^[a-z0-9_\-]+$/',$code)) throw new InvalidArgumentException('Ungültiger Kategoriecode.');
                $db->beginTransaction();
                $db->prepare('INSERT INTO qm8d_error_categories(code,name) VALUES(?,?)')->execute([$code,$name]);
                $db->prepare('INSERT INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,?,0 FROM qm8d_site_units')->execute([$code]);
                $db->commit();
                break;
            case 'add_pattern':
                $code=admin_field('code',80);$name=admin_field('name');$category=admin_field('category_code',80);
                if(!preg_match('/^[a-z0-9_\-]+$/',$code)) throw new InvalidArgumentException('Ungültiger Fehlerbildcode.');
                $db->prepare('INSERT INTO qm8d_error_patterns(code,category_code,name) VALUES(?,?,?)')->execute([$code,$category,$name]);
                break;
            case 'add_process':
            case 'add_cause':
                $table=$action==='add_process'?'qm8d_process_areas':'qm8d_root_cause_categories';
                $code=admin_field('code',80);$name=admin_field('name');
                if(!preg_match('/^[a-z0-9_\-]+$/',$code)) throw new InvalidArgumentException('Ungültiger Code.');
                $db->prepare('INSERT INTO '.$table.'(code,name) VALUES(?,?)')->execute([$code,$name]);
                break;
            case 'rename_category':
            case 'rename_pattern':
            case 'rename_process':
            case 'rename_cause':
                $tables=['rename_category'=>'qm8d_error_categories','rename_pattern'=>'qm8d_error_patterns','rename_process'=>'qm8d_process_areas','rename_cause'=>'qm8d_root_cause_categories'];
                $db->prepare('UPDATE '.$tables[$action].' SET name=? WHERE code=?')->execute([admin_field('name'),admin_field('code',80)]);
                break;
            case 'toggle_category':
            case 'toggle_pattern':
            case 'toggle_process':
            case 'toggle_cause':
                $tables=['toggle_category'=>'qm8d_error_categories','toggle_pattern'=>'qm8d_error_patterns','toggle_process'=>'qm8d_process_areas','toggle_cause'=>'qm8d_root_cause_categories'];
                $db->prepare('UPDATE '.$tables[$action].' SET active=NOT active WHERE code=?')->execute([admin_field('code',80)]);
                break;
            case 'site_categories':
                $siteId=(int)($_POST['site_id']??0);
                $siteExists=$db->prepare('SELECT 1 FROM qm8d_site_units WHERE id=?');$siteExists->execute([$siteId]);
                if (!$siteExists->fetchColumn()) {throw new InvalidArgumentException('Ungültiger Standort.');}
                $selected=is_array($_POST['category_codes']??null)?$_POST['category_codes']:[];
                $available=eightd_rows($db,'SELECT code FROM qm8d_error_categories WHERE active=1');
                $db->beginTransaction();
                $stmt=$db->prepare('INSERT INTO qm8d_site_category_config(site_id,category_code,enabled) VALUES(?,?,?) ON DUPLICATE KEY UPDATE enabled=VALUES(enabled)');
                foreach ($available as $c) {$stmt->execute([$siteId,$c['code'],in_array($c['code'],$selected,true)?1:0]);}
                $db->commit();
                break;
            default: throw new InvalidArgumentException('Unbekannte Aktion.');
        }
        $success='Änderungen gespeichert.';
    } catch (Throwable $ex) {
        if ($db->inTransaction()) $db->rollBack();
        $error = $ex instanceof InvalidArgumentException ? $ex->getMessage() : 'Änderung konnte nicht gespeichert werden (Eintrag evtl. schon vorhanden).';
    }
}
$sites=eightd_rows($db,'SELECT id,code,name,active FROM qm8d_site_units ORDER BY sort_order,name');
$locationMap=[]; foreach(eightd_site_location_map($db) as $r) $locationMap[(int)$r['site_id']]=(int)$r['standort_id'];
$areas=eightd_rows($db,'SELECT a.id,a.site_id,a.code,a.name,a.active,'.($businessCodeReady?'a.business_code':'NULL AS business_code').',s.name AS site_name FROM qm8d_service_areas a JOIN qm8d_site_units s ON s.id=a.site_id ORDER BY s.sort_order,s.name,a.id');
$cats=eightd_rows($db,'SELECT code,name FROM qm8d_error_categories WHERE active=1 ORDER BY sort_order,name');
$patterns=eightd_rows($db,'SELECT code,name,category_code,active FROM qm8d_error_patterns ORDER BY category_code,sort_order,name');
$processes=eightd_rows($db,'SELECT code,name,active FROM qm8d_process_areas ORDER BY sort_order,name');
$causes=eightd_rows($db,'SELECT code,name,active FROM qm8d_root_cause_categories ORDER BY sort_order,name');
$config=eightd_rows($db,'SELECT site_id,category_code FROM qm8d_site_category_config WHERE enabled=1');
$enabled=[];foreach($config as $r){$enabled[(int)$r['site_id']][$r['category_code']]=true;}
function x(string $v): string {return htmlspecialchars($v,ENT_QUOTES,'UTF-8');}
require __DIR__.'/header.php';
?>
<div class="card mb-3"><div class="card-body"><h1 class="h3">8D · Standorte, Bereiche und Fehlerkategorien</h1><p class="text-muted">Deaktivieren statt löschen: Historische Reklamationen bleiben auswertbar. Werke werden einmalig einem bestehenden Berechtigungsstandort zugeordnet. Bestehende Benutzerrechte und Fälle werden nicht verändert.</p>
<?php if($error): ?><div class="alert alert-danger"><?= x($error) ?></div><?php endif; ?>
<?php if($success): ?><div class="alert alert-success"><?= x($success) ?></div><?php endif; ?>
<?php if($businessCodeReady): ?>
<div class="border rounded p-3 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2"><div><h2 class="h5 mb-1">Betriebsnummern / Leistungsbereiche</h2><p class="small text-muted mb-0">Die Betriebsnummer ist eine fachliche Kennung. Sie darf für mehrere verschiedene Tätigkeiten verwendet werden.</p></div><a class="btn btn-primary" href="8d_business_import.php">Betriebsnummern übernehmen</a></div>
<?php else: ?><div class="alert alert-warning">Betriebsnummern noch nicht installiert. Bitte SQL-Migration 11 ausführen.</div><?php endif; ?>
<div class="border rounded p-3 mb-4"><h2 class="h5">Standort / Unternehmen · Berechtigungszuordnung</h2><p class="small text-muted">Nur eindeutig zugeordnete Werke erscheinen in der neuen Erfassung. Pro Werk genau ein Berechtigungsstandort und umgekehrt. Bei neuen Werken zuerst den Berechtigungsstandort in der bisherigen Standortverwaltung anlegen. Änderungen wirken nur auf neue Fälle; bestehende Fälle behalten ihre Zugriffsrechte.</p>
<?php foreach($sites as $s): ?><form method="post" class="row g-2 align-items-center mb-2"><?= csrf_field() ?><input type="hidden" name="action" value="map_site"><input type="hidden" name="site_id" value="<?= (int)$s['id'] ?>"><div class="col-md-4 fw-semibold"><?= x($s['name']) ?></div><div class="col-md-5"><select class="form-select" name="standort_id" required><option value="">Nicht zugeordnet / auswählen</option><?php foreach($permissionLocations as $loc): ?><option value="<?= (int)$loc['id'] ?>" <?= ($locationMap[(int)$s['id']]??0)===(int)$loc['id']?'selected':'' ?>><?= x((string)($loc['kuerzel']??'').' · '.(string)$loc['name']) ?></option><?php endforeach; ?></select></div><div class="col-md-3"><button class="btn btn-outline-primary">Zuordnen</button></div></form><?php endforeach; ?></div>
<div class="row g-3">
<div class="col-lg-6"><h2 class="h5">Werk hinzufügen</h2><form method="post" class="row g-2"><?=csrf_field()?><input type="hidden" name="action" value="add_site"><div class="col-sm-4"><input class="form-control" name="code" placeholder="code_klein" required></div><div class="col-sm-5"><input class="form-control" name="name" placeholder="Standortname" required></div><div class="col-sm-3"><button class="btn btn-primary w-100">Anlegen</button></div></form>
<h2 class="h5 mt-4">Standorte</h2>
<?php foreach($sites as $s): ?><div class="row g-2 align-items-center mb-2"><div class="col-8"><form method="post" class="d-flex gap-1"><?=csrf_field()?><input type="hidden" name="action" value="rename_site"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><input class="form-control" name="name" value="<?= x($s['name']) ?>" required><button class="btn btn-outline-primary btn-sm">Name</button></form></div><div class="col-4"><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="toggle_site"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm <?= $s['active']?'btn-outline-warning':'btn-outline-success' ?>"><?= $s['active']?'Deaktivieren':'Aktivieren' ?></button></form></div></div><?php endforeach; ?></div>
<div class="col-lg-6"><h2 class="h5">Leistungsbereich hinzufügen</h2><form method="post" class="row g-2"><?=csrf_field()?><input type="hidden" name="action" value="add_area"><div class="col-12"><select class="form-select" name="site_id" required><?php foreach($sites as $s): ?><option value="<?= (int)$s['id'] ?>"><?= x($s['name']) ?></option><?php endforeach; ?></select></div><div class="col-sm-4"><input name="code" class="form-control" placeholder="Technischer Code" required></div><?php if($businessCodeReady): ?><div class="col-sm-4"><input name="business_code" class="form-control" placeholder="1-077-0098" maxlength="20" aria-label="Betriebsnummer (optional)"></div><?php endif; ?><div class="col-sm-<?= $businessCodeReady?'4':'5' ?>"><input name="name" class="form-control" placeholder="Bereichsname" required></div><div class="col-12"><button class="btn btn-primary">Anlegen</button></div></form>
<h2 class="h5 mt-4">Leistungsbereiche</h2>
<?php foreach($areas as $a): ?><div class="row g-2 align-items-center mb-2"><div class="col-12"><small class="text-muted"><?= x($a['site_name']) ?> · <?= x($a['code']) ?></small></div><div class="col-8"><form method="post" class="d-flex flex-wrap gap-1"><?=csrf_field()?><input type="hidden" name="action" value="rename_area"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input class="form-control" name="name" value="<?=x($a['name'])?>" required aria-label="Leistungsbereich"><?php if($businessCodeReady): ?><input class="form-control" name="business_code" value="<?=x((string)$a['business_code'])?>" maxlength="20" placeholder="Betriebsnummer" aria-label="Betriebsnummer"><?php endif; ?><button class="btn btn-outline-primary btn-sm">Speichern</button></form></div><div class="col-4"><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="toggle_area"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn btn-sm <?= $a['active']?'btn-outline-warning':'btn-outline-success' ?>"><?= $a['active']?'Deaktivieren':'Aktivieren' ?></button></form></div></div><?php endforeach; ?></div>
</div></div></div>
<div class="card mb-4"><div class="card-body"><h2 class="h5">Fehlerkategorien je Werk freigeben</h2><p class="text-muted">Bei der Reklamationserfassung werden nur die hier freigegebenen Kategorien und dazu passenden Fehlerbilder gezeigt.</p>
<?php foreach($sites as $s): ?><details class="border rounded p-3 mb-2"><summary class="fw-bold"><?= x($s['name']) ?></summary><form method="post" class="mt-3"><?=csrf_field()?><input type="hidden" name="action" value="site_categories"><input type="hidden" name="site_id" value="<?= (int)$s['id'] ?>"><div class="row g-2"><?php foreach($cats as $c): ?><div class="col-md-4"><label class="form-check"><input type="checkbox" name="category_codes[]" class="form-check-input" value="<?= x($c['code']) ?>" <?= !empty($enabled[(int)$s['id']][$c['code']])?'checked':'' ?>> <span class="form-check-label"><?=x($c['name'])?></span></label></div><?php endforeach; ?></div><button class="btn btn-primary mt-3">Freigaben speichern</button></form></details><?php endforeach; ?>
</div></div>
<div class="card mb-4"><div class="card-body"><h2 class="h5">Fehlerkatalog verwalten</h2>
<p class="text-muted">Neue Codes sind dauerhaft. Zum Entfernen bestehender Auswahlwerte den Eintrag deaktivieren; niemals Codes ändern oder alte Daten löschen.</p>
<div class="row g-3">
  <div class="col-lg-6"><h3 class="h6">Neue Fehlerkategorie</h3><form method="post" class="d-flex gap-2 flex-wrap"><?=csrf_field()?><input type="hidden" name="action" value="add_category"><input class="form-control flex-grow-1" name="code" required placeholder="kurzer_code"><input class="form-control flex-grow-1" name="name" required placeholder="Kategoriebezeichnung"><button class="btn btn-outline-primary">Hinzufügen</button></form></div>
  <div class="col-lg-6"><h3 class="h6">Neues Fehlerbild</h3><form method="post" class="d-flex gap-2 flex-wrap"><?=csrf_field()?><input type="hidden" name="action" value="add_pattern"><select class="form-select" name="category_code" required><?php foreach($cats as $c): ?><option value="<?=x($c['code'])?>"><?=x($c['name'])?></option><?php endforeach; ?></select><input class="form-control" name="code" required placeholder="fehlerbild_code"><input class="form-control" name="name" required placeholder="Beschreibung"><button class="btn btn-outline-primary">Hinzufügen</button></form></div>
  <div class="col-lg-6"><h3 class="h6">Neuer Prozessbereich</h3><form method="post" class="d-flex gap-2 flex-wrap"><?=csrf_field()?><input type="hidden" name="action" value="add_process"><input class="form-control flex-grow-1" name="code" required placeholder="prozess_code"><input class="form-control flex-grow-1" name="name" required placeholder="Bezeichnung"><button class="btn btn-outline-primary">Hinzufügen</button></form></div>
  <div class="col-lg-6"><h3 class="h6">Neue Ursachen-Kategorie</h3><form method="post" class="d-flex gap-2 flex-wrap"><?=csrf_field()?><input type="hidden" name="action" value="add_cause"><input class="form-control flex-grow-1" name="code" required placeholder="ursache_code"><input class="form-control flex-grow-1" name="name" required placeholder="Bezeichnung"><button class="btn btn-outline-primary">Hinzufügen</button></form></div>
</div>
<details class="mt-3"><summary class="fw-bold">Vorhandene Fehlerbilder und Kategoriezuordnung</summary><div class="row g-2 mt-2">
<?php foreach($patterns as $pt): ?><div class="col-md-4"><small class="text-muted"><?= x($pt['category_code']) ?></small><form method="post" class="d-flex gap-1"><?=csrf_field()?><input type="hidden" name="action" value="rename_pattern"><input type="hidden" name="code" value="<?=x($pt['code'])?>"><input class="form-control form-control-sm" name="name" value="<?=x($pt['name'])?>"><button class="btn btn-outline-secondary btn-sm">OK</button></form><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="toggle_pattern"><input type="hidden" name="code" value="<?=x($pt['code'])?>"><button class="btn btn-link btn-sm"><?= $pt['active']?'Deaktivieren':'Aktivieren' ?></button></form></div><?php endforeach; ?>
</div></details>
</div></div>

<?php require __DIR__.'/footer.php'; ?>
