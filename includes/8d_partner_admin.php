<?php
declare(strict_types=1);
require_once __DIR__.'/8d_partner_catalog.php';

function qm8d_pa_id($value): string {
    if ((!is_string($value)&&!is_int($value)) || !preg_match('/^[1-9][0-9]{0,18}$/D',(string)$value)) throw new Qm8dPartnerException('Ungültige Auswahl.');
    return (string)$value;
}
function qm8d_pa_type_label(string $type): string {
    return ['customer'=>'Kunde','supplier'=>'Lieferant','internal'=>'Interner Bereich'][$type]??$type;
}
function qm8d_pa_audit(PDO $db,int $site,string $type,string $id,?string $target,int $actor,string $op,?string $old,?string $new): void {
    $db->prepare('INSERT INTO qm8d_partner_audit (standort_id,partner_type,partner_id,target_id,actor_user_id,operation,old_name,new_name) VALUES (?,?,?,?,?,?,?,?)')->execute([$site,$type,$id,$target,$actor,$op,$old,$new]);
}
function qm8d_pa_insert(PDO $db,int $site,string $type,string $name,string $key,int $actor): string {
    $db->prepare('INSERT INTO qm8d_partner_catalog (standort_id,partner_type,name,name_key,created_by) VALUES (?,?,?,?,?)')->execute([$site,$type,$name,$key,$actor]);
    return qm8d_pa_id($db->lastInsertId());
}
function qm8d_pa_require_revision(array $row,string $revision): void {
    if ((string)$row['revision']!==$revision) throw new Qm8dPartnerException('Dieser Datensatz wurde zwischenzeitlich geändert. Bitte Seite neu laden.');
}
/** Quelle und alle bisherigen Aliase auf dasselbe Ziel umhängen. Keine Änderung an claims. */
function qm8d_pa_merge(PDO $db,int $site,string $type,array $source,array $target): void {
    if ((string)$source['id']===(string)$target['id'] || $source['merged_into_id']!==null || $target['merged_into_id']!==null || (int)$target['active']!==1 || (int)$source['standort_id']!==$site || (int)$target['standort_id']!==$site || $source['partner_type']!==$type || $target['partner_type']!==$type) throw new Qm8dPartnerException('Bitte einen anderen aktiven Partner desselben Standorts und Typs als Ziel wählen.');
    $db->prepare('UPDATE qm8d_partner_catalog SET active=0,merged_into_id=?,revision=revision+1 WHERE standort_id=? AND partner_type=? AND (id=? OR merged_into_id=?)')->execute([(string)$target['id'],$site,$type,(string)$source['id'],(string)$source['id']]);
    $db->prepare('UPDATE qm8d_partner_catalog SET revision=revision+1 WHERE id=? AND standort_id=? AND partner_type=?')->execute([(string)$target['id'],$site,$type]);
}
function qm8d_pa_change(PDO $db,array $post,int $actor): string {
    if (!$db->inTransaction() || !is_admin() || $actor<=0) throw new LogicException('Administration erfordert Berechtigung und Transaktion.');
    $site=qm8d_partner_scope((int)qm8d_pa_id($post['site']??null));
    $type=qm8d_partner_type(qm8d_partner_scalar($post,'type'));
    $op=qm8d_partner_scalar($post,'operation');
    qm8d_partner_lock_site($db,$site,true);
    if ($op==='create') {
        $name=qm8d_partner_normalize(qm8d_partner_scalar($post,'name'));
        $key=qm8d_partner_key($db,$name);
        if (qm8d_partner_find($db,$site,$type,$key,true)) throw new Qm8dPartnerException('Dieser Name existiert bereits als Partner oder früherer Name.');
        $id=qm8d_pa_insert($db,$site,$type,$name,$key,$actor);
        qm8d_pa_audit($db,$site,$type,$id,null,$actor,'create',null,$name);
        return 'Partner angelegt.';
    }
    $id=qm8d_pa_id($post['id']??null);
    $source=qm8d_partner_by_id($db,$site,$type,$id);
    if (!$source || $source['merged_into_id']!==null) throw new Qm8dPartnerException('Dieser Eintrag ist kein eigenständiger Partner mehr.');
    qm8d_pa_require_revision($source,qm8d_partner_scalar($post,'revision'));
    $old=(string)$source['name'];
    if ($op==='rename') {
        $name=qm8d_partner_normalize(qm8d_partner_scalar($post,'name'));
        if ($name===$old) return 'Keine Änderung erforderlich.';
        $key=qm8d_partner_key($db,$name);
        if ($key===(string)$source['name_key']) {
            $db->prepare('UPDATE qm8d_partner_catalog SET name=?,revision=revision+1 WHERE id=?')->execute([$name,$id]);
            qm8d_pa_audit($db,$site,$type,$id,null,$actor,'rename',$old,$name);
        } else {
            if (qm8d_partner_find($db,$site,$type,$key,true)) throw new Qm8dPartnerException('Dieser Name ist bereits belegt. Für Dubletten bitte Zusammenführen verwenden.');
            // Neue ID: alte Auswahl aus einem geöffneten Formular wird abgewiesen, alter Name bleibt als Alias reserviert.
            $targetId=qm8d_pa_insert($db,$site,$type,$name,$key,$actor);
            $target=qm8d_partner_by_id($db,$site,$type,$targetId);
            if (!$target) throw new RuntimeException('Neuer Partner konnte nicht geladen werden.');
            qm8d_pa_merge($db,$site,$type,$source,$target);
            if ((int)$source['active']!==1) $db->prepare('UPDATE qm8d_partner_catalog SET active=0,revision=revision+1 WHERE id=?')->execute([$targetId]);
            qm8d_pa_audit($db,$site,$type,$id,$targetId,$actor,'rename',$old,$name);
        }
        return 'Partner umbenannt. Historische Reklamationen bleiben unverändert.';
    }
    if ($op==='disable' || $op==='enable') {
        $active=$op==='enable'?1:0;
        if ((int)$source['active']===$active) return 'Keine Änderung erforderlich.';
        $db->prepare('UPDATE qm8d_partner_catalog SET active=?,revision=revision+1 WHERE id=?')->execute([$active,$id]);
        qm8d_pa_audit($db,$site,$type,$id,null,$actor,$op,$old,$old);
        return $active?'Partner reaktiviert.':'Partner deaktiviert. Alte Reklamationen bleiben erhalten.';
    }
    if ($op==='merge') {
        if (qm8d_partner_scalar($post,'confirm')!=='yes') throw new Qm8dPartnerException('Bitte die Zusammenführung ausdrücklich bestätigen.');
        $parts=explode(':',qm8d_partner_scalar($post,'target'));
        if (count($parts)!==2) throw new Qm8dPartnerException('Bitte einen Zielpartner auswählen.');
        $target=qm8d_partner_by_id($db,$site,$type,qm8d_pa_id($parts[0]));
        if (!$target) throw new Qm8dPartnerException('Zielpartner nicht verfügbar.');
        qm8d_pa_require_revision($target,$parts[1]);
        qm8d_pa_merge($db,$site,$type,$source,$target);
        qm8d_pa_audit($db,$site,$type,$id,(string)$target['id'],$actor,'merge',$old,(string)$target['name']);
        return 'Partner zusammengeführt. Frühere Namen bleiben als Alias erhalten.';
    }
    throw new Qm8dPartnerException('Unbekannte Aktion.');
}
/** Namensbasierte Zuordnung, da claims keine feste Partner-ID enthält. */
function qm8d_pa_counts(PDO $db,int $site,array $rows): array {
    $lookup=[];$canonical=[];$counts=[];$unassigned=0;
    foreach ($rows as $row) if ($row['merged_into_id']===null) {$canonical[(string)$row['id']]=$row;$counts[(string)$row['id']]=0;}
    foreach ($rows as $row) {
        $target=(string)($row['merged_into_id']??$row['id']);
        if (isset($canonical[$target]) && $canonical[$target]['partner_type']===$row['partner_type']) $lookup[$row['partner_type']][$row['name_key']]=$target;
    }
    $q=$db->prepare('SELECT claim_type,CAST(partner_name AS BINARY) AS raw_name,COUNT(*) AS total FROM claims WHERE standort_id=? GROUP BY claim_type,CAST(partner_name AS BINARY)');
    $q->execute([$site]);$groups=$q->fetchAll(PDO::FETCH_ASSOC);
    foreach ($groups as $g) {
        $n=(int)$g['total'];
        try {$name=qm8d_partner_normalize((string)$g['raw_name']);} catch (Qm8dPartnerException $e) {$unassigned+=$n;continue;}
        $target=$lookup[$g['claim_type']][qm8d_partner_key($db,$name)]??null;
        if ($target===null) $unassigned+=$n;else $counts[$target]+=$n;
    }
    return ['counts'=>$counts,'unassigned'=>$unassigned];
}
