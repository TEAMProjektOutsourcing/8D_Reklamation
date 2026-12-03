<?php
declare(strict_types=1);

/** v1.6.3 – bewusst gepflegte Partnernamen, getrennt nach Standort und Reklamationsart. */
final class Qm8dPartnerException extends RuntimeException {}

function qm8d_partner_type(string $type): string {
    if (!in_array($type, ['customer','supplier','internal'], true)) {
        throw new Qm8dPartnerException('Ungültige Reklamationsart.');
    }
    return $type;
}

function qm8d_partner_scope(int $site): int {
    if ($site <= 0 || !locations_enabled() || !can_access_location_id($site)) {
        throw new Qm8dPartnerException('Bitte einen berechtigten Standort auswählen.');
    }
    return $site;
}

function qm8d_partner_scalar(array $post, string $key, string $default=''): string {
    $raw = $post[$key] ?? $default;
    if (!is_string($raw)) throw new Qm8dPartnerException('Ungültige Partnerangabe.');
    return $raw;
}

function qm8d_partner_normalize(string $name): string {
    if (strlen($name)>4096 || preg_match('//u',$name)!==1) {
        throw new Qm8dPartnerException('Bitte einen gültigen Partnernamen eingeben.');
    }
    $name = trim((string)preg_replace('/[\p{Z}\s]+/u', ' ', $name));
    if ($name==='' || preg_match('/\p{C}/u',$name) || preg_match_all('/./us',$name)>180) {
        throw new Qm8dPartnerException('Der Partnername muss 1 bis 180 Zeichen enthalten.');
    }
    return $name;
}

function qm8d_partner_key(PDO $db,string $name): string {
    // Unicode-Groß-/Kleinschreibung ohne mbstring-Abhängigkeit, Akzente bleiben erhalten.
    $q=$db->prepare('SELECT LOWER(CONVERT(? USING utf8mb4) COLLATE utf8mb4_unicode_ci)');
    $q->execute([$name]);
    $lower=$q->fetchColumn();
    if (!is_string($lower)) throw new RuntimeException('Partner-Normalisierung fehlgeschlagen.');
    return hash('sha256',$lower);
}

