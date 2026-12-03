<?php
/** 8D v1.6.5: kontrollierter Import der Betriebsnummern (nur Admin-Aufrufer). */
declare(strict_types=1);

function eightd_business_sources(): array {
    return require __DIR__.'/8d_business_source.php';
}
function eightd_business_norm(string $value): string {
    $value = trim(preg_replace('/\s+/u',' ',$value) ?? $value);
    if (function_exists('mb_strtolower')) return mb_strtolower($value,'UTF-8');
    return strtolower(strtr($value,['Ä'=>'ä','Ö'=>'ö','Ü'=>'ü','ẞ'=>'ß']));
}
function eightd_business_key(array $area): string {
    return 'bn_'.str_replace('-','_',$area['number']).'_'.substr(hash('sha256',eightd_business_norm($area['name'])),0,16);
}
function eightd_business_execute(PDO $db,string $sql,array $params=[]): PDOStatement {
    $stmt=$db->prepare($sql);
    if (!$stmt || !$stmt->execute($params)) throw new RuntimeException('Datenbankoperation fehlgeschlagen.');
    return $stmt;
}
function eightd_business_rows(PDO $db,string $sql,array $params=[]): array {
    return eightd_business_execute($db,$sql,$params)->fetchAll(PDO::FETCH_ASSOC);
}
function eightd_business_snapshot(PDO $db,bool $lock=false): array {
    $suffix=$lock?' FOR UPDATE':'';
    return [
        'sites'=>eightd_business_rows($db,'SELECT id,code,name,active FROM qm8d_site_units ORDER BY id'.$suffix),
        'locations'=>eightd_business_rows($db,'SELECT id,kuerzel,name,aktiv FROM standorte ORDER BY id'.$suffix),
        'maps'=>eightd_business_rows($db,'SELECT site_id,standort_id FROM qm8d_site_location_map ORDER BY site_id'.$suffix),
    ];
}
function eightd_business_index(array $rows,string $key='id'): array {
    $result=[];foreach($rows as $r) $result[(int)$r[$key]]=$r;return $result;
}
function eightd_business_site_candidates(array $source,array $sites): array {
    $codes=array_map('eightd_business_norm',array_merge($source['site_codes'],[$source['new_site_code']]));
    $names=array_map('eightd_business_norm',$source['names']);
    return array_values(array_filter($sites,static fn($r)=>in_array(eightd_business_norm((string)$r['code']),$codes,true)||in_array(eightd_business_norm((string)$r['name']),$names,true)));
}
function eightd_business_location_candidates(array $source,array $locations): array {
    $codes=array_map('eightd_business_norm',array_merge($source['acl_codes'],[$source['new_acl_code']]));
    $names=array_map('eightd_business_norm',$source['names']);
    return array_values(array_filter($locations,static fn($r)=>in_array(eightd_business_norm((string)$r['kuerzel']),$codes,true)||in_array(eightd_business_norm((string)$r['name']),$names,true)));
}
/** Vorschlag ist keine Zuweisung: jede Zeile wird im Admin-Formular bestätigt. */
function eightd_business_suggest(array $source,array $snapshot): array {
    $sites=eightd_business_site_candidates($source,$snapshot['sites']);
    $locs=eightd_business_location_candidates($source,$snapshot['locations']);
    $bySite=eightd_business_index($snapshot['maps'],'site_id');
    $byLoc=eightd_business_index($snapshot['maps'],'standort_id');
    $siteChoice='';$aclChoice='keep';$notes=[];
    if(count($sites)===1 && (int)$sites[0]['active']===1) {
        $siteChoice=(string)$sites[0]['id'];
        $notes[]='Passendes vorhandenes Werk vorgeschlagen.';
    } elseif(count($sites)>0) {
        $notes[]='Mehrdeutige oder deaktivierte Werkszuordnung: bitte prüfen.';
    } elseif(count($locs)>1) {
        $notes[]='Mehrere mögliche Berechtigungsstandorte gefunden. Bitte ausdrücklich prüfen.';
    } elseif(count($locs)===1 && isset($byLoc[(int)$locs[0]['id']])) {
        $notes[]='Passender Berechtigungsstandort ist bereits einem anderen Werk zugeordnet. Bitte das richtige Werk ausdrücklich auswählen oder überspringen.';
    } else {
        $siteChoice='new';
        $notes[]='Kein eindeutiges vorhandenes Werk gefunden; Neuanlage vorgeschlagen.';
    }
    if($siteChoice!=='' && $siteChoice!=='new' && isset($bySite[(int)$siteChoice])) {
        $aclChoice='keep';
        $mapped=(int)$bySite[(int)$siteChoice]['standort_id'];
        if($locs && !in_array($mapped,array_map('intval',array_column($locs,'id')),true)) {
            $siteChoice='';
            $notes[]='Die vorhandene Berechtigungszuordnung weicht vom Standortvorschlag ab. Bitte ausdrücklich prüfen; keine automatische Änderung.';
        } else {
            $notes[]='Vorhandene Berechtigungszuordnung bleibt bestehen.';
        }
    } elseif($siteChoice!=='') {
        if(count($locs)===1 && (int)$locs[0]['aktiv']===1 && !isset($byLoc[(int)$locs[0]['id']])) {
            $aclChoice=(string)$locs[0]['id'];
            $notes[]='Passender unzugeordneter Berechtigungsstandort vorgeschlagen.';
        } elseif(count($locs)===0) {
            $aclChoice='new';
            $notes[]='Neuer Berechtigungsstandort vorgeschlagen; Benutzerrechte und Freigabeprüfer separat einrichten.';
        } else {
            $notes[]='Berechtigungsstandort nicht eindeutig verfügbar. Bestehende Zuordnungen werden nicht umgehängt.';
        }
    }
    return ['site'=>$siteChoice,'acl'=>$aclChoice,'notes'=>$notes];
}
/** Ein alter Datensatz wird nur bei eindeutigem Namen oder bekanntem Import-Schlüssel wiederverwendet. */
function eightd_business_area_plan(array $area,array $existing): array {
    $number=eightd_business_code_value($area['number']);
    if($number===null) throw new InvalidArgumentException('Betriebsnummer fehlt.');
    $name=eightd_business_norm($area['name']);
    $key=eightd_business_key($area);
    $nameMatches=[];$keyMatches=[];
    foreach($existing as $row) {
        if(eightd_business_norm((string)$row['name'])===$name) $nameMatches[]=$row;
        if(eightd_business_norm((string)$row['code'])===eightd_business_norm($key)) $keyMatches[]=$row;
    }
    if(count($nameMatches)>1 || count($keyMatches)>1 || ($nameMatches && $keyMatches && (int)$nameMatches[0]['id']!==(int)$keyMatches[0]['id'])) {
        throw new InvalidArgumentException('Mehrdeutiger vorhandener Leistungsbereich: '.$area['name'].'. Bitte zuerst in den Stammdaten klären.');
    }
    $match=$nameMatches[0]??$keyMatches[0]??null;
    if(!$match) return ['action'=>'insert','code'=>$key,'number'=>$number];
    $old=trim((string)($match['business_code']??''));
    if($old!=='' && $old!==$number) throw new InvalidArgumentException('Leistungsbereich „'.$area['name'].'“ hat bereits die abweichende Betriebsnummer '.$old.'. Keine automatische Überschreibung.');
    return ['action'=>$old===''?'assign':'keep','id'=>(int)$match['id'],'inactive'=>(int)$match['active']!==1,'number'=>$number];
}
function eightd_business_choice($value): string {
    if(!is_string($value)||!preg_match('/^(new|keep|skip|[1-9][0-9]*)$/D',$value)) throw new InvalidArgumentException('Bitte alle Werks- und Standortzuordnungen prüfen.');
    return $value;
}
/** Absichtlich keine Umschlüsselung bestehender Fälle, keine Benutzerrechte und keine Prüferzuweisung. */
function eightd_business_import(PDO $db,array $siteChoices,array $aclChoices): array {
    if(!eightd_business_code_ready($db)||!locations_enabled()) throw new InvalidArgumentException('SQL 11 bzw. die Standortverwaltung fehlt.');
    $sources=eightd_business_sources();
    $stats=['sites'=>0,'locations'=>0,'maps'=>0,'inserted'=>0,'assigned'=>0,'kept'=>0,'inactive'=>0,'skipped'=>0];
    $results=[];$usedSites=[];
    if(!$db->beginTransaction()) throw new RuntimeException('Transaktion konnte nicht gestartet werden.');
    try {
        $snap=eightd_business_snapshot($db,true);
        $sites=eightd_business_index($snap['sites']);$locs=eightd_business_index($snap['locations']);
        $maps=eightd_business_index($snap['maps'],'site_id');$usedLocations=eightd_business_index($snap['maps'],'standort_id');
        foreach($sources as $source) {
            $group=$source['id'];
            $siteChoice=eightd_business_choice($siteChoices[$group]??null);
            if($siteChoice==='skip') {$stats['skipped']+=count($source['areas']);$results[]=$source['name'].' – übersprungen.';continue;}
            $aclChoice=eightd_business_choice($aclChoices[$group]??null);
            if($siteChoice==='keep'||$aclChoice==='skip') throw new InvalidArgumentException('Ungültige Auswahl bei '.$source['name'].'.');
            if($siteChoice==='new') {
                if(eightd_business_site_candidates($source,array_values($sites))) throw new InvalidArgumentException('Für '.$source['name'].' existiert bereits ein mögliches Werk. Bitte vorhandenes Werk auswählen.');
                eightd_business_execute($db,'INSERT INTO qm8d_site_units(code,name,active,sort_order) VALUES (?,?,1,0)',[$source['new_site_code'],$source['name']]);
                $siteId=(int)$db->lastInsertId();
                if($siteId<=0) throw new RuntimeException('Neue Werks-ID fehlt.');
                $sites[$siteId]=['id'=>$siteId,'code'=>$source['new_site_code'],'name'=>$source['name'],'active'=>1];
                eightd_business_execute($db,'INSERT INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT ?,code,is_legacy FROM qm8d_error_categories',[$siteId]);
                $stats['sites']++;
            } else {
                $siteId=(int)$siteChoice;
                if(!isset($sites[$siteId])||(int)$sites[$siteId]['active']!==1) throw new InvalidArgumentException('Werk nicht vorhanden oder deaktiviert: '.$source['name']);
            }
            if(isset($usedSites[$siteId])) throw new InvalidArgumentException('Ein Werk wurde mehrfach ausgewählt. Die Betriebsgruppen müssen getrennt zugeordnet werden.');
            $usedSites[$siteId]=true;
            $oldLoc=(int)($maps[$siteId]['standort_id']??0);
            if($oldLoc>0) {
                if($aclChoice!=='keep' && $aclChoice!==(string)$oldLoc) throw new InvalidArgumentException('Vorhandene Berechtigungszuordnung bei '.$source['name'].' darf nicht überschrieben werden. Bitte „Beibehalten“ wählen.');
            } elseif($aclChoice!=='keep') {
                if($aclChoice==='new') {
                    if(eightd_business_location_candidates($source,array_values($locs))) throw new InvalidArgumentException('Für '.$source['name'].' existiert bereits ein möglicher Berechtigungsstandort. Bitte vorhandenen Standort wählen oder die Zuordnung offenlassen.');
                    eightd_business_execute($db,'INSERT INTO standorte(name,kuerzel,adresse,aktiv) VALUES (?,?,NULL,1)',[$source['name'],$source['new_acl_code']]);
                    $locationId=(int)$db->lastInsertId();
                    if($locationId<=0) throw new RuntimeException('Neue Standort-ID fehlt.');
                    $locs[$locationId]=['id'=>$locationId,'name'=>$source['name'],'kuerzel'=>$source['new_acl_code'],'aktiv'=>1];$stats['locations']++;
                } else {$locationId=(int)$aclChoice;}
                if(!isset($locs[$locationId])||(int)$locs[$locationId]['aktiv']!==1) throw new InvalidArgumentException('Berechtigungsstandort nicht aktiv oder nicht vorhanden: '.$source['name']);
                if(isset($usedLocations[$locationId])) throw new InvalidArgumentException('Berechtigungsstandort ist bereits einem anderen Werk zugeordnet: '.$source['name'].'. Es wird nichts umgehängt.');
                eightd_business_execute($db,'INSERT INTO qm8d_site_location_map(site_id,standort_id) VALUES (?,?)',[$siteId,$locationId]);
                $map=['site_id'=>$siteId,'standort_id'=>$locationId];$maps[$siteId]=$map;$usedLocations[$locationId]=$map;$stats['maps']++;
            }
            $areas=eightd_business_rows($db,'SELECT id,code,name,business_code,active FROM qm8d_service_areas WHERE site_id=? ORDER BY id FOR UPDATE',[$siteId]);
            $groupStats=['insert'=>0,'assign'=>0,'keep'=>0];
            foreach($source['areas'] as $area) {
                $plan=eightd_business_area_plan($area,$areas);
                if($plan['action']==='insert') {
                    eightd_business_execute($db,'INSERT INTO qm8d_service_areas(site_id,code,name,business_code,is_summary,active) VALUES (?,?,?,?,0,1)',[$siteId,$plan['code'],$area['name'],$plan['number']]);
                    $newId=(int)$db->lastInsertId();if($newId<=0) throw new RuntimeException('Neue Leistungsbereichs-ID fehlt.');
                    $areas[]=['id'=>$newId,'code'=>$plan['code'],'name'=>$area['name'],'business_code'=>$plan['number'],'active'=>1];
                    $stats['inserted']++;
                } elseif($plan['action']==='assign') {
                    eightd_business_execute($db,"UPDATE qm8d_service_areas SET business_code=? WHERE id=? AND site_id=? AND (business_code IS NULL OR business_code='')",[$plan['number'],$plan['id'],$siteId]);
                    foreach($areas as &$row) if((int)$row['id']===$plan['id']) $row['business_code']=$plan['number'];unset($row);
                    $stats['assigned']++;
                } else {$stats['kept']++;}
                if(!empty($plan['inactive'])) $stats['inactive']++;
                $groupStats[$plan['action']]++;
            }
            $mapped=(int)($maps[$siteId]['standort_id']??0);
            $results[]=$source['name'].' → '.$sites[$siteId]['name'].' | '.$groupStats['insert'].' neu, '.$groupStats['assign'].' Nummer ergänzt, '.$groupStats['keep'].' vorhanden | '.($mapped>0 ? 'Berechtigungsstandort: '.($locs[$mapped]['name']??('ID '.$mapped)).(!empty($locs[$mapped]['aktiv'])?'':' (inaktiv oder nicht vorhanden)') : 'Berechtigungszuordnung noch offen');
        }
        if(!$db->commit()) throw new RuntimeException('Speichern fehlgeschlagen.');
        return ['stats'=>$stats,'results'=>$results];
    } catch(Throwable $e) {
        if($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
