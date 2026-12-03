<?php
/** Nur nach der bestehenden Fall-Zugriffsprüfung einbinden. */
require_once __DIR__ . '/8d_email_helper.php';
$eightdMailRows=[];
$eightdMailReady=eightd_mail_ready($db);
if ($eightdMailReady) {
    try {
        $eightdMailStmt=$db->prepare('SELECT id,mail_text,file_name,file_size,created_at FROM qm8d_claim_emails WHERE claim_id=? ORDER BY id DESC');
        $eightdMailStmt->execute([(int)$id]);
        $eightdMailRows=$eightdMailStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(Throwable $e) {
        $eightdMailReady=false;
        error_log('8D E-Mail-Liste: '.$e->getMessage());
    }
}
?>
<div class="card mb-4" id="eightdOriginalEmails">
    <div class="card-header bg-white fw-bold">Original-E-Mails / Kundenkorrespondenz <span class="badge bg-light text-dark"><?= count($eightdMailRows) ?></span></div>
    <div class="card-body">
    <?php if (!$eightdMailReady): ?>
        <p class="text-muted small mb-0">E-Mail-Ablage nicht verfügbar. <?= is_admin()?'Bitte sql/05_8d_original_email.sql und Datenbankzugriff prüfen.':'Bitte Administration informieren.' ?></p>
    <?php else: ?>
        <?php if (!$eightdMailRows): ?><p class="text-muted">Noch keine Original-E-Mail hinterlegt.</p><?php endif; ?>
        <?php foreach ($eightdMailRows as $eightdMail): ?>
        <details class="border rounded-3 p-3 mb-2">
            <summary class="fw-semibold">E-Mail · <?= e((string)$eightdMail['created_at']) ?><?= $eightdMail['file_name']!==null?' · '.e((string)$eightdMail['file_name']):' · Kopierter Text' ?></summary>
            <?php if ($eightdMail['mail_text']!==null): ?><pre class="mt-3 mb-2 p-3 bg-light rounded-3" style="white-space:pre-wrap;overflow-wrap:anywhere;max-height:420px;overflow:auto;font:inherit"><?= e((string)$eightdMail['mail_text']) ?></pre><?php endif; ?>
            <?php if ($eightdMail['file_name']!==null): ?><a class="btn btn-sm btn-outline-primary mt-2" href="8d_claim_email_download.php?claim_id=<?= (int)$id ?>&amp;email_id=<?= (int)$eightdMail['id'] ?>">Originaldatei öffnen / speichern (<?= number_format((int)$eightdMail['file_size']/1024,1,',','.') ?> KB)</a><?php endif; ?>
        </details>
        <?php endforeach; ?>
        <?php if (($claimViewCanEdit ?? can_edit())): ?>
        <details class="mt-3 no-print">
            <summary class="fw-semibold text-primary">Weitere E-Mail hinzufügen</summary>
            <form method="post" action="8d_claim_email_add.php" enctype="multipart/form-data" class="mt-3">
                <?= csrf_field() ?>
                <input type="hidden" name="claim_id" value="<?= (int)$id ?>">
                <?php require __DIR__ . '/8d_email_fields.php'; ?>
                <button class="btn btn-primary mt-3" type="submit">E-Mail speichern</button>
            </form>
        </details>
        <script defer src="assets/8d-email-paste.js?v=20261202-13"></script>
        <?php endif; ?>
    <?php endif; ?>
    </div>
</div>
