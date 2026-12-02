<?php
require_once __DIR__ . '/security_bootstrap.php';
require_once __DIR__ . '/functions.php';
require_login();
$id = (int)($_GET['claim_id']??0);
$mailId = (int)($_GET['email_id']??0);
if ($id <= 0 || $mailId <= 0) { http_response_code(404); exit; }
require_claim_access($id);
$db = pdo();
try {
    $stmt=$db->prepare('SELECT file_name,file_content FROM qm8d_claim_emails WHERE claim_id=? AND id=? AND file_content IS NOT NULL');
    $stmt->execute([$id,$mailId]);
    $mail=$stmt->fetch(PDO::FETCH_ASSOC);
} catch(Throwable $e) {
    error_log('8D E-Mail Download: '.$e->getMessage());
    http_response_code(503); exit('E-Mail-Ablage nicht verfügbar.');
}
if (!$mail) { http_response_code(404); exit('Datei nicht gefunden.'); }
$name = (string)$mail['file_name'];
$ext = strtolower(pathinfo($name,PATHINFO_EXTENSION));
if (!in_array($ext,['msg','eml'],true)) { http_response_code(404); exit; }
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="original-email.'.$ext.'"; filename*=UTF-8\'\''.rawurlencode($name));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
if (is_resource($mail['file_content'])) fpassthru($mail['file_content']); else echo $mail['file_content'];
exit;
