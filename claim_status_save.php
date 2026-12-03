<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__.'/functions.php';
require_once __DIR__.'/claim_close_notify.php';
require_once __DIR__.'/claim_group_helper.php';
require_once __DIR__.'/includes/8d_close_review.php';
require_login();
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') { http_response_code(405);header('Allow: POST');exit; }
require_csrf();
if (!can_edit()) { http_response_code(403);exit('Keine Berechtigung.'); }
$id=(int)($_POST['claim_id']??0);
if ($id<=0) { flash('danger','Ungültige Reklamation.');redirect('claims.php'); }
require_claim_access($id);
$db=pdo();$actor=current_user();$actorId=(int)$actor['id'];
$mode=(string)($_POST['review_operation']??'');
$requested=(string)($_POST['status']??'');
$legacySubmit = $mode==='' && $requested==='closed';
if ($legacySubmit) $mode='submit'; // bestehender D8-Dialog, kein direkter Abschluss
$target='claim_view.php?id='.$id.'#abschlussfreigabe';
$reviewId=0;$notify=null;$closed=false;$message='';
try {
    qm8d_review_require_ready($db);
    $db->beginTransaction();
    $claim=qm8d_review_claim($db,$id,true);
    if (!$claim || !can_access_location_id(isset($claim['standort_id'])?(int)$claim['standort_id']:null)) throw new Qm8dReviewException('Keine Berechtigung für diesen Vorgang.');
    // Berechtigung und Aktivierung auch nach Erwerb der Sperre prüfen.
    $actor=qm8d_review_user($db,$actorId,true);
    if (!qm8d_review_edit_role($actor)) throw new Qm8dReviewException('Keine Bearbeitungsberechtigung.');
    $site=(int)($claim['standort_id']??0);$old=(string)$claim['status'];
    if ($actor['role']!=='admin' && !qm8d_review_user_at_site($db,$actor,$site,true)) throw new Qm8dReviewException('Keine aktuelle Standortberechtigung.');
    $review=qm8d_review_latest($db,$id,true);
    $pending=$review && $review['state']==='pending';
    if ($legacySubmit && $old==='closed') {
        $mode=''; // unveränderter Altstatus im Dropdown, kein erneuter Abschluss
    }
    if ($mode==='submit') {
        if (($_POST['close_source']??'')!=='d8') throw new Qm8dReviewException('Bitte den Abschlussdialog verwenden.');
        if (qm8d_review_is_terminal($old)) throw new Qm8dReviewException('Dieser Fall ist bereits beendet.');
        if (!qm8d_review_is_submitter($claim,$actor)) throw new Qm8dReviewException('Nur der eingetragene Fallverantwortliche kann zur Freigabe einreichen.');
        if ($pending) throw new Qm8dReviewException('Der Fall wartet bereits auf Freigabe.');
        if (!qm8d_review_email_valid($actor) || !qm8d_review_user_at_site($db,$actor,$site,true)) throw new Qm8dReviewException('Bitte eine gültige E-Mail-Adresse und Standortberechtigung des Verantwortlichen hinterlegen.');
        $reviewer=qm8d_review_configured_user($db,$site,true,$actorId);
        if (!qm8d_review_email_valid($reviewer) || !qm8d_review_user_at_site($db,$reviewer,$site,true)) throw new Qm8dReviewException('Kein unabhängiger, gültiger Hauptprüfer oder Stellvertreter für diesen Standort verfügbar. Bitte die Administration informieren.');
        if ((int)$reviewer['id']===$actorId) throw new Qm8dReviewException('Vier-Augen-Prinzip: Der Vorgesetzte darf nicht zugleich Fallverantwortlicher sein. Bitte eine andere Person hinterlegen.');
        qm8d_review_set_status($db,$id,'waiting');
        $claim=qm8d_review_claim($db,$id,true);
        $snapshot=qm8d_review_snapshot($db,$claim);qm8d_review_require_complete($snapshot);
        $db->prepare("INSERT INTO qm8d_close_reviews (claim_id,standort_id,submitted_by,reviewer_user_id,state,snapshot_hash) VALUES (?,?,?,?,'pending',?)")->execute([$id,$site,$actorId,(int)$reviewer['id'],$snapshot['hash']]);
        $reviewId=(int)$db->lastInsertId();
        log_history($id,'Zur Abschlussfreigabe eingereicht','Freigabe durch '.$reviewer['name'].' · Anfrage #'.$reviewId);
        $notify='request';$message='Bearbeitung abgeschlossen. Der Fall wartet auf Freigabe durch '.$reviewer['name'].'.';
    } elseif (in_array($mode,['approve','return','withdraw','retry_request','retry_decision'],true)) {
        if (!$review || (int)($_POST['review_id']??0)!==(int)$review['id']) throw new Qm8dReviewException('Die Freigabeanfrage ist nicht mehr aktuell. Bitte Seite neu laden.');
        $reviewId=(int)$review['id'];
        $isReviewer=qm8d_review_is_reviewer($claim,$review,$actor) && qm8d_review_user_at_site($db,$actor,$site,true);
        $isSubmitter=qm8d_review_is_submitter($claim,$actor);
        $isAdmin=$actor['role']==='admin';
        if ($mode==='approve') {
            if (!$pending || $old!=='waiting' || !$isReviewer) throw new Qm8dReviewException('Nur der zugewiesene Vorgesetzte darf diese offene Anfrage freigeben. Keine Selbstfreigabe.');
            $reason=qm8d_review_reason($_POST['reason']??'',false);
            $snapshot=qm8d_review_snapshot($db,$claim);qm8d_review_require_complete($snapshot);
            if (!qm8d_review_current_hash_ok($review,$snapshot)) throw new Qm8dReviewException('Der Vorgang wurde seit der Einreichung verändert. Bitte zurückgeben oder zurückziehen und erneut einreichen.');
            $db->prepare("UPDATE qm8d_close_reviews SET state='approved',decided_by=?,decided_at=NOW(),decision_note=? WHERE id=? AND state='pending'")->execute([$actorId,$reason?:null,$reviewId]);
            $q=$db->prepare('SELECT decided_at FROM qm8d_close_reviews WHERE id=?');$q->execute([$reviewId]);$at=$q->fetchColumn();
            $db->prepare("UPDATE claims SET status='closed',closed_by=?,closed_at=? WHERE id=?")->execute([$actorId,$at,$id]);
            log_history($id,'Fall abgeschlossen – Freigabe erteilt','Vier-Augen-Prinzip · Anfrage #'.$reviewId.($reason!==''?"\nBegründung: ".$reason:''));
            $closed=true;$message='Reklamation endgültig freigegeben und abgeschlossen.';
        } elseif ($mode==='return' || $mode==='withdraw') {
            if (!$pending || $old!=='waiting') throw new Qm8dReviewException('Es besteht keine offene Freigabeanfrage.');
            if ($mode==='return' && !$isReviewer) throw new Qm8dReviewException('Nur der zugewiesene Vorgesetzte darf zurückweisen.');
            if ($mode==='withdraw' && !$isSubmitter && !$isAdmin && (int)$review['submitted_by']!==$actorId) throw new Qm8dReviewException('Nur Verantwortlicher oder Administration darf zurückziehen.');
            $reason=qm8d_review_reason($_POST['reason']??'',true);
            $state=$mode==='return'?'returned':'withdrawn';
            $db->prepare("UPDATE qm8d_close_reviews SET state=?,decided_by=?,decided_at=NOW(),decision_note=?,decision_recipient_user_id=?,decision_mail_state='pending' WHERE id=? AND state='pending'")->execute([$state,$actorId,$reason,(int)($claim['responsible_user_id']?:$review['submitted_by']),$reviewId]);
            qm8d_review_set_status($db,$id,'in_progress');
            log_history($id,$mode==='return'?'Abschlussfreigabe zurückgewiesen':'Freigabeanfrage zurückgezogen',$reason.' · Anfrage #'.$reviewId);
            $notify='decision';$message='Reklamation zurück in Bearbeitung. Begründung gespeichert.';
        } elseif ($mode==='retry_request') {
            if (!$pending || $old!=='waiting' || (!$isSubmitter && !$isReviewer && !$isAdmin && (int)$review['submitted_by']!==$actorId)) throw new Qm8dReviewException('Keine Berechtigung zum erneuten Versand.');
            $notify='request';$message='Freigabeanfrage weiterhin offen.';
        } else {
            if (!in_array($review['state'],['returned','withdrawn'],true) || (!$isSubmitter && !$isAdmin && (int)$review['decided_by']!==$actorId && (int)$review['submitted_by']!==$actorId)) throw new Qm8dReviewException('Keine Berechtigung zum erneuten Versand.');
            $notify='decision';$message='Rückgabe bereits gespeichert.';
        }
    } elseif ($mode==='reopen') {
        if ($actor['role']!=='admin' || !qm8d_review_is_terminal($old)) throw new Qm8dReviewException('Nur die Administration darf abgeschlossene oder archivierte Fälle wieder öffnen.');
        $reason=qm8d_review_reason($_POST['reason']??'',true);
        if ($review && $review['state']==='approved' && !$review['reopened_at']) {
            $db->prepare('UPDATE qm8d_close_reviews SET reopened_at=NOW(),reopened_by=?,reopen_note=? WHERE id=?')->execute([$actorId,$reason,(int)$review['id']]);
        }
        qm8d_review_set_status($db,$id,'in_progress');
        log_history($id,'Fall wieder geöffnet',$reason.' · erneute Freigabe notwendig.');
        $message='Reklamation wieder geöffnet. Eine erneute Freigabe ist erforderlich.';
    } elseif ($mode==='') {
        if ($pending) throw new Qm8dReviewException('Während der Freigabeprüfung kann der Fallstatus nicht manuell geändert werden. Bitte Anfrage zurückziehen oder zurückweisen.');
        if (!in_array($requested,['new','in_progress','waiting','overdue','archived','rejected','closed'],true)) throw new Qm8dReviewException('Ungültiger Status.');
        if ($requested===$old) { $message='Fallstatus unverändert.'; }
        elseif ($requested==='archived') {
            if ($actor['role']!=='admin' || !in_array($old,['closed','rejected'],true)) throw new Qm8dReviewException('Archivierung nur durch Administration nach Abschluss bzw. bei historisch abgelehnten Fällen.');
            $db->prepare("UPDATE claims SET status='archived' WHERE id=?")->execute([$id]);
            log_history($id,'Fall archiviert',status_label($old).' → Archiviert');$message='Fall archiviert.';
        } elseif ($requested==='closed') throw new Qm8dReviewException('Endgültiger Abschluss nur über die Freigabe.');
        elseif ($requested==='rejected') throw new Qm8dReviewException('Fachliche Ablehnung über „Ist gerechtfertigt?“ dokumentieren. Endgültige Beendigung nur über die Abschlussfreigabe.');
        elseif (qm8d_review_is_terminal($old)) throw new Qm8dReviewException('Bitte die begründete Wiederöffnung durch die Administration verwenden.');
        else {
            qm8d_review_set_status($db,$id,$requested);
            log_history($id,'Fallstatus geändert',status_label($old).' → '.status_label($requested));$message='Fallstatus gespeichert.';
        }
    } else throw new Qm8dReviewException('Unbekannte Freigabeaktion.');
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    if (!($e instanceof Qm8dReviewException)) error_log('8D Abschlussfreigabe: '.$e->getMessage());
    flash('danger',$e instanceof Qm8dReviewException?$e->getMessage():'Die Aktion konnte nicht gespeichert werden. Bitte erneut versuchen oder Administration informieren.');
    redirect($target);
}
flash('success',$message);
if ($notify!==null) {
    $sent=qm8d_review_deliver($db,$id,$reviewId,$notify);
    flash($sent?'success':'warning',$sent?'Benachrichtigung wurde an den Mailserver übergeben.':'E-Mail nicht bestätigt. Vorgang gespeichert; Versandstatus prüfen und ggf. erneut senden.');
}
if ($closed) {
    // Bisherige Abschluss-Benachrichtigungen erst nach erfolgreicher Freigabe.
    try {
        $q=$db->prepare('SELECT c.*,r.name AS responsible_name,r.email AS responsible_email,u.name AS creator_name,u.email AS creator_email FROM claims c LEFT JOIN users r ON r.id=c.responsible_user_id LEFT JOIN users u ON u.id=c.created_by WHERE c.id=?');
        $q->execute([$id]);$fresh=$q->fetch(PDO::FETCH_ASSOC);
        $mail=claim_close_send_notifications($db,$fresh,$actor);
        log_history($id,'Abschluss-Benachrichtigung',(int)$mail['sent'].' an Mailserver übergeben, '.(int)$mail['failed'].' fehlgeschlagen.');
        if ((int)$mail['failed']>0 || (int)$mail['attempted']===0) flash('warning','Abschluss gespeichert. Nicht alle Abschluss-E-Mails konnten versendet werden.');
    } catch (Throwable $e) { error_log('8D Abschlussmail: '.$e->getMessage());flash('warning','Abschluss gespeichert. Abschluss-E-Mail fehlgeschlagen; Administration informieren.'); }
}
redirect($target);
