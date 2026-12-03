<?php
// Variables supplied by claim_view.php, after require_claim_access().
$qm8dCanChangeDocs = ($claimViewCanEdit ?? can_edit()) && !$claimViewIsClosed && $fileMetaEnabled && qm8d_doc_schema_ready();
$qm8dDocAssigned = count($files)-count($generalImageFiles)-count($generalOtherFiles);
?>
<div class="card mb-4 claimview-card claimview-reveal-target">
    <div class="card-header bg-white d-flex justify-content-between align-items-center gap-2">
        <span class="fw-bold claimview-section-title">Dokumentensammlung</span>
        <span class="badge bg-light text-dark border"><?= count($files) ?> Dateien</span>
    </div>
    <div class="card-body">
        <p class="small text-muted"><?= $qm8dDocAssigned ?> zugeordnet · <?= count($files)-$qm8dDocAssigned ?> ohne Zuordnung. Alle Dateien bleiben hier sichtbar.</p>
        <?php if (!$fileMetaEnabled && is_admin()): ?>
            <div class="alert alert-warning small">Bitte zuerst die <a href="run_photo_analytics_migration.php">vorhandene Fotodoku-Migration</a> ausführen.</div>
        <?php endif; ?>
        <?php if ($qm8dCanChangeDocs): ?>
        <form method="post" action="8d_document_update.php" enctype="multipart/form-data" class="mb-4">
            <?= csrf_field() ?>
            <input type="hidden" name="claim_id" value="<?= (int)$claim['id'] ?>">
            <input type="hidden" name="operation" value="upload">
            <?php require __DIR__.'/8d_document_fields.php'; ?>
            <label class="form-label mt-2">D-Schritt (optional)</label>
            <select name="step_key" class="form-select form-select-sm">
                <option value="">Nicht zugeordnet</option>
                <?php foreach ($steps as $docStep): ?>
                    <option value="<?= e($docStep['step_key']) ?>"><?= e($docStep['step_key'].' · '.$docStep['title']) ?></option>
                <?php endforeach; ?>
            </select>
            <label class="form-label mt-2">Kategorie</label>
            <select name="category" class="form-select form-select-sm">
                <?php foreach (file_category_options() as $key=>$label): ?>
                    <option value="<?= e($key) ?>" <?= $key==='other'?'selected':'' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <label class="form-label mt-2">Beschreibung (optional)</label>
            <textarea name="caption" maxlength="2000" class="form-control form-control-sm" rows="2"></textarea>
            <button type="submit" class="btn btn-outline-primary w-100 mt-3">Dateien hochladen</button>
        </form>
        <?php endif; ?>
        <?php foreach ($files as $docFile): ?>
        <div class="border rounded-3 p-2 mb-2">
            <?php if (is_image_mime($docFile['mime_type']??null)): ?>
                <a href="<?= e(qm8d_doc_url($docFile)) ?>" target="_blank" rel="noopener" class="d-block mb-2">
                    <img loading="lazy" src="<?= e(qm8d_doc_url($docFile)) ?>" class="img-fluid rounded" alt="<?= e($docFile['original_name']) ?>" style="width:100%;max-height:160px;object-fit:contain;background:#f8fafc;">
                </a>
            <?php endif; ?>
            <a href="<?= e(qm8d_doc_url($docFile)) ?>" target="_blank" rel="noopener" class="fw-bold small text-break"><?= e($docFile['original_name']) ?></a>
            <div class="d-flex flex-wrap gap-1 mt-1"><?= file_step_badge($docFile['step_key']??null) ?> <?= file_category_badge($docFile['category']??'other') ?></div>
            <?php if (!empty($docFile['caption'])): ?><div class="small mt-1"><?= nl2br(e((string)$docFile['caption'])) ?></div><?php endif; ?>
            <div class="small text-muted mt-1"><?= e($docFile['uploaded_by_name']??'-') ?> · <?= e(substr((string)$docFile['created_at'],0,16)) ?> · <?= number_format((int)$docFile['size_bytes']/1024,1,',','.') ?> KB</div>
            <?php if ($qm8dCanChangeDocs): ?>
            <form method="post" action="8d_document_update.php" class="mt-2">
                <?= csrf_field() ?>
                <input type="hidden" name="claim_id" value="<?= (int)$claim['id'] ?>">
                <input type="hidden" name="file_id" value="<?= (int)$docFile['id'] ?>">
                <input type="hidden" name="operation" value="assign">
                <label class="form-label small mb-1">D-Zuordnung ändern</label>
                <select name="step_key" class="form-select form-select-sm">
                    <option value="">Nicht zugeordnet</option>
                    <?php foreach ($steps as $docStep): ?>
                        <option value="<?= e($docStep['step_key']) ?>" <?= ($docFile['step_key']??'')===$docStep['step_key']?'selected':'' ?>><?= e($docStep['step_key'].' · '.$docStep['title']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-sm btn-outline-secondary w-100 mt-1">Zuordnung speichern</button>
            </form>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php if (!$files): ?><div class="text-muted small">Noch keine Dokumente vorhanden.</div><?php endif; ?>
    </div>
</div>
