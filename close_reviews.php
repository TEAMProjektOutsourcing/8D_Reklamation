<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/includes/8d_close_review.php';
require_login();
if (!can_edit()) { http_response_code(403);exit('Keine Berechtigung.'); }
$db=pdo();$actor=current_user();$actorId=(int)$actor['id'];$ready=qm8d_review_ready($db);$rows=[];
if ($ready) {
    // Nur aktuelle offene Anfragen. Nicht-Admins sehen eigene Einreichungen bzw. zugewiesene Prüfungen.
    $sql="SELECT r.*, c.claim_number,c.short_description,c.status AS claim_status,c.standort_id AS current_site,c.responsible_user_id,
        u.name AS reviewer_name,s.name AS submitter_name,l.name AS location_name
        FROM qm8d_close_reviews r JOIN claims c ON c.id=r.claim_id
        LEFT JOIN users u ON u.id=r.reviewer_user_id LEFT JOIN users s ON s.id=r.submitted_by LEFT JOIN standorte l ON l.id=c.standort_id
        WHERE r.state='pending' AND NOT EXISTS (SELECT 1 FROM qm8d_close_reviews newer WHERE newer.claim_id=r.claim_id AND newer.id>r.id)";
    $params=[];
    if (!is_admin()) { $sql.=' AND (r.reviewer_user_id=? OR r.submitted_by=?)';$params=[$actorId,$actorId]; }
    $q=$db->prepare($sql.' ORDER BY r.submitted_at ASC,r.id ASC');$q->execute($params);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (can_access_location_id((int)$row['current_site'])) $rows[]=$row;
    }
}
$mine=count(array_filter($rows,static fn($r)=>(int)$r['reviewer_user_id']===$actorId));
$sent=count(array_filter($rows,static fn($r)=>(int)$r['submitted_by']===$actorId));
require __DIR__.'/header.php';
?>
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div><div class="text-muted small">Qualität · Vier-Augen-Prinzip</div><h1 class="h3 fw-bold mb-1">Abschlussfreigaben</h1><p class="text-muted mb-0">Zur Prüfung eingereichte Reklamationen sind noch nicht endgültig abgeschlossen.</p></div>
        <?php if (is_admin()): ?><a href="close_review_admin.php" class="btn btn-outline-primary">Vorgesetzte konfigurieren</a><?php endif; ?>
    </div>
    <?php if (!$ready): ?><div class="alert alert-danger">Die SQL-Erweiterung 07a/07b ist noch nicht vollständig aktiv. Bitte Administration informieren.</div><?php else: ?>
    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-4"><div class="card card-body"><div class="small text-muted">Offen im Überblick</div><div class="h3 mb-0"><?= count($rows) ?></div></div></div>
        <div class="col-6 col-lg-4"><div class="card card-body"><div class="small text-muted">Von mir zu prüfen</div><div class="h3 mb-0"><?= $mine ?></div></div></div>
        <div class="col-6 col-lg-4"><div class="card card-body"><div class="small text-muted">Von mir eingereicht</div><div class="h3 mb-0"><?= $sent ?></div></div></div>
    </div>
    <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead class="table-light"><tr><th>Reklamation</th><th>Standort</th><th>Verantwortlich / eingereicht</th><th>Prüfer</th><th>E-Mail</th><th></th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td><strong><?= e((string)$r['claim_number']) ?></strong><div class="small text-muted"><?= e((string)$r['short_description']) ?></div></td>
                <td><?= e((string)($r['location_name']??'-')) ?></td>
                <td><?= e((string)($r['submitter_name']??'-')) ?><div class="small text-muted"><?= e((string)$r['submitted_at']) ?></div></td>
                <td><?= e((string)($r['reviewer_name']??'-')) ?><?php if ((int)$r['reviewer_user_id']===$actorId): ?><div><span class="badge bg-primary">Meine Prüfung</span></div><?php endif; ?></td>
                <td><?php if ($r['request_mail_state']==='sent'): ?><span class="badge bg-success">Übergeben</span><?php elseif ($r['request_mail_state']==='failed'): ?><span class="badge bg-danger">Fehlgeschlagen</span><?php else: ?><span class="badge bg-warning text-dark">Versand offen</span><?php endif; ?></td>
                <td><a class="btn btn-sm btn-outline-primary" href="claim_view.php?id=<?= (int)$r['claim_id'] ?>#abschlussfreigabe">Vorgang öffnen</a></td></tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="6" class="p-4 text-muted text-center">Keine offenen Freigabeanfragen in deinem Berechtigungsbereich.</td></tr><?php endif; ?>
        </tbody></table></div></div>
    <?php endif; ?>
</div>
<?php require __DIR__.'/footer.php'; ?>
