<?php
declare(strict_types=1);

// v1.5: reuse the existing claim_files records; no separate attachment table.
const QM8D_DOC_MAX_COUNT = 6;
const QM8D_DOC_MAX_BYTES = 8 * 1024 * 1024;
const QM8D_DOC_TOTAL_BYTES = 24 * 1024 * 1024;

function qm8d_doc_schema_ready(): bool {
    try {
        if (!defined('APP_UPLOAD_DIR')) return false;
        foreach (['claim_id','step_key','category','caption','original_name','stored_name','file_path','mime_type','size_bytes','uploaded_by','created_at'] as $col) {
            if (!db_column_exists('claim_files', $col)) return false;
        }
        return true;
    } catch (Throwable $e) { error_log('8D Dokumentenschema: '.$e->getMessage()); return false; }
}
function qm8d_doc_step(string $step): ?string {
    if ($step === '') return null;
    if (!preg_match('/^D[1-8]$/D', $step)) throw new InvalidArgumentException('Ungültiger D-Schritt.');
    return $step;
}
function qm8d_doc_filename(string $name): string {
    $name = basename(str_replace('\\','/',$name));
    if (!preg_match('//u',$name) || preg_match('/[\x00-\x1f\x7f]/',$name) || strlen($name)>240 || $name === '' || $name[0]==='.') throw new InvalidArgumentException('Ungültiger Dateiname.');
    return $name;
}
function qm8d_doc_mime(string $name, string $path): string {
    $ext = strtolower(pathinfo($name,PATHINFO_EXTENSION));
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $images = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif'];
    if (isset($images[$ext])) {
        $info = @getimagesize($path);
        if ($mime !== $images[$ext] || !$info || ($info['mime']??'')!==$mime || $info[0]>10000 || $info[1]>10000 || $info[0]*$info[1]>40000000) throw new InvalidArgumentException('Ungültiges oder zu großes Bild: '.$name);
        return $mime;
    }
    if ($ext==='pdf' && $mime==='application/pdf' && file_get_contents($path,false,null,0,5)==='%PDF-') return $mime;
    if ($ext==='txt' && $mime==='text/plain') return $mime;
    if (in_array($ext,['docx','xlsx'],true)) {
        if (!class_exists('ZipArchive')) throw new InvalidArgumentException('Word/Excel-Prüfung benötigt die PHP-Erweiterung zip. Bitte PDF verwenden oder Administration informieren.');
        $zip = new ZipArchive();
        if ($zip->open($path)!==true) throw new InvalidArgumentException('Ungültige Office-Datei: '.$name);
        try {
            $required = $ext==='docx'?'word/document.xml':'xl/workbook.xml';
            if ($zip->numFiles>4000 || $zip->locateName('[Content_Types].xml')===false || $zip->locateName($required)===false) throw new InvalidArgumentException('Ungültige Office-Datei: '.$name);
            for ($i=0;$i<$zip->numFiles;$i++) {
                $entry = strtolower((string)$zip->getNameIndex($i));
                if (str_contains($entry,'vbaproject') || str_ends_with($entry,'.exe') || str_ends_with($entry,'.dll')) throw new InvalidArgumentException('Makros oder ausführbare Inhalte sind nicht erlaubt.');
            }
        } finally { $zip->close(); }
        return $ext==='docx'?'application/vnd.openxmlformats-officedocument.wordprocessingml.document':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }
    if (in_array($ext,['msg','eml'],true)) {
        require_once __DIR__.'/8d_email_helper.php';
        $content=file_get_contents($path,false,null,0,QM8D_DOC_MAX_BYTES+1);
        if ($content===false) throw new InvalidArgumentException('E-Mail-Datei konnte nicht gelesen werden.');
        eightd_mail_validate_content($name,$content);
        return $ext==='msg'?'application/vnd.ms-outlook':'message/rfc822';
    }
    throw new InvalidArgumentException('Dateityp nicht erlaubt oder Dateiinhalte passen nicht zur Endung: '.$name);
}
function qm8d_doc_payload(array $files): array {
    $field=$files['claim_documents']??null;
    if ($field===null) return [];
    if (!is_array($field)||!is_array($field['name']??null)||!is_array($field['tmp_name']??null)||!is_array($field['error']??null)) throw new InvalidArgumentException('Ungültiger Upload.');
    if (count($field['name'])>QM8D_DOC_MAX_COUNT) throw new InvalidArgumentException('Maximal sechs Dateien je Upload.');
    $out=[]; $total=0;
    foreach ($field['name'] as $i=>$name) {
        $err=$field['error'][$i]??null; $tmp=$field['tmp_name'][$i]??null;
        if ($err===UPLOAD_ERR_NO_FILE) continue;
        if ($err!==UPLOAD_ERR_OK || !is_string($tmp) || !is_string($name) || !is_uploaded_file($tmp)) throw new InvalidArgumentException('Upload fehlgeschlagen. Bitte PHP-Uploadlimit und Dateigröße prüfen.');
        $name=qm8d_doc_filename($name); $size=filesize($tmp);
        if ($size===false || $size<1 || $size>QM8D_DOC_MAX_BYTES) throw new InvalidArgumentException('Datei leer oder größer als 8 MB: '.$name);
        $total+=$size;
        if ($total>QM8D_DOC_TOTAL_BYTES) throw new InvalidArgumentException('Maximal 24 MB Dokumente pro Upload.');
        $out[]=['name'=>$name,'tmp'=>$tmp,'size'=>$size,'mime'=>qm8d_doc_mime($name,$tmp)];
    }
    return $out;
}
function qm8d_doc_root(int $claimId): string {
    if ($claimId<=0 || !defined('APP_UPLOAD_DIR')) throw new RuntimeException('Upload-Verzeichnis nicht konfiguriert.');
    $root=rtrim(APP_UPLOAD_DIR,'/\\');
    if (!is_dir($root) && !mkdir($root,0750,true)) throw new RuntimeException('Upload-Verzeichnis nicht verfügbar.');
    $root=realpath($root);
    if ($root===false) throw new RuntimeException('Upload-Verzeichnis nicht verfügbar.');
    $parent=$root.DIRECTORY_SEPARATOR.$claimId;
    $target=$parent.DIRECTORY_SEPARATOR.'qm8d_documents';
    if (is_link($parent)||is_link($target)) throw new RuntimeException('Unsicheres Upload-Verzeichnis.');
    if (!is_dir($target)&&!mkdir($target,0750,true)) throw new RuntimeException('Dokumentenverzeichnis konnte nicht angelegt werden.');
    if (realpath($target)!==$target) throw new RuntimeException('Unsicheres Upload-Verzeichnis.');
    // Apache: no direct HTTP access, no directory indexing. Never overwrite an existing rule silently.
    $guard=$target.DIRECTORY_SEPARATOR.'.htaccess';
    $rules="<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";
    if (is_link($guard)) throw new RuntimeException('Unsicherer Zugriffsschutz.');
    if (!is_file($guard) && file_put_contents($guard,$rules,LOCK_EX)!==strlen($rules)) throw new RuntimeException('Zugriffsschutz konnte nicht angelegt werden.');
    if (file_get_contents($guard)!==$rules) throw new RuntimeException('Zugriffsschutz des Dokumentenordners prüfen.');
    return $target;
}
function qm8d_doc_save(PDO $db,int $claimId,int $userId,array $docs,array &$written,?string $step=null,string $category='other',?string $caption=null): void {
    if (!$docs) return;
    if (!qm8d_doc_schema_ready()) throw new RuntimeException('Vorhandene Fotodoku-Migration fehlt.');
    if (!$db->inTransaction()) throw new LogicException('Dokumente benötigen eine Transaktion.');
    $dir=qm8d_doc_root($claimId);
    $stmt=$db->prepare('INSERT INTO claim_files (claim_id,step_key,category,caption,original_name,stored_name,file_path,mime_type,size_bytes,uploaded_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW())');
    foreach ($docs as $doc) {
        $stored=bin2hex(random_bytes(24)).'.bin';
        $path=$dir.DIRECTORY_SEPARATOR.$stored;
        if (!move_uploaded_file($doc['tmp'],$path)) throw new RuntimeException('Dokument konnte nicht abgelegt werden.');
        $written[]=$path;
        @chmod($path,0640);
        if (!$stmt->execute([$claimId,$step,$category,$caption,$doc['name'],$stored,$claimId.'/qm8d_documents/'.$stored,$doc['mime'],$doc['size'],$userId])) throw new RuntimeException('Dokument konnte nicht gespeichert werden.');
    }
}
function qm8d_doc_cleanup(array $written): void { foreach ($written as $path) if (is_file($path)) @unlink($path); }
function qm8d_doc_is_new(array $file): bool { return (bool)preg_match('~^[1-9][0-9]*/qm8d_documents/[a-f0-9]{48}\.bin$~D',(string)($file['file_path']??'')); }
function qm8d_doc_url(array $file): string { return (qm8d_doc_is_new($file)?'8d_document_download.php':'file_download.php').'?id='.(int)$file['id']; }
