<?php // Included only inside an existing multipart form. ?>
<div data-qm8d-document-upload class="border rounded-3 p-3 bg-light">
    <div tabindex="0" data-qm8d-document-drop class="border border-2 rounded-3 bg-white p-3 text-center" style="border-style:dashed!important;" aria-label="Bilder und Dokumente hier ablegen oder einfügen">
        <div class="fw-semibold">Bilder und Dokumente hinzufügen</div>
        <div class="small text-muted mb-2">Dateien hierher ziehen oder hier klicken und Bilder mit Strg + V einfügen.</div>
        <input type="file" name="claim_documents[]" multiple class="form-control" data-qm8d-document-input accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.docx,.xlsx,.txt,.eml,.msg" aria-label="Nachweise und Dokumente auswählen">
        <div class="form-text">Max. 6 Dateien · 8 MB je Datei · 24 MB insgesamt. PHP-Serverlimits können niedriger sein.</div>
    </div>
    <div data-qm8d-document-list class="small mt-2" aria-live="polite"></div>
    <div data-qm8d-document-error class="small text-danger mt-1" role="alert"></div>
</div>
