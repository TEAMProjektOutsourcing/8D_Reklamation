<?php /** Innerhalb eines multipart/form-data-Formulars einbinden. */ ?>
<div class="border rounded-3 bg-light p-3" data-original-mail>
    <div class="fw-bold mb-1">Original-E-Mail / Kundenmail hinterlegen</div>
    <div class="small text-muted mb-3">Mailtext in Outlook markieren und kopieren. Hier klicken und mit Strg + V einfügen. Alternativ die vollständige E-Mail als .msg oder .eml kopieren, hierher ziehen oder auswählen.</div>
    <label class="form-label" for="originalEmailText">Kopierter E-Mail-Text (optional)</label>
    <textarea id="originalEmailText" name="original_email_text" class="form-control" rows="7" placeholder="Hier klicken und die E-Mail mit Strg + V einfügen …" data-mail-text></textarea>
    <div class="mt-3">
        <label class="form-label" for="originalEmailFile">Originaldatei (optional · max. 8 MB)</label>
        <input id="originalEmailFile" name="original_email_file" type="file" class="form-control" accept=".msg,.eml" data-mail-file>
    </div>
    <div class="mt-2 d-flex flex-wrap gap-2 align-items-center">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-mail-clear>Ausgewählte Datei entfernen</button>
        <span class="small text-muted" role="status" aria-live="polite" data-mail-status>Keine Datei ausgewählt.</span>
    </div>
    <div class="form-text mt-2">Bei reinem Text werden Anhänge und Formatierungen nicht automatisch übernommen. Für die vollständige Mail inklusive enthaltenen Anhängen bitte die Originaldatei wählen. Die E-Mail bleibt beim Fall und wird nicht automatisch in den PDF-Bericht gedruckt.</div>
</div>
