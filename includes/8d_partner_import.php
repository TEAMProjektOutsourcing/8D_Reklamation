<?php
declare(strict_types=1);
require_once __DIR__.'/8d_partner_admin.php';

/** Group exactly as the existing catalog does; preserve spelling variants for review. */
function qm8d_pi_group(iterable $rows, callable $keyFor): array {
    $groups=[]; $invalid=0;
    foreach ($rows as $row) {
        $count=(int)$row['total'];
        try { $name=qm8d_partner_normalize((string)$row['raw_name']); }
        catch (Qm8dPartnerException $e) { $invalid+=$count; continue; }
        $key=$keyFor($name);
        if (!isset($groups[$key])) $groups[$key]=['key'=>$key,'total'=>0,'variants'=>[]];
        $groups[$key]['total']+=$count;
        $groups[$key]['variants'][$name]=($groups[$key]['variants'][$name]??0)+$count;
    }
    foreach ($groups as &$g) {
        uksort($g['variants'],static function($a,$b)use($g){return ($g['variants'][$b]<=>$g['variants'][$a]) ?: strcmp((string)$a,(string)$b);});
        $g['name']=(string)array_key_first($g['variants']);
    }
    unset($g);
    uasort($groups,static fn($a,$b)=>strnatcasecmp($a['name'],$b['name']) ?: strcmp($a['name'],$b['name']));
    return ['groups'=>$groups,'invalid'=>$invalid];
}
function qm8d_pi_read(PDO $db,int $site,string $type): array {
    $q=$db->prepare('SELECT CAST(partner_name AS BINARY) AS raw_name,COUNT(*) AS total FROM claims WHERE standort_id=? AND claim_type=? GROUP BY CAST(partner_name AS BINARY)');
    $q->execute([$site,$type]);
    $result=qm8d_pi_group($q->fetchAll(PDO::FETCH_ASSOC),static fn($name)=>qm8d_partner_key($db,$name));
    $q=$db->prepare('SELECT id,name,name_key,active,merged_into_id FROM qm8d_partner_catalog WHERE standort_id=? AND partner_type=?');
    $q->execute([$site,$type]);
    $existing=[];$byId=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){$existing[$r['name_key']]=$r;$byId[(string)$r['id']]=$r;}
    $missing=[];$known=0;
    foreach($result['groups'] as $key=>$g){if(isset($existing[$key])){$known+=$g['total'];}else{$missing[$key]=$g;}}
    return ['missing'=>$missing,'known'=>$known,'invalid'=>$result['invalid'],'existing'=>$existing,'byId'=>$byId];
}
/** Only a hint, never a merge criterion. */
function qm8d_pi_hint_key(string $name): string {
    $name=function_exists('mb_strtolower')?mb_strtolower($name,'UTF-8'):strtolower($name);
    $name=(string)preg_replace('/\bvolkswagen\b/u','vw',$name);
    return (string)preg_replace('/[^\p{L}\p{N}]+/u','',$name);
}
function qm8d_pi_hints(array $data): array {
    $index=[];$out=[];
    foreach($data['existing'] as $key=>$r){$hint=qm8d_pi_hint_key((string)$r['name']);if($hint!=='')$index[$hint][$key]=(string)$r['name'];}
    foreach($data['missing'] as $key=>$g){$hint=qm8d_pi_hint_key($g['name']);if($hint!=='')$index[$hint][$key]=$g['name'];}
    foreach($data['missing'] as $key=>$g){$hint=qm8d_pi_hint_key($g['name']);$matches=$index[$hint]??[];unset($matches[$key]);if($matches)$out[$key]=array_slice(array_values($matches),0,5);}
    return $out;
}
function qm8d_pi_selection($raw): array {
    if(!is_array($raw)||count($raw)<1||count($raw)>100)throw new Qm8dPartnerException('Bitte 1 bis 100 Vorschläge auswählen.');
    foreach($raw as $key)if(!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key))throw new Qm8dPartnerException('Ungültige Importauswahl.');
    return array_values(array_unique($raw));
}
function qm8d_pi_import(PDO $db,int $site,string $type,array $keys,int $actor): array {
    if(!$db->inTransaction()||!is_admin()||$actor<=0)throw new LogicException('Import benötigt Admin-Berechtigung und Transaktion.');
    $site=qm8d_partner_scope($site);$type=qm8d_partner_type($type);$keys=qm8d_pi_selection($keys);
    qm8d_partner_lock_site($db,$site,true);
    // Rebuild candidates from actual claims, never accept names supplied by the browser.
    $data=qm8d_pi_read($db,$site,$type);$created=0;$skipped=0;
    foreach($keys as $key){
        if(!isset($data['missing'][$key])||qm8d_partner_find($db,$site,$type,$key,true)){++$skipped;continue;}
        $name=$data['missing'][$key]['name'];
        $id=qm8d_pa_insert($db,$site,$type,$name,$key,$actor);
        qm8d_pa_audit($db,$site,$type,$id,null,$actor,'import',null,$name);++$created;
    }
    return ['created'=>$created,'skipped'=>$skipped];
}
