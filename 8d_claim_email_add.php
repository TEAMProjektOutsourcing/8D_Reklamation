<?php
require_once __DIR__ . '/security_bootstrap.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/includes/8d_email_helper.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
if (!can_edit()) { http_response_code(403); exit('Keine Berechtigung.'); }
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    http_response_code(413);
    exit('Die Anfrage konnte nicht eingelesen werden. Bitte Dateigröße und PHP post_max_size prüfen und erneut versuchen.');
}
require_csrf();
$id = (int)($_POST['claim_id']??0);
if ($id <= 0) { http_response_code(400); exit('Ungültige Reklamation.'); }
require_claim_access($id);
$db = pdo();
try {
    $mail = eightd_mail_payload($_POST,$_FILES);
    if ($mail===null) throw new InvalidArgumentException('Bitte einen Mailtext einfügen oder eine E-Mail-Datei auswählen.');
    if (!eightd_mail_ready($db)) throw new InvalidArgumentException('E-Mail-Erweiterung noch nicht installiert. Bitte Administration informieren.');
    $db->beginTransaction();
    eightd_mail_save($db,$id,(int)current_user()['id'],$mail);
    log_history($id,'Original-E-Mail hinzugefügt','E-Mail als '.($mail['text']!==null?'Text':'').($mail['text']!==null&&$mail['name']!==null?' und ':'').($mail['name']!==null?'Originaldatei':'').' hinterlegt.');
    $db->commit();
    flash('success','Original-E-Mail wurde hinterlegt.');
} catch (InvalidArgumentException $e) {
    if ($db->inTransaction()) $db->rollBack();
    flash('danger',$e->getMessage());
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('8D E-Mail speichern: '.$e->getMessage());
    flash('danger','Original-E-Mail konnte nicht gespeichert werden.');
}
redirect('claim_view.php?id='.$id.'#eightdOriginalEmails');
