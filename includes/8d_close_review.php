<?php
declare(strict_types=1);

/** Abschlussfreigabe v1.6. Alle Zustandswechsel werden auf der claims-Zeile serialisiert. */
const QM8D_REVIEW_PROTECTED_TABLES = [
    'claim_steps' => 'qm8dcr_steps',
    'claim_actions' => 'qm8dcr_actions',
    'claim_files' => 'qm8dcr_files',
    'qm8d_claim_details' => 'qm8dcr_details',
    'qm8d_claim_emails' => 'qm8dcr_emails',
    'claim_group_assignments' => 'qm8dcr_groups',
];

final class Qm8dReviewException extends RuntimeException {}

function qm8d_review_guard_names(): array {
    $names = ['qm8dcr_claims_bu', 'qm8dcr_claims_bi'];
    foreach (QM8D_REVIEW_PROTECTED_TABLES as $prefix) {
        foreach (['bi','bu','bd'] as $suffix) $names[] = $prefix . '_' . $suffix;
    }
    return $names;
}

function qm8d_review_ready(PDO $db): bool {
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        if (!locations_enabled()) return $ready = false;
        foreach (['closed_by','closed_at','standort_id','responsible_user_id'] as $col) {
            if (!db_column_exists('claims', $col)) return $ready = false;
        }
        $tables = array_merge(['claims','qm8d_close_reviewers','qm8d_close_reviews','claim_history','users','standorte','user_standorte'], array_keys(QM8D_REVIEW_PROTECTED_TABLES));
        $marks = implode(',', array_fill(0, count($tables), '?'));
        $q = $db->prepare("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($marks)");
        $q->execute($tables); $found = $q->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($tables as $t) if (strcasecmp((string)($found[$t] ?? ''), 'InnoDB') !== 0) return $ready = false;
        $q = $db->query('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()');
        return $ready = !array_diff(qm8d_review_guard_names(), $q->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) { error_log('8D Abschluss Schema: '.$e->getMessage()); return $ready = false; }
}

function qm8d_review_require_ready(PDO $db): void {
    if (!qm8d_review_ready($db)) throw new Qm8dReviewException('Die Abschlussfreigabe ist noch nicht vollständig installiert (SQL 07a und 07b / InnoDB / Triggerrechte prüfen).');
}

