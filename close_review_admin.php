<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/includes/8d_close_review.php';
require_once __DIR__.'/claim_group_helper.php';
require_admin();
$db=pdo();
$ready=qm8d_review_ready($db);
$deputyReady=$ready && qm8d_review_deputy_ready();

function qm8d_admin_id($value): int {
    if ((!is_string($value) && !is_int($value)) || !preg_match('/^(0|[1-9][0-9]*)$/D',(string)$value) || filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])===false) {
        throw new Qm8dReviewException('Ungültige Benutzer- oder Standortauswahl.');
    }
    return (int)$value;
}
function qm8d_admin_config(array $row): array {
    $main=qm8d_admin_id($row['reviewer_user_id']??null);
    $deputy=qm8d_admin_id($row['deputy_user_id']??null);
    $active=qm8d_admin_id($row['deputy_active']??null);
    if ($active>1 || ($deputy>0 && (!$main || $main===$deputy)) || ($active && !$deputy)) {
        throw new Qm8dReviewException('Hauptprüfer und Stellvertreter müssen unterschiedliche Personen sein. Aktive Vertretung benötigt einen Stellvertreter.');
    }
    return ['reviewer_user_id'=>$main,'deputy_user_id'=>$deputy,'deputy_active'=>$active];
}
function qm8d_admin_store(PDO $db,int $site,array $config,string $siteName): void {
    if (!$db->inTransaction()) throw new LogicException('Speichern benötigt eine Transaktion.');
    $main=$config['reviewer_user_id'];$deputy=$config['deputy_user_id'];$active=$config['deputy_active'];
    foreach ([$main,$deputy] as $userId) {
        if (!$userId) continue;
        $user=qm8d_review_user($db,$userId,true);
        if (!qm8d_review_email_valid($user) || !qm8d_review_user_at_site($db,$user,$site,true)) {
            throw new Qm8dReviewException($siteName.': Bitte aktive, berechtigte Benutzer mit gültiger E-Mail-Adresse auswählen.');
        }
    }
    if (!$main) {
        $db->prepare('DELETE FROM qm8d_close_reviewers WHERE standort_id=?')->execute([$site]);
        return;
    }
    $db->prepare('INSERT INTO qm8d_close_reviewers (standort_id,reviewer_user_id,deputy_user_id,deputy_active,updated_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE reviewer_user_id=VALUES(reviewer_user_id),deputy_user_id=VALUES(deputy_user_id),deputy_active=VALUES(deputy_active),updated_by=VALUES(updated_by),updated_at=NOW()')->execute([$site,$main,$deputy?:null,$active,(int)current_user()['id']]);
}

