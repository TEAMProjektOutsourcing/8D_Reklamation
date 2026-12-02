<?php
require_once __DIR__.'/security_bootstrap.php';
require_once __DIR__.'/functions.php';
require_once __DIR__.'/includes/8d_documents.php';
require_login();
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {http_response_code(405);exit;}
if (!can_edit()) {http_response_code(403);exit('Keine Berechtigung.');}
if (empty($_POST)&&empty($_FILES)&&(int)($_SERVER['CONTENT_LENGTH']??0)>0) {http_response_code(413);exit('Upload zu groß. Bitte PHP post_max_size prüfen.');}
require_csrf();
$id=(int)($_POST['claim_id']??0);
require_claim_access($id);
$db=pdo();$written=[];$committed=false;
try {
    if (!qm8d_doc_schema_ready()) throw new InvalidArgumentException('Fotodoku-Migration fehlt.');
    $stepRaw=$_POST['step_key']??'';
    if (!is_string($stepRaw)) throw new InvalidArgumentException('Ungültiger D-Schritt.');
    $step=qm8d_doc_step($stepRaw);
    $op=$_POST['operation']??'';
    $docs=$op==='upload'?qm8d_doc_payload($_FILES):[];
    $db->beginTransaction();
    $claim=$db->prepare('SELECT status FROM claims WHERE id=? FOR UPDATE');$claim->execute([$id]);$status=$claim->fetchColumn();
    if ($status===false||in_array($status,['closed','rejected','archived'],true)) throw new InvalidArgumentException('Abgeschlossene Reklamationen können hier nicht verändert werden.');
    if ($step!==null) {
        $check=$db->prepare('SELECT 1 FROM claim_steps WHERE claim_id=? AND step_key=?');$check->execute([$id,$step]);
        if (!$check->fetchColumn()) throw new InvalidArgumentException('Dieser D-Schritt existiert nicht.');
    }
    if ($op==='upload') {
        if (!$docs) throw new InvalidArgumentException('Bitte mindestens eine Datei auswählen.');
        $cat=$_POST['category']??'other';$caption=$_POST['caption']??'';
        if (!is_string($cat)||!array_key_exists($cat,file_category_options())||!is_string($caption)||strlen($caption)>2000) throw new InvalidArgumentException('Ungültige Kategorie oder Beschreibung.');
        qm8d_doc_save($db,$id,(int)current_user()['id'],$docs,$written,$step,$cat,trim($caption)?:null);
        log_history($id,'Dokumente hinzugefügt',count($docs).' Datei(en) · '.($step??'Nicht zugeordnet'));
    } elseif ($op==='assign') {
        $fileId=(int)($_POST['file_id']??0);
        $get=$db->prepare('SELECT original_name,step_key FROM claim_files WHERE id=? AND claim_id=? FOR UPDATE');$get->execute([$fileId,$id]);$file=$get->fetch();
        if (!$file) throw new InvalidArgumentException('Dokument gehört nicht zu dieser Reklamation.');
        if (($file['step_key']?:null)!==$step) {
            $db->prepare('UPDATE claim_files SET step_key=? WHERE id=? AND claim_id=?')->execute([$step,$fileId,$id]);
            log_history($id,'Dokument zugeordnet',(string)$file['original_name'].' · '.($file['step_key']?:'Nicht zugeordnet').' → '.($step??'Nicht zugeordnet'));
        }
    } else throw new InvalidArgumentException('Unbekannte Aktion.');
    $db->commit();$committed=true;flash('success','Dokumentensammlung aktualisiert.');
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    if (!$committed) qm8d_doc_cleanup($written);
    error_log('8D Dokumente: '.$e->getMessage());
    flash('danger',$e instanceof InvalidArgumentException?$e->getMessage():'Dokumente konnten nicht gespeichert werden. Bitte Administration informieren.');
}
redirect('claim_view.php?id='.$id.'#files');
