<?php
declare(strict_types=1);

const EIGHTD_MAIL_FILE_MAX = 8 * 1024 * 1024;
const EIGHTD_MAIL_TEXT_MAX = 256 * 1024;

function eightd_mail_ready(PDO $db): bool {
    try {
        return $db->query('SELECT id FROM qm8d_claim_emails WHERE 1=0') !== false;
    } catch (Throwable $e) {
        error_log('8D E-Mail-Tabelle nicht verfügbar: ' . $e->getMessage());
        return false;
    }
}

function eightd_mail_file_name(string $name): string {
    $name = basename(str_replace('\\','/',$name));
    $name = preg_replace('/[\x00-\x1F\x7F]/u','',$name) ?? '';
    if ($name === '' || preg_match('//u',$name)!==1 || strlen($name) > 240 || !in_array(strtolower(pathinfo($name,PATHINFO_EXTENSION)),['eml','msg'],true)) {
        throw new InvalidArgumentException('Bitte eine E-Mail-Datei im Format .eml oder .msg wählen (Dateiname max. 240 Bytes).');
    }
    return $name;
}

function eightd_mail_validate_content(string $name, string $content): void {
    if ($content === '' || strlen($content) > EIGHTD_MAIL_FILE_MAX) {
        throw new InvalidArgumentException('Die E-Mail-Datei ist leer oder größer als 8 MB.');
    }
    $ext = strtolower(pathinfo($name,PATHINFO_EXTENSION));
    if ($ext === 'msg') {
        // Outlook MSG nutzt OLE Compound File Binary. Keine aktive Verarbeitung.
        if (substr($content,0,8) !== hex2bin('D0CF11E0A1B11AE1') || strlen($content)<512) {
            throw new InvalidArgumentException('Die Datei besitzt keinen gültigen Outlook-MSG-Dateikopf.');
        }
    } elseif ($ext === 'eml') {
        $head = substr($content,0,65536);
        $head = preg_replace('/^\xEF\xBB\xBF/','',$head) ?? $head;
        $header = preg_split('/\r?\n\r?\n/',$head,2)[0] ?? '';
        if (!preg_match('/^(?:From|To|Subject|Date|Message-ID|MIME-Version|Received|Content-Type):[ \t]*/im',$header)) {
            throw new InvalidArgumentException('Die EML-Datei enthält keinen erkennbaren E-Mail-Kopf.');
        }
    } else {
        throw new InvalidArgumentException('Nur EML- und MSG-Dateien sind zulässig.');
    }
}

function eightd_mail_payload(array $post, array $files): ?array {
    $text = $post['original_email_text'] ?? '';
    if (!is_string($text) || preg_match('//u',$text)!==1 || strlen($text)>EIGHTD_MAIL_TEXT_MAX || strpos($text,"\0")!==false) {
        throw new InvalidArgumentException('Der E-Mail-Text ist ungültig oder größer als 256 KB. Bitte als EML/MSG anhängen.');
    }
    $text = trim($text)==='' ? null : $text; // Originaltext unverändert erhalten
    $name = null; $content = null;
    $file = $files['original_email_file'] ?? null;
    if ($file !== null) {
        if (!is_array($file) || !isset($file['error']) || !is_int($file['error'])) throw new InvalidArgumentException('Ungültiger E-Mail-Upload.');
        if ($file['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($file['error'] !== UPLOAD_ERR_OK) throw new InvalidArgumentException('Die E-Mail-Datei konnte nicht vollständig hochgeladen werden. Bitte Dateigröße und PHP-Uploadlimit prüfen.');
            if (!is_string($file['tmp_name']??null) || !is_string($file['name']??null) || !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('Ungültige Upload-Datei.');
            $name = eightd_mail_file_name($file['name']);
            $size = filesize($file['tmp_name']);
            if ($size===false || $size<1 || $size>EIGHTD_MAIL_FILE_MAX) throw new InvalidArgumentException('Die E-Mail-Datei ist leer oder größer als 8 MB.');
            $content = file_get_contents($file['tmp_name'],false,null,0,EIGHTD_MAIL_FILE_MAX+1);
            if ($content===false) throw new InvalidArgumentException('Die E-Mail-Datei konnte nicht gelesen werden.');
            eightd_mail_validate_content($name,$content);
        }
    }
    return $text===null && $content===null ? null : ['text'=>$text,'name'=>$name,'content'=>$content];
}

function eightd_mail_save(PDO $db, int $claimId, int $userId, array $mail): int {
    $stmt = $db->prepare('INSERT INTO qm8d_claim_emails (claim_id,mail_text,file_name,file_size,file_content,created_by) VALUES (?,?,?,?,?,?)');
    $stmt->bindValue(1,$claimId,PDO::PARAM_INT);
    $stmt->bindValue(2,$mail['text'],$mail['text']===null?PDO::PARAM_NULL:PDO::PARAM_STR);
    $stmt->bindValue(3,$mail['name'],$mail['name']===null?PDO::PARAM_NULL:PDO::PARAM_STR);
    $stmt->bindValue(4,$mail['content']===null?null:strlen($mail['content']),$mail['content']===null?PDO::PARAM_NULL:PDO::PARAM_INT);
    $stmt->bindValue(5,$mail['content'],$mail['content']===null?PDO::PARAM_NULL:PDO::PARAM_LOB);
    $stmt->bindValue(6,$userId,PDO::PARAM_INT);
    if (!$stmt->execute()) throw new RuntimeException('E-Mail-Datensatz konnte nicht gespeichert werden.');
    return (int)$db->lastInsertId();
}
