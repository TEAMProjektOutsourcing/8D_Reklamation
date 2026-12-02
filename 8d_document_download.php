<?php
require_once __DIR__.'/security_bootstrap.php';
require_once __DIR__.'/functions.php';
require_once __DIR__.'/includes/8d_documents.php';
require_login();
$id=(int)($_GET['id']??0);
$db=pdo();
$stmt=$db->prepare('SELECT * FROM claim_files WHERE id=?'); $stmt->execute([$id]); $file=$stmt->fetch();
if (!$file || !qm8d_doc_is_new($file)) { http_response_code(404); exit('Datei nicht gefunden.'); }
$claimId=(int)$file['claim_id'];
require_claim_access($claimId);
$relative=(string)$file['file_path'];
if (!str_starts_with($relative,$claimId.'/qm8d_documents/')) { http_response_code(404); exit; }
$root=realpath(APP_UPLOAD_DIR); $path=$root===false?false:realpath($root.'/'.$relative);
if ($path===false || $path!==$root.'/'.$relative || !is_file($path)||!is_readable($path)) { http_response_code(404); exit('Datei nicht gefunden.'); }
$name=qm8d_doc_filename((string)$file['original_name']);
$mime=(string)$file['mime_type'];
$image=in_array($mime,['image/jpeg','image/png','image/webp','image/gif'],true);
header('Content-Type: '.($image?$mime:'application/octet-stream'));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Security-Policy: default-src \'none\'; sandbox');
header('Content-Disposition: '.($image?'inline':'attachment').'; filename="download"; filename*=UTF-8\'\''.rawurlencode($name));
header('Content-Length: '.filesize($path));
readfile($path); exit;