if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
    require_csrf();
    try {
        qm8d_review_require_ready($db);
        if (!$deputyReady) throw new Qm8dReviewException('Bitte zuerst die SQL-Migration 08 installieren.');
        $op=$_POST['operation']??'';
        if (!is_string($op)) throw new Qm8dReviewException('Ungültige Aktion.');
        // Test ausschließlich an gespeicherte Zuordnung, ohne Reklamationsinhalte.
        if (preg_match('/^test:([1-9][0-9]*):(main|deputy)$/D',$op,$m)) {
            $site=qm8d_admin_id($m[1]);
            $q=$db->prepare('SELECT s.name AS location_name,r.reviewer_user_id,r.deputy_user_id FROM standorte s JOIN qm8d_close_reviewers r ON r.standort_id=s.id WHERE s.id=? AND s.aktiv=1');
            $q->execute([$site]);$config=$q->fetch(PDO::FETCH_ASSOC);
            $recipient=$config?qm8d_review_user($db,(int)($config[$m[2]==='main'?'reviewer_user_id':'deputy_user_id']??0)):null;
            if (!qm8d_review_email_valid($recipient) || !qm8d_review_user_at_site($db,$recipient,$site)) throw new Qm8dReviewException('Bitte zuerst eine gültige Zuordnung speichern.');
            $now=time();$last=(int)($_SESSION['qm8d_review_test_last']??0);
            if ($now-$last<30) throw new Qm8dReviewException('Bitte zwischen Test-E-Mails mindestens 30 Sekunden warten.');
            $_SESSION['qm8d_review_test_last']=$now;
            $subject='[8D] Test-E-Mail Abschlussfreigabe';
            $body="Hallo,\n\ndies ist eine Test-E-Mail aus der Administration des 8D-Reclaimers. Es wurde keine Reklamation eingereicht oder freigegeben.\n\nStandort: ".(string)$config['location_name']."\nRolle: ".($m[2]==='main'?'Hauptprüfer':'Stellvertreter')."\n\nFreigabeübersicht (Anmeldung erforderlich):\nhttps://www.reclaimer.tp-o.de/close_reviews.php\n";
            $ok=claim_group_send_mail((string)$recipient['email'],$subject,$body);
            flash($ok?'success':'warning',$ok?'Test-E-Mail an '.$recipient['name'].' wurde an den Mailserver übergeben.':'Test-E-Mail konnte nicht an den Mailserver übergeben werden.');
        } else {
            $db->beginTransaction();
            $siteNames=[];
            if (preg_match('/^save:([1-9][0-9]*)$/D',$op,$m)) {
                $site=qm8d_admin_id($m[1]);
                $q=$db->prepare('SELECT id,name FROM standorte WHERE id=? AND aktiv=1 FOR UPDATE');$q->execute([$site]);
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $s) $siteNames[(int)$s['id']]=(string)$s['name'];
                if (!$siteNames) throw new Qm8dReviewException('Dieser Standort ist nicht mehr aktiv.');
            } elseif (in_array($op,['save_all','apply_all'],true)) {
                foreach ($db->query('SELECT id,name FROM standorte WHERE aktiv=1 ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC) as $s) $siteNames[(int)$s['id']]=(string)$s['name'];
                if (!$siteNames) throw new Qm8dReviewException('Keine aktiven Standorte vorhanden.');
            } else throw new Qm8dReviewException('Unbekannte Aktion.');
            $changes=[];
            if ($op==='apply_all') {
                $main=qm8d_admin_id($_POST['bulk_reviewer_user_id']??null);
                if (!$main) throw new Qm8dReviewException('Bitte einen Hauptprüfer für alle Standorte auswählen.');
                $q=$db->prepare('SELECT deputy_user_id,deputy_active FROM qm8d_close_reviewers WHERE standort_id=? FOR UPDATE');
                foreach ($siteNames as $site=>$name) {
                    $q->execute([$site]);$old=$q->fetch(PDO::FETCH_ASSOC)?:[];
                    $row=['reviewer_user_id'=>$main,'deputy_user_id'=>(int)($old['deputy_user_id']??0),'deputy_active'=>(int)($old['deputy_active']??0)];
                    try {$changes[$site]=qm8d_admin_config($row);}catch(Qm8dReviewException $e){throw new Qm8dReviewException($name.': '.$e->getMessage());}
                }
            } else {
                $posted=$_POST['rows']??null;
                if (!is_array($posted)) throw new Qm8dReviewException('Konfiguration fehlt. Bitte Seite neu laden.');
                if ($op==='save_all' && (array_diff_key($siteNames,$posted) || array_diff_key($posted,$siteNames))) throw new Qm8dReviewException('Standortliste wurde geändert. Bitte Seite neu laden.');
                foreach ($siteNames as $site=>$name) {
                    if (!isset($posted[$site]) || !is_array($posted[$site])) throw new Qm8dReviewException($name.': Konfiguration fehlt.');
                    try {$changes[$site]=qm8d_admin_config($posted[$site]);}catch(Qm8dReviewException $e){throw new Qm8dReviewException($name.': '.$e->getMessage());}
                }
            }
            foreach ($changes as $site=>$config) qm8d_admin_store($db,$site,$config,$siteNames[$site]);
            $db->commit();
            flash('success',count($changes).' Standortzuordnung(en) gespeichert. Bereits eingereichte Fälle behalten ihren zugewiesenen Prüfer.');
        }
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        if (!($e instanceof Qm8dReviewException)) error_log('8D Freigabe-Administration: '.$e->getMessage());
        flash('danger',$e instanceof Qm8dReviewException?$e->getMessage():'Aktion fehlgeschlagen. Es wurden keine unvollständigen Standortzuordnungen gespeichert.');
    }
    redirect('close_review_admin.php');
}