/** Serialisiert Katalogänderungen und Auswahl innerhalb eines Standorts. */
function qm8d_partner_lock_site(PDO $db,int $site,bool $allowInactive=false): void {
    if (!$db->inTransaction()) throw new LogicException('Partneränderungen benötigen eine Transaktion.');
    $q=$db->prepare('SELECT id FROM standorte WHERE id=?'.($allowInactive?'':' AND aktiv=1').' FOR UPDATE');
    $q->execute([$site]);
    if (!$q->fetchColumn()) throw new Qm8dPartnerException('Der Standort ist nicht verfügbar.');
}
function qm8d_partner_find(PDO $db,int $site,string $type,string $key,bool $lock=false): ?array {
    $q=$db->prepare('SELECT id,standort_id,partner_type,name,name_key,active,merged_into_id,revision FROM qm8d_partner_catalog WHERE standort_id=? AND partner_type=? AND name_key=?'.($lock?' FOR UPDATE':''));
    $q->execute([$site,$type,$key]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}
function qm8d_partner_by_id(PDO $db,int $site,string $type,string $id): ?array {
    $q=$db->prepare('SELECT id,standort_id,partner_type,name,name_key,active,merged_into_id,revision FROM qm8d_partner_catalog WHERE id=? AND standort_id=? AND partner_type=? FOR UPDATE');
    $q->execute([$id,$site,$type]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}
function qm8d_partner_active_canonical(PDO $db,int $site,string $type,?array $row): ?array {
    if (!$row) return null;
    if ($row['merged_into_id']!==null) $row=qm8d_partner_by_id($db,$site,$type,(string)$row['merged_into_id']);
    return $row && $row['merged_into_id']===null && (int)$row['active']===1 ? $row : null;
}
/** Speichert neue Namen nur nach ausdrücklichem Ja. Historische Namen bleiben erhalten. */
function qm8d_partner_resolve(PDO $db,array $post,int $site,string $type,int $actor,?array $old=null): array {
    if (!$db->inTransaction()) throw new LogicException('Partnerübernahme benötigt eine Transaktion.');
    $site=qm8d_partner_scope($site); $type=qm8d_partner_type($type);
    if ($actor<=0) throw new Qm8dPartnerException('Ungültiger Benutzer.');
    qm8d_partner_lock_site($db,$site,$old!==null);
    $choice=qm8d_partner_scalar($post,'partner_choice','legacy');
    $keep=qm8d_partner_scalar($post,'partner_keep','no');
    if (!in_array($keep,['yes','no'],true)) throw new Qm8dPartnerException('Bitte Ja oder Nein zur Übernahme auswählen.');
    if ($choice!=='other' && $choice!=='legacy') {
        if (!preg_match('/^[1-9][0-9]{0,18}$/D',$choice)) throw new Qm8dPartnerException('Bitte einen Partner auswählen.');
        if ($keep==='yes') throw new Qm8dPartnerException('Ungültige Partnerauswahl.');
        $row=qm8d_partner_by_id($db,$site,$type,$choice);
        if (!$row || $row['merged_into_id']!==null || (int)$row['active']!==1) throw new Qm8dPartnerException('Dieser Partner wurde geändert oder deaktiviert. Bitte Seite neu laden und erneut auswählen.');
        return ['name'=>(string)$row['name'],'saved'=>false];
    }
    if ($choice==='other' && !array_key_exists('partner_keep',$post)) throw new Qm8dPartnerException('Bitte entscheiden, ob der Name in die Auswahlliste übernommen werden soll.');
    if ($choice==='legacy' && $keep==='yes') throw new Qm8dPartnerException('Bitte die aktuelle Partnerauswahl verwenden.');
    $raw=qm8d_partner_scalar($post,'partner_name');
    if ($keep==='no' && $old!==null && $type===(string)($old['claim_type']??'') && $raw===(string)($old['partner_name']??'') && $raw!=='') return ['name'=>$raw,'saved'=>false];
    $name=qm8d_partner_normalize($raw);
    $key=qm8d_partner_key($db,$name);
    $found=qm8d_partner_find($db,$site,$type,$key,true);
    if ($found) {
        $canonical=qm8d_partner_active_canonical($db,$site,$type,$found);
        if ($canonical) return ['name'=>(string)$canonical['name'],'saved'=>false];
        if ($keep==='yes') throw new Qm8dPartnerException('Dieser Partner ist deaktiviert oder einem deaktivierten Partner zugeordnet. Bitte Administration informieren.');
        return ['name'=>$name,'saved'=>false];
    }
    if ($keep==='yes') {
        $q=$db->prepare('INSERT INTO qm8d_partner_catalog (standort_id,partner_type,name,name_key,created_by) VALUES (?,?,?,?,?)');
        $q->execute([$site,$type,$name,$key,$actor]);
        return ['name'=>$name,'saved'=>true];
    }
    return ['name'=>$name,'saved'=>false];
}

/** Nur die für dieses Konto freigegebenen Standortlisten gelangen in das HTML. */
function qm8d_partner_catalog_data(PDO $db,array $siteMap): array {
    $allowed=[];
    foreach ($siteMap as $key=>$site) {
        $site=(int)$site;
        if ($site>0 && locations_enabled() && can_access_location_id($site)) $allowed[(string)$key]=$site;
    }
    $rowsBySite=[];
    $ids=array_values(array_unique(array_values($allowed)));
    if ($ids) {
        $q=$db->prepare('SELECT id,standort_id,partner_type,name FROM qm8d_partner_catalog WHERE standort_id IN ('.implode(',',array_fill(0,count($ids),'?')).') AND active=1 AND merged_into_id IS NULL ORDER BY name,id');
        $q->execute($ids);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rowsBySite[(int)$row['standort_id']][(string)$row['partner_type']][]=['id'=>(string)$row['id'],'name'=>(string)$row['name']];
        }
    }
    $out=[];
    foreach ($allowed as $key=>$site) $out[$key]=$rowsBySite[$site]??new stdClass();
    return $out;
}

function qm8d_partner_widget(PDO $db,array $siteMap,string $initialSite,string $initialType,string $oldName='',string $siteSelectId=''): void {
    $esc=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    try {
        $catalog=json_encode((object)qm8d_partner_catalog_data($db,$siteMap),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    } catch (Throwable $ex) {
        error_log('8D Partnerliste: '.$ex->getMessage());
        echo '<div class="alert alert-warning mb-2">Partnerliste nicht verfügbar. Bitte SQL 09 und 10 sowie Datenbankverbindung prüfen.</div>';
        echo '<input class="form-control" name="partner_name" required maxlength="190" value="'.$esc($oldName).'">';
        return;
    }
    ?>
    <div data-qm8d-partner-widget data-catalog="<?= $esc($catalog) ?>" data-initial-site="<?= $esc($initialSite) ?>" data-initial-type="<?= $esc($initialType) ?>" data-site-select="<?= $esc($siteSelectId) ?>" data-old-name="<?= $esc($oldName) ?>">
        <select class="form-select d-none" name="partner_choice" data-partner-choice aria-label="Kunde / Lieferant / interner Bereich" hidden disabled></select>
        <div data-partner-other>
            <input class="form-control" name="partner_name" data-partner-name required maxlength="<?= max(180,preg_match_all('/./us',$oldName)?:0) ?>" value="<?= $esc($oldName) ?>" placeholder="z. B. VW Hannover">
            <div class="mt-2 border rounded p-2 d-none" data-partner-save hidden>
                <div class="fw-semibold small mb-1" data-partner-question>Als festen Partner übernehmen?</div>
                <label class="form-check form-check-inline mb-0"><input type="radio" class="form-check-input" name="partner_keep" value="yes" disabled> <span class="form-check-label">Ja</span></label>
                <label class="form-check form-check-inline mb-0"><input type="radio" class="form-check-input" name="partner_keep" value="no" disabled> <span class="form-check-label">Nein</span></label>
                <div class="form-text">Bei Ja erscheint der Name nach dem Speichern in der Auswahlliste dieses Standorts.</div>
            </div>
        </div>
        <noscript><div class="form-text">Für die gespeicherte Auswahlliste JavaScript aktivieren.</div></noscript>
    </div>
    <?php
}