function qm8d_review_latest(PDO $db, int $claimId, bool $lock = false): ?array {
    $q = $db->prepare('SELECT * FROM qm8d_close_reviews WHERE claim_id=? ORDER BY id DESC LIMIT 1'.($lock?' FOR UPDATE':''));
    $q->execute([$claimId]); return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

function qm8d_review_claim(PDO $db, int $claimId, bool $lock = false): ?array {
    $q=$db->prepare('SELECT * FROM claims WHERE id=?'.($lock?' FOR UPDATE':''));
    $q->execute([$claimId]); return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

function qm8d_review_user(PDO $db, int $id, bool $lock=false): ?array {
    if ($id <= 0) return null;
    $q=$db->prepare('SELECT id,name,email,role,active FROM users WHERE id=?'.($lock?' FOR UPDATE':''));
    $q->execute([$id]); return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

function qm8d_review_edit_role(?array $user): bool {
    return $user && (int)($user['active']??0)===1 && in_array((string)($user['role']??''), ['admin','quality','employee'], true);
}

function qm8d_review_email_valid(?array $user): bool {
    $email=(string)($user['email']??'');
    return $user && (int)($user['active']??0)===1 && !preg_match('/[\r\n]/',$email) && (bool)filter_var($email,FILTER_VALIDATE_EMAIL);
}

/** Gilt für den Empfänger, nicht nur für den aktuell angemeldeten Benutzer. */
function qm8d_review_user_at_site(PDO $db, ?array $user, int $site, bool $lock=false): bool {
    if (!qm8d_review_edit_role($user) || $site<=0) return false;
    $q=$db->prepare('SELECT aktiv FROM standorte WHERE id=?'.($lock?' FOR UPDATE':''));
    $q->execute([$site]); if ((int)$q->fetchColumn()!==1) return false;
    if ($user['role']==='admin') return true;
    $q=$db->prepare('SELECT standort_id FROM user_standorte WHERE user_id=? AND standort_id=? LIMIT 1'.($lock?' FOR UPDATE':''));
    $q->execute([(int)$user['id'],$site]); return (bool)$q->fetchColumn();
}

/** v1.6.1 – die bestehende Zuordnung bleibt der Hauptprüfer. */
function qm8d_review_deputy_ready(): bool {
    return db_column_exists('qm8d_close_reviewers','deputy_user_id')
        && db_column_exists('qm8d_close_reviewers','deputy_active');
}

/** Explizite Vertretung bei Abwesenheit; sonst Hauptprüfer vor Ersatz. */
function qm8d_review_candidate_ids(array $config,int $responsibleId): array {
    $main=(int)($config['reviewer_user_id']??0);
    $deputy=(int)($config['deputy_user_id']??0);
    $ids=(int)($config['deputy_active']??0)===1 ? [$deputy] : [$main,$deputy];
    return array_values(array_unique(array_filter($ids,static fn(int $id): bool => $id>0 && $id!==$responsibleId)));
}

function qm8d_review_configured_user(PDO $db,int $site,bool $lock=false,int $responsibleId=0): ?array {
    if ($site<=0) return null;
    $cols=qm8d_review_deputy_ready()?'reviewer_user_id,deputy_user_id,deputy_active':'reviewer_user_id';
    $q=$db->prepare('SELECT '.$cols.' FROM qm8d_close_reviewers WHERE standort_id=?'.($lock?' FOR UPDATE':''));
    $q->execute([$site]); $config=$q->fetch(PDO::FETCH_ASSOC);
    if (!$config) return null;
    foreach (qm8d_review_candidate_ids($config,$responsibleId) as $id) {
        $user=qm8d_review_user($db,$id,$lock);
        if (!qm8d_review_email_valid($user) || !qm8d_review_user_at_site($db,$user,$site,$lock)) continue;
        $user['review_assignment']=$id===(int)($config['reviewer_user_id']??0)?'main':'deputy';
        return $user;
    }
    return null;
}

function qm8d_review_is_terminal(string $status): bool {
    return in_array($status,['closed','rejected','archived'],true);
}

function qm8d_review_is_submitter(array $claim, array $actor): bool {
    return qm8d_review_edit_role($actor) && (int)($claim['responsible_user_id']??0)>0 && (int)$claim['responsible_user_id']===(int)$actor['id'];
}

function qm8d_review_is_reviewer(array $claim, ?array $review, array $actor): bool {
    return qm8d_review_edit_role($actor) && $review && $review['state']==='pending'
        && (int)$review['reviewer_user_id']===(int)$actor['id']
        && (int)$review['submitted_by']!==(int)$actor['id']
        && (int)($claim['responsible_user_id']??0)!==(int)$actor['id']
        && (int)($claim['standort_id']??0)===(int)$review['standort_id'];
}

function qm8d_review_reason($raw, bool $required): string {
    if (!is_string($raw)) throw new Qm8dReviewException('Ungültige Begründung.');
    $reason=trim($raw);
    if (($required && $reason==='') || strlen($reason)>8000 || !preg_match('//u',$reason)) {
        throw new Qm8dReviewException('Bitte eine gültige Begründung eingeben (max. 8.000 UTF-8-Bytes).');
    }
    return $reason;
}

function qm8d_review_blockers(array $steps,array $actions): array {
    $counts=[]; $bad=[];
    foreach ($steps as $row) {
        $key=(string)($row['step_key']??'');
        $counts[$key]=($counts[$key]??0)+1;
        if (($row['status']??'')!=='done') $bad[]=$key?:'unbekannter D-Schritt';
    }
    for ($i=1;$i<=8;$i++) { $key='D'.$i; if (($counts[$key]??0)!==1) $bad[]=$key.' fehlt oder ist doppelt'; }
    $messages=[];
    if ($bad) $messages[]='D1–D8 müssen vollständig erledigt sein: '.implode(', ',array_unique($bad)).'.';
    $open=0;
    foreach ($actions as $a) if (!in_array((string)($a['status']??''),['done','cancelled'],true)) $open++;
    if ($open) $messages[]=$open.' nicht abgeschlossene Maßnahme(n).';
    return $messages;
}

/** Stabiler Fingerabdruck; keine E-Mail-Binärdateien im PHP-Speicher. */
function qm8d_review_hash_rows($ctx,string $name,array $rows): void {
    hash_update($ctx,serialize($name));
    foreach ($rows as $row) {
        ksort($row);
        foreach ($row as &$v) if ($v!==null) $v=(string)$v;
        unset($v);
        hash_update($ctx,serialize($row));
    }
    hash_update($ctx,serialize(count($rows)));
}

function qm8d_review_snapshot(PDO $db,array $claim): array {
    if (!$db->inTransaction()) throw new LogicException('Abschlussprüfung benötigt eine Transaktion.');
    $id=(int)$claim['id'];
    $ctx=hash_init('sha256');
    // Status und Schließdaten werden vom Freigabeprozess selbst gesetzt.
    unset($claim['status'],$claim['closed_by'],$claim['closed_at'],$claim['updated_at']);
    qm8d_review_hash_rows($ctx,'claims',[$claim]);
    $steps=[];$actions=[];
    $queries=[
        'claim_steps'=>'SELECT * FROM claim_steps WHERE claim_id=? ORDER BY step_key FOR UPDATE',
        'claim_actions'=>'SELECT * FROM claim_actions WHERE claim_id=? ORDER BY id FOR UPDATE',
        'claim_files'=>'SELECT * FROM claim_files WHERE claim_id=? ORDER BY id FOR UPDATE',
        'qm8d_claim_details'=>'SELECT * FROM qm8d_claim_details WHERE claim_id=? FOR UPDATE',
        'qm8d_claim_emails'=>'SELECT id,claim_id,SHA2(mail_text,256) AS text_hash,file_name,file_size,SHA2(file_content,256) AS file_hash,created_by,created_at FROM qm8d_claim_emails WHERE claim_id=? ORDER BY id FOR UPDATE',
        'claim_group_assignments'=>'SELECT * FROM claim_group_assignments WHERE claim_id=? ORDER BY group_id FOR UPDATE',
    ];
    foreach ($queries as $name=>$sql) {
        $q=$db->prepare($sql);$q->execute([$id]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if ($name==='claim_steps') $steps=$rows;
        if ($name==='claim_actions') $actions=$rows;
        qm8d_review_hash_rows($ctx,$name,$rows);
    }
    return ['hash'=>hash_final($ctx),'blockers'=>qm8d_review_blockers($steps,$actions)];
}

function qm8d_review_require_complete(array $snapshot): void {
    if ($snapshot['blockers']) throw new Qm8dReviewException(implode(' ',$snapshot['blockers']));
}

function qm8d_review_current_hash_ok(array $review,array $snapshot): bool {
    return !$snapshot['blockers'] && hash_equals((string)$review['snapshot_hash'],(string)$snapshot['hash']);
}

function qm8d_review_set_status(PDO $db,int $id,string $status): void {
    $db->prepare('UPDATE claims SET status=?,closed_by=NULL,closed_at=NULL WHERE id=?')->execute([$status,$id]);
}

/** Host-Header nicht für neue E-Mail-Links vertrauen. Produktive URL aus dem Projekt. */
function qm8d_review_url(int $claimId): string {
    return 'https://www.reclaimer.tp-o.de/claim_view.php?id='.$claimId.'#abschlussfreigabe';
}

function qm8d_review_mail_message(array $claim,array $review,string $kind): array {
    $number=preg_replace('/[\r\n]+/',' ',(string)($claim['claim_number']??('#'.$claim['id'])));
    $subject=$kind==='request'?'[8D] Abschlussfreigabe erforderlich: '.$number:'[8D] Reklamation zur Bearbeitung zurückgegeben: '.$number;
    $body="Hallo,\n\n".($kind==='request'?'eine 8D-Reklamation wurde zur abschließenden Prüfung eingereicht. Bitte den gesamten Vorgang kontrollieren und freigeben oder zurückweisen.':'eine eingereichte Reklamation wurde zurückgegeben. Bitte die Begründung prüfen, die Bearbeitung ergänzen und erneut einreichen.');
    $body.="\n\nReklamation: ".$number."\nProblem: ".(string)($claim['short_description']??'');
    if ($kind==='decision') $body.="\nBegründung: ".(string)($review['decision_note']??'');
    $body.="\n\nDirekt öffnen (Anmeldung erforderlich):\n".qm8d_review_url((int)$claim['id'])."\n\nAutomatische Nachricht aus dem 8D-Reclaimer.";
    return [$subject,$body];
}

/** Versand nach Commit: ein Versandversuch wird vorab mit Lease reserviert. */
function qm8d_review_deliver(PDO $db,int $claimId,int $reviewId,string $kind): bool {
    $prefix=$kind==='request'?'request_mail':'decision_mail';
    if (!in_array($kind,['request','decision'],true)) throw new LogicException('Unbekannter Mailtyp.');
    try {
        $db->beginTransaction();
        $claim=qm8d_review_claim($db,$claimId,true);
        $review=qm8d_review_latest($db,$claimId,true);
        if (!$claim || !$review || (int)$review['id']!==$reviewId || ($kind==='request'?$review['state']!=='pending':!in_array($review['state'],['returned','withdrawn'],true))) {
            throw new Qm8dReviewException('Dieser Versand ist nicht mehr aktuell.');
        }
        $col=$prefix.'_state';$time=$prefix.'_attempted_at';
        if ($review[$col]==='sent') { $db->commit();return true; }
        if ($review[$col]==='sending' && strtotime((string)$review[$time])>time()-300) { $db->commit();return false; }
        $recipient=qm8d_review_user($db,(int)($kind==='request'?$review['reviewer_user_id']:($review['decision_recipient_user_id']??$review['submitted_by'])),true);
        if (!qm8d_review_email_valid($recipient) || !qm8d_review_user_at_site($db,$recipient,(int)$review['standort_id'],true) || (int)($claim['standort_id']??0)!==(int)$review['standort_id']) {
            $db->prepare("UPDATE qm8d_close_reviews SET $col='failed',$time=NOW() WHERE id=?")->execute([$reviewId]);
            $db->commit();return false;
        }
        $db->prepare("UPDATE qm8d_close_reviews SET $col='sending',$time=NOW() WHERE id=?")->execute([$reviewId]);
        $db->commit();
        [$subject,$body]=qm8d_review_mail_message($claim,$review,$kind);
        try { $ok=claim_group_send_mail((string)$recipient['email'],$subject,$body); }
        catch (Throwable $e) { error_log('8D Freigabe Mail: '.$e->getMessage());$ok=false; }
        $db->prepare("UPDATE qm8d_close_reviews SET $col=? WHERE id=? AND $col='sending'")->execute([$ok?'sent':'failed',$reviewId]);
        try { log_history($claimId,$kind==='request'?'Freigabe-Benachrichtigung':'Rückgabe-Benachrichtigung',$ok?'Versand an den Mailserver übergeben.':'Versand fehlgeschlagen; erneut senden möglich.'); } catch (Throwable $e) { error_log('8D Freigabe Mail-Historie: '.$e->getMessage()); }
        return $ok;
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); error_log('8D Freigabe Versand: '.$e->getMessage());return false; }
}