$rows=[];$common=null;
if ($ready && $deputyReady) {
    $locations=get_locations(true);
    $users=$db->query("SELECT id,name,email,role,active FROM users WHERE active=1 AND role IN ('admin','quality','employee') ORDER BY name,id")->fetchAll(PDO::FETCH_ASSOC);
    $members=$db->query('SELECT user_id,standort_id FROM user_standorte')->fetchAll(PDO::FETCH_ASSOC);
    $siteMembers=[];foreach ($members as $m) $siteMembers[(int)$m['standort_id']][(int)$m['user_id']]=true;
    $map=[];foreach ($db->query('SELECT standort_id,reviewer_user_id,deputy_user_id,deputy_active FROM qm8d_close_reviewers')->fetchAll(PDO::FETCH_ASSOC) as $c) $map[(int)$c['standort_id']]=$c;
    foreach ($locations as $loc) {
        $site=(int)$loc['id'];$config=$map[$site]??[];
        $candidates=[];
        foreach ($users as $u) if (qm8d_review_email_valid($u)&&($u['role']==='admin'||isset($siteMembers[$site][(int)$u['id']]))) $candidates[(int)$u['id']]=$u;
        $common=$common===null?$candidates:array_intersect_key($common,$candidates);
        $main=(int)($config['reviewer_user_id']??0);$deputy=(int)($config['deputy_user_id']??0);$active=(int)($config['deputy_active']??0)===1;
        $valid=isset($candidates[$main])&&(!$deputy||($main!==$deputy&&isset($candidates[$deputy])))&&(!$active||$deputy>0);
        $rows[]=['loc'=>$loc,'main'=>$main,'deputy'=>$deputy,'active'=>$active,'candidates'=>$candidates,'valid'=>$valid];
    }
}
function qm8d_admin_options(array $candidates,int $assigned): void { ?>
    <option value="0">Nicht zugewiesen</option>
    <?php if ($assigned && !isset($candidates[$assigned])): ?><option value="<?= $assigned ?>" selected>Ungültige bisherige Zuweisung (ID <?= $assigned ?>)</option><?php endif; ?>
    <?php foreach ($candidates as $candidate): ?><option value="<?= (int)$candidate['id'] ?>" <?= (int)$candidate['id']===$assigned?'selected':'' ?>><?= e((string)$candidate['name'].' · '.(string)$candidate['email']) ?></option><?php endforeach; ?>
<?php }
function qm8d_admin_person(array $candidates,int $id): void {
    if (!$id) { ?><span class="text-muted">Nicht zugewiesen</span><?php return; }
    $u=$candidates[$id]??null;
    if (!$u) { ?><span class="text-danger">Ungültige Zuweisung (ID <?= $id ?>)</span><?php return; }
    ?><strong><?= e((string)$u['name']) ?></strong><div class="small text-muted text-break"><?= e((string)$u['email']) ?></div><?php
}
require __DIR__.'/header.php';
?>
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div><div class="text-muted small">Administration · 8D v1.6.1</div><h1 class="h3 fw-bold mb-1">Abschlussfreigabe je Standort</h1><p class="text-muted mb-0">Hauptprüfer und Stellvertretung für das Vier-Augen-Prinzip.</p></div>
        <a href="close_reviews.php" class="btn btn-outline-secondary">Offene Freigaben</a>
    </div>
    <?php if (!$ready): ?>
        <div class="alert alert-danger">Abschlussfreigabe noch nicht vollständig installiert. Bitte SQL 07a und 07b, InnoDB und Triggerrechte prüfen.</div>
    <?php elseif (!$deputyReady): ?>
        <div class="alert alert-warning">Bitte SQL 08 (Stellvertretung) ausführen. Bestehende Hauptprüfer bleiben bis dahin unverändert.</div>
    <?php else: ?>
        <div class="alert alert-light border">Der Hauptprüfer wird für neue Einreichungen bevorzugt. Ist er selbst Fallverantwortlicher oder nicht mehr berechtigt, wird ein gültiger Stellvertreter gewählt. Bei aktiver Vertretung (z. B. Urlaub) wird ausschließlich der Stellvertreter verwendet. Offene Anfragen behalten ihren zugewiesenen Prüfer; bei Bedarf begründet zurückziehen und erneut einreichen.</div>
        <div class="card mb-3"><div class="card-body">
            <h2 class="h6 fw-bold">Hauptprüfer zentral zuweisen</h2>
            <form method="post" class="d-flex flex-wrap align-items-end gap-2">
                <?= csrf_field() ?>
                <div class="flex-grow-1"><label class="form-label small" for="bulkReviewer">Benutzer mit Berechtigung für alle aktiven Standorte</label>
                <select id="bulkReviewer" name="bulk_reviewer_user_id" class="form-select" required><option value="">Bitte auswählen</option><?php foreach ($common??[] as $u): ?><option value="<?= (int)$u['id'] ?>"><?= e((string)$u['name'].' · '.(string)$u['email']) ?></option><?php endforeach; ?></select></div>
                <button class="btn btn-primary" name="operation" value="apply_all" <?= !$common?'disabled':'' ?>>Für alle Standorte übernehmen</button>
            </form>
            <div class="form-text">Speichert den Hauptprüfer sofort für alle aktiven Standorte. Bereits gespeicherte Stellvertreter und deren Aktivierung bleiben erhalten. Bei einem Konflikt wird nichts geändert.</div>
        </div></div>
        <form method="post">
            <?= csrf_field() ?>
            <div class="card"><div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2"><strong>Standortkonfiguration (<?= count($rows) ?>)</strong><button class="btn btn-primary" name="operation" value="save_all" <?= !$rows?'disabled':'' ?>>Alle Änderungen speichern</button></div>
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead class="table-light"><tr><th>Standort</th><th>Aktuell gespeichert</th><th>Hauptprüfer</th><th>Stellvertreter</th><th>Aktionen</th></tr></thead><tbody>
                <?php foreach ($rows as $row): $loc=$row['loc'];$site=(int)$loc['id'];$main=$row['main'];$deputy=$row['deputy'];$candidates=$row['candidates']; ?>
                    <tr>
                        <td><strong><?= e((string)$loc['name']) ?></strong><div class="small text-muted"><?= e((string)($loc['kuerzel']??'')) ?></div></td>
                        <td style="min-width:220px"><div class="small text-muted">Hauptprüfer</div><?php qm8d_admin_person($candidates,$main); ?>
                            <div class="small text-muted mt-2">Stellvertretung</div><?php qm8d_admin_person($candidates,$deputy); ?>
                            <div class="mt-2"><?php if ($row['valid']): ?><span class="badge bg-success">Konfiguriert</span><?php elseif ($main||$deputy||$row['active']): ?><span class="badge bg-danger">Zuweisung prüfen</span><?php else: ?><span class="badge bg-warning text-dark">Nicht eingerichtet</span><?php endif; ?><?php if ($row['active']): ?> <span class="badge bg-info text-dark">Vertretung aktiv</span><?php endif; ?></div>
                        </td>
                        <td style="min-width:210px"><select name="rows[<?= $site ?>][reviewer_user_id]" class="form-select" aria-label="Hauptprüfer für <?= e((string)$loc['name']) ?>"><?php qm8d_admin_options($candidates,$main); ?></select></td>
                        <td style="min-width:210px"><select name="rows[<?= $site ?>][deputy_user_id]" class="form-select" aria-label="Stellvertreter für <?= e((string)$loc['name']) ?>"><?php qm8d_admin_options($candidates,$deputy); ?></select>
                            <select class="form-select form-select-sm mt-2" name="rows[<?= $site ?>][deputy_active]" aria-label="Vertretungsmodus für <?= e((string)$loc['name']) ?>"><option value="0" <?= !$row['active']?'selected':'' ?>>Automatische Vertretung bei Bedarf</option><option value="1" <?= $row['active']?'selected':'' ?>>Vertretung aktiv (Abwesenheit)</option></select>
                        </td>
                        <td style="min-width:185px"><div class="d-grid gap-2">
                            <button class="btn btn-sm btn-primary" name="operation" value="save:<?= $site ?>">Speichern</button>
                            <button class="btn btn-sm btn-outline-secondary" name="operation" value="test:<?= $site ?>:main" <?= !isset($candidates[$main])?'disabled':'' ?>>Test-E-Mail Hauptprüfer</button>
                            <button class="btn btn-sm btn-outline-secondary" name="operation" value="test:<?= $site ?>:deputy" <?= !isset($candidates[$deputy])?'disabled':'' ?>>Test-E-Mail Stellvertreter</button>
                        </div><div class="form-text">Test an gespeicherte Adresse.</div></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?><tr><td colspan="5" class="text-muted p-3">Keine aktiven Standorte vorhanden.</td></tr><?php endif; ?>
                </tbody></table></div>
                <?php if ($rows): ?><div class="card-footer bg-white text-end"><button class="btn btn-primary" name="operation" value="save_all">Alle Änderungen speichern</button></div><?php endif; ?>
            </div>
        </form>
    <?php endif; ?>
</div>
<?php require __DIR__.'/footer.php'; ?>
