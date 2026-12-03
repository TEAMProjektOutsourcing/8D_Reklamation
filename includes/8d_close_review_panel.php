<?php
// Variables are populated by claim_view.php after its existing access check.
$qm8dState=(string)($qm8dReview['state']??'');
$qm8dMailLabels=['none'=>'Nicht erforderlich','pending'=>'Noch nicht bestätigt','sending'=>'Versand läuft / unbestätigt','sent'=>'An Mailserver übergeben','failed'=>'Versand fehlgeschlagen'];
$qm8dStateLabels=['pending'=>'Wartet auf Freigabe','approved'=>'Freigegeben','returned'=>'Zur Bearbeitung zurückgegeben','withdrawn'=>'Einreichung zurückgezogen'];
$qm8dMailClass=static fn(string $state): string => $state==='sent'?'bg-success':($state==='failed'?'bg-danger':'bg-warning text-dark');
$qm8dReviewFormFields=static function (string $operation) use ($id,$qm8dReview): void { ?>
    <?= csrf_field() ?>
    <input type="hidden" name="claim_id" value="<?= (int)$id ?>">
    <input type="hidden" name="review_operation" value="<?= e($operation) ?>">
    <?php if ($qm8dReview): ?><input type="hidden" name="review_id" value="<?= (int)$qm8dReview['id'] ?>"><?php endif; ?>
<?php };
?>
<div class="card claimview-card mb-3 no-print" id="abschlussfreigabe">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <strong class="claimview-section-title">Abschlussfreigabe · Vier-Augen-Prinzip</strong>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php if ($qm8dPending): ?><span class="badge bg-warning text-dark">Wartet auf Freigabe</span>
            <?php elseif ($qm8dFinal): ?><span class="badge bg-success">Endgültig freigegeben</span>
            <?php elseif (in_array($qm8dState,['returned','withdrawn'],true)): ?><span class="badge bg-light text-dark border"><?= e($qm8dStateLabels[$qm8dState]) ?></span>
            <?php elseif ($claimViewIsClosed): ?><span class="badge bg-secondary">Historischer Fallstatus</span>
            <?php else: ?><span class="badge bg-light text-dark border">Noch nicht eingereicht</span><?php endif; ?>
            <?php if (can_edit()): ?><a href="close_reviews.php" class="btn btn-sm btn-outline-secondary">Freigabeübersicht</a><?php endif; ?>
            <?php if (is_admin()): ?><a href="close_review_admin.php" class="btn btn-sm btn-outline-secondary">Konfiguration</a><?php endif; ?>
        </div>
    </div>
    <div class="card-body">
    <?php if (!$qm8dReviewReady): ?>
        <div class="alert alert-danger mb-0">Abschlussfreigabe noch nicht vollständig eingerichtet. Der direkte Abschluss ist gesperrt. Bitte Administration informieren (SQL 07a und 07b).</div>
    <?php else: ?>
        <?php if ($qm8dReview): ?>
        <div class="row g-2 mb-3">
            <div class="col-12 col-md-4"><div class="small text-muted">Eingereicht von</div><strong><?= e((string)($qm8dSubmittedUser['name']??('Benutzer #'.$qm8dReview['submitted_by']))) ?></strong><div class="small text-muted"><?= e((string)$qm8dReview['submitted_at']) ?></div></div>
            <div class="col-12 col-md-4"><div class="small text-muted">Zugewiesener Vorgesetzter</div><strong><?= e((string)($qm8dAssignedUser['name']??('Benutzer #'.$qm8dReview['reviewer_user_id']))) ?></strong></div>
            <div class="col-12 col-md-4"><div class="small text-muted">Einreichungs-E-Mail</div><span class="badge <?= e($qm8dMailClass((string)$qm8dReview['request_mail_state'])) ?>"><?= e($qm8dMailLabels[$qm8dReview['request_mail_state']]??'-') ?></span></div>
        </div>
        <?php if ($qm8dReview['decided_at']): ?>
            <div class="border rounded p-3 mb-3"><strong><?= e($qm8dStateLabels[$qm8dState]??$qm8dState) ?></strong> · <?= e((string)$qm8dReview['decided_at']) ?> · <?= e((string)($qm8dDecisionUser['name']??'-')) ?>
            <?php if (!empty($qm8dReview['decision_note'])): ?><div class="mt-1"><?= nl2br(e((string)$qm8dReview['decision_note'])) ?></div><?php endif; ?>
            <?php if (!empty($qm8dReview['reopened_at'])): ?><div class="mt-2 text-muted">Wieder geöffnet am <?= e((string)$qm8dReview['reopened_at']) ?> · <?= nl2br(e((string)$qm8dReview['reopen_note'])) ?>. Eine neue Freigabe ist erforderlich.</div><?php endif; ?>
            <?php if (in_array($qm8dState,['returned','withdrawn'],true)): ?><div class="mt-2 small">Rückgabe-E-Mail: <span class="badge <?= e($qm8dMailClass((string)$qm8dReview['decision_mail_state'])) ?>"><?= e($qm8dMailLabels[$qm8dReview['decision_mail_state']]??'-') ?></span></div><?php endif; ?></div>
        <?php endif; ?>
        <?php endif; ?>
        <?php if ($qm8dPending): ?>
            <p class="text-muted mb-2">Die Bearbeitung wurde zur abschließenden Kontrolle eingereicht. Der Fall ist noch nicht endgültig abgeschlossen. Änderungen an D-Schritten, Maßnahmen, Grunddaten oder Nachweisen erfordern eine erneute Einreichung.</p>
            <?php if ($qm8dCanReview): ?>
                <div class="alert alert-info py-2">Du bist als Prüfer zugewiesen. Bitte kontrolliere die vollständige Dokumentation und alle Maßnahmen. <a href="claim_report.php?id=<?= (int)$id ?>" target="_blank" rel="noopener" class="alert-link">Gesamtbericht öffnen</a>.</div>
                <div class="row g-3">
                    <div class="col-12 col-lg-6"><form method="post" action="claim_status_save.php" class="border rounded p-3 h-100">
                        <?php $qm8dReviewFormFields('approve'); ?>
                        <h3 class="h6 fw-bold">Freigeben und abschließen</h3>
                        <label class="form-label small" for="qm8dApproveNote">Kommentar (optional)</label><textarea class="form-control" id="qm8dApproveNote" name="reason" maxlength="2000" rows="2"></textarea>
                        <button class="btn btn-success mt-3" data-confirm="Reklamation vollständig geprüft und endgültig abschließen?">Endgültig freigeben</button>
                    </form></div>
                    <div class="col-12 col-lg-6"><form method="post" action="claim_status_save.php" class="border rounded p-3 h-100">
                        <?php $qm8dReviewFormFields('return'); ?>
                        <h3 class="h6 fw-bold">Zurückweisen</h3>
                        <label class="form-label small" for="qm8dReturnNote">Begründung *</label><textarea class="form-control" id="qm8dReturnNote" name="reason" maxlength="2000" rows="2" required></textarea>
                        <button class="btn btn-outline-danger mt-3">Zur Bearbeitung zurückgeben</button>
                    </form></div>
                </div>
            <?php endif; ?>
            <?php if ($qm8dCanWithdraw): ?>
                <form method="post" action="claim_status_save.php" class="mt-3 border rounded p-3">
                    <?php $qm8dReviewFormFields('withdraw'); ?><label for="qm8dWithdrawNote" class="form-label small">Einreichung zurückziehen – Begründung *</label>
                    <div class="d-flex flex-wrap gap-2"><input class="form-control flex-grow-1" style="width:auto;min-width:200px" id="qm8dWithdrawNote" name="reason" maxlength="2000" required placeholder="Warum ist eine neue Bearbeitung erforderlich?"><button class="btn btn-outline-secondary">Zurückziehen</button></div>
                </form>
            <?php endif; ?>
            <?php if ($qm8dCanRetryRequest && $qm8dReview['request_mail_state']!=='sent'): ?>
                <form method="post" action="claim_status_save.php" class="mt-3"><?php $qm8dReviewFormFields('retry_request'); ?><button class="btn btn-sm btn-outline-primary">Freigabe-E-Mail erneut senden</button></form>
            <?php endif; ?>
        <?php elseif ($claimViewIsClosed): ?>
            <p class="mb-0 text-muted"><?= $qm8dFinal?'Der Abschluss wurde dokumentiert. Fachliche Inhalte sind gegen Änderungen geschützt.':'Dieser Fall war bereits beendet bzw. archiviert. Bestehende Altfälle werden durch v1.6 nicht rückwirkend als freigegeben markiert.' ?></p>
            <?php if (is_admin()): ?>
                <form method="post" action="claim_status_save.php" class="mt-3 border rounded p-3">
                    <?php $qm8dReviewFormFields('reopen'); ?><label class="form-label small" for="qm8dReopenNote">Fall wieder öffnen – Begründung *</label>
                    <div class="d-flex flex-wrap gap-2"><input class="form-control flex-grow-1" style="min-width:200px;width:auto" id="qm8dReopenNote" name="reason" maxlength="2000" required><button class="btn btn-outline-secondary">Begründet wieder öffnen</button></div>
                </form>
            <?php endif; ?>
        <?php else: ?>
            <p class="text-muted mb-2">Nach Erledigung von D1–D8 und aller Maßnahmen reicht der Fallverantwortliche den Vorgang ein. Erst die Freigabe durch den zuständigen Vorgesetzten schließt die Reklamation endgültig ab.</p>
            <div class="small mb-2">Vorgesehener Vorgesetzter: <strong><?= e((string)($qm8dConfiguredUser['name']??'Nicht eingerichtet')) ?></strong><?php if (($qm8dConfiguredUser['review_assignment']??'')==='deputy'): ?> <span class="badge bg-info text-dark">Stellvertretung</span><?php endif; ?></div>
            <?php if ($qm8dCanRetryDecision && in_array($qm8dState,['returned','withdrawn'],true) && $qm8dReview['decision_mail_state']!=='sent'): ?>
                <form method="post" action="claim_status_save.php" class="mb-3"><?php $qm8dReviewFormFields('retry_decision'); ?><button class="btn btn-sm btn-outline-primary">Rückgabe-E-Mail erneut senden</button></form>
            <?php endif; ?>
            <?php if (!$qm8dConfigOk): ?><div class="alert alert-warning py-2 mb-2">Kein gültiger, vom Fallverantwortlichen unabhängiger Hauptprüfer oder Stellvertreter mit E-Mail-Adresse und Standortberechtigung verfügbar. Bitte Administration informieren.</div><?php endif; ?>
            <?php if ($qm8dCanSubmit): ?>
                <a class="btn btn-primary" href="claim_view.php?id=<?= (int)$id ?>&amp;close_dialog=1#abschlussfreigabe">Zur Freigabe einreichen</a>
                <div class="form-text">D1–D8 und alle Maßnahmen werden vor dem Einreichen serverseitig kontrolliert.</div>
            <?php elseif (!qm8d_review_is_submitter($claim,$claimViewUser??[])): ?>
                <div class="small text-muted">Nur der eingetragene Fallverantwortliche kann einreichen.</div>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
    </div>
</div>
