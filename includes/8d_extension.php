<?php
/** 8D v1.2: Zusatzfelder getrennt vom bestehenden claims-/QM-Schema. */
declare(strict_types=1);

function eightd_rows(PDO $db, string $query, array $params = []): array {
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Betriebsnummer ist vom unveraenderlichen technischen Bereichscode getrennt. */
function eightd_business_code_ready(PDO $db): bool {
    try {
        $stmt = $db->query("SHOW COLUMNS FROM qm8d_service_areas LIKE 'business_code'");
        return $stmt !== false && $stmt->fetch(PDO::FETCH_ASSOC) !== false;
    } catch (Throwable $e) { return false; }
}
function eightd_business_code_value($raw): ?string {
    if (!is_string($raw)) throw new InvalidArgumentException('Ungültige Betriebsnummer.');
    $raw = trim($raw);
    if ($raw === '') return null;
    if (strlen($raw)>20 || !preg_match('/^[0-9]+-[0-9]{3}-[0-9]{4}$/D',$raw)) {
        throw new InvalidArgumentException('Betriebsnummer bitte im Format 1-077-0098 eingeben.');
    }
    return $raw;
}
function eightd_catalog(PDO $db): array {
    $sites = eightd_rows($db, 'SELECT id,code,name FROM qm8d_site_units WHERE active=1 ORDER BY sort_order,name');
    $hasBusinessCode = eightd_business_code_ready($db);
    $areaLabel = $hasBusinessCode
        ? "CASE WHEN a.business_code IS NULL OR a.business_code = '' THEN a.name ELSE CONCAT(a.business_code, ' · ', a.name) END AS name"
        : 'a.name';
    $areas = eightd_rows($db, 'SELECT a.id,a.site_id,'.$areaLabel.',a.is_summary'.($hasBusinessCode ? ',a.business_code' : '').' FROM qm8d_service_areas a JOIN qm8d_site_units s ON s.id=a.site_id WHERE a.active=1 AND s.active=1 ORDER BY '.($hasBusinessCode ? 'a.business_code IS NULL,a.business_code,a.name,a.id' : 'a.id'));
    $categories = eightd_rows($db, 'SELECT code,name,is_legacy FROM qm8d_error_categories WHERE active=1 ORDER BY sort_order,name');
    $patterns = eightd_rows($db, 'SELECT p.code,p.name,p.category_code FROM qm8d_error_patterns p JOIN qm8d_error_categories c ON c.code=p.category_code WHERE p.active=1 AND c.active=1 ORDER BY p.sort_order,p.name');
    $processes = eightd_rows($db, 'SELECT code,name FROM qm8d_process_areas WHERE active=1 AND legacy_only=0 ORDER BY sort_order,name');
    $causes = eightd_rows($db, 'SELECT code,name FROM qm8d_root_cause_categories WHERE active=1 AND legacy_only=0 ORDER BY sort_order,name');
    $siteCategories = eightd_rows($db, 'SELECT site_id,category_code FROM qm8d_site_category_config WHERE enabled=1');
    return compact('sites', 'areas', 'categories', 'patterns', 'processes', 'causes', 'siteCategories');
}


/** Berechtigungen werden ausschließlich durch den vorhandenen Standort verwaltet. */
function eightd_site_location_map(PDO $db): array {
    return eightd_rows($db, 'SELECT site_id,standort_id FROM qm8d_site_location_map');
}
function eightd_allowed_sites(PDO $db, array $sites, array $allowedLocations, bool $enabled): array {
    if (!$enabled) return $sites;
    $allowed = array_map('intval', array_column($allowedLocations, 'id'));
    $map = [];
    foreach (eightd_site_location_map($db) as $row) $map[(int)$row['site_id']] = (int)$row['standort_id'];
    $out = [];
    foreach ($sites as $site) {
        $location = $map[(int)$site['id']] ?? 0;
        if ($location > 0 && in_array($location, $allowed, true)) {
            $site['standort_id'] = $location;
            $out[] = $site;
        }
    }
    return $out;
}
function eightd_resolve_location(PDO $db, int $siteId, array $allowedLocations, bool $enabled): ?int {
    if (!$enabled) return null;
    $stmt = $db->prepare('SELECT m.standort_id FROM qm8d_site_location_map m JOIN qm8d_site_units s ON s.id=m.site_id WHERE m.site_id=? AND s.active=1');
    $stmt->execute([$siteId]);
    $location = (int)$stmt->fetchColumn();
    if ($location <= 0 || !in_array($location, array_map('intval', array_column($allowedLocations, 'id')), true)) {
        throw new InvalidArgumentException('Das Werk ist keinem für dich freigegebenen Standort zugeordnet. Bitte Administration prüfen.');
    }
    return $location;
}
/** Einheitliche Meldekanäle für Erfassung, Detailansicht und Bericht.
 * Der bisherige Code email bleibt unverändert für historische Fälle.
 */
function eightd_notification_channels(): array {
    return [
        'email_customer'=>'E-Mail vom Kunden',
        'email_supplier'=>'E-Mail vom Lieferanten',
        'email'=>'E-Mail (sonstige / nicht näher zugeordnet)',
        'phone'=>'Telefon',
        'customer_portal'=>'Kundenportal',
        'internal_detection'=>'Interne Feststellung',
        'workbench'=>'Workbench',
        'other'=>'Sonstiges',
    ];
}
function eightd_causer_options(): array {
    return ['unknown'=>'Noch ungeklärt','own_area'=>'Eigener Leistungsbereich / Abteilung','other_internal'=>'Anderer interner Bereich','customer'=>'Kunde','supplier'=>'Lieferant','service_provider'=>'Externer Dienstleister','carrier'=>'Spedition / Transportdienstleister','other'=>'Sonstige beteiligte Organisation'];
}
function eightd_causer_label(?string $value): string {
    $value = (string)$value;
    if ($value === '') return 'Noch ungeklärt';
    return eightd_causer_options()[$value] ?? 'Historische Angabe (nicht angezeigt)';
}
function eightd_risk_labels(): array {
    return ['occupational_safety'=>'Sicherheitsrelevanz','hazardous_substances'=>'Gefahrstoffrelevanz','dangerous_goods'=>'Gefahrgutrelevanz','environmental_impact'=>'Umweltrelevanz','product_release'=>'Produktaustritt'];
}
function eightd_risk_label($value): string {
    return $value === null || $value === '' ? 'Noch ungeklärt' : ((int)$value === 1 ? 'Ja' : 'Nein');
}
function eightd_risk_legacy_pending(array $row, string $kind): bool {
    $keys = $kind === 'safety' ? ['occupational_safety','hazardous_substances','dangerous_goods'] : ['environmental_impact','product_release'];
    if (empty($row[$kind.'_relevant'])) return false;
    $values = array_map(static fn($k)=>$row[$k]??null,$keys);
    return in_array(null,$values,true) && !in_array('1',array_map('strval',$values),true);
}
function eightd_risk_options($selected = null): string {
    return eightd_option_html([['code'=>'','name'=>'Noch ungeklärt'],['code'=>'1','name'=>'Ja'],['code'=>'0','name'=>'Nein']], 'code','name',(string)$selected,false);
}
function eightd_risk_values(array $input, ?array $previous): array {
    $values=[];
    foreach (eightd_risk_labels() as $key=>$label) {
        $v = array_key_exists($key,$input) ? $input[$key] : ($previous[$key] ?? null);
        if (!in_array($v,[null,'','0','1',0,1],true)) throw new InvalidArgumentException('Ungültige Bewertung: '.$label);
        $values[$key] = $v === null || $v === '' ? null : (int)$v;
    }
    foreach (['safety_relevant'=>['occupational_safety','hazardous_substances','dangerous_goods'],'environment_relevant'=>['environmental_impact','product_release']] as $oldKey=>$keys) {
        $parts=array_map(static fn($k)=>$values[$k],$keys);
        // Alte positive Sammelbewertung bleibt bestehen, solange noch nicht alle Einzelpunkte geklärt sind.
        $values[$oldKey] = (int)(in_array(1,$parts,true) || (in_array(null,$parts,true) && !empty($previous[$oldKey])));
    }
    return $values;
}

function eightd_option_html(array $rows, string $key, string $label, string $selected = '', bool $blank = true): string {
    $result = $blank ? '<option value="">Bitte auswählen</option>' : '';
    $foundSelected = false;
    foreach ($rows as $row) {
        $value = (string)$row[$key];
        $foundSelected = $foundSelected || ($value === $selected);
        $result .= '<option value="'.htmlspecialchars($value, ENT_QUOTES, 'UTF-8').'"'.($value===$selected?' selected':'').'>'.htmlspecialchars((string)$row[$label], ENT_QUOTES, 'UTF-8').'</option>';
    }
    // Vorhandene, zwischenzeitlich deaktivierte Codes nicht beim Bearbeiten verlieren.
    if ($selected !== '' && !$foundSelected) {
        $safe = htmlspecialchars($selected, ENT_QUOTES, 'UTF-8');
        $result .= '<option value="'.$safe.'" selected>'.$safe.' (bisheriger Wert – deaktiviert)</option>';
    }
    return $result;
}

function eightd_valid_choice(PDO $db, string $table, string $code): bool {
    $allowed = ['qm8d_error_categories','qm8d_error_patterns','qm8d_process_areas','qm8d_root_cause_categories'];
    if (!in_array($table,$allowed,true)) { throw new LogicException('Ungültige Tabelle'); }
    $stmt = $db->prepare("SELECT 1 FROM $table WHERE code=? AND active=1");
    $stmt->execute([$code]);
    return (bool)$stmt->fetchColumn();
}

/** Fachliche Bewertung und Genehmigung sind unabhängig voneinander. */
function eightd_decision_definitions(): array {
    return [
        'justification_status'=>['reason'=>'justification_reason','label'=>'Ist gerechtfertigt?','reason_label'=>'Begründung zur fachlichen Bewertung'],
        'approval_status'=>['reason'=>'approval_reason','label'=>'Ist genehmigt?','reason_label'=>'Begründung zur Genehmigung'],
    ];
}
function eightd_decision_labels(): array {
    return ['open'=>'Offen','yes'=>'Ja','no'=>'Nein'];
}
function eightd_decision_values(array $input, ?array $previous = null): array {
    $values=[];
    foreach (eightd_decision_definitions() as $key=>$def) {
        $reasonKey=$def['reason'];
        // Alte Formulare ohne diese Felder dürfen bestehende Bewertungen nicht überschreiben.
        $submitted=array_key_exists($key,$input);
        $status=$submitted ? $input[$key] : ($previous[$key]??'open');
        if (!is_string($status) || !isset(eightd_decision_labels()[$status])) {
            throw new InvalidArgumentException('Ungültige Bewertung: '.$def['label']);
        }
        $reason=$submitted ? ($input[$reasonKey]??'') : ($previous[$reasonKey]??'');
        if (!is_string($reason)) throw new InvalidArgumentException('Ungültige Begründung: '.$def['label']);
        $reason=trim($reason);
        if ($status==='open') {
            $reason=null;
        } else {
            if ($reason==='') throw new InvalidArgumentException('Bitte eine Begründung angeben: '.$def['label']);
            // Auch ohne mbstring ist die Bytegrenze eines TEXT-Feldes sicher eingehalten.
            $length=function_exists('mb_strlen') ? mb_strlen($reason,'UTF-8') : strlen($reason);
            if ($length>4000) throw new InvalidArgumentException('Begründung zu lang (max. 4000 Zeichen): '.$def['label']);
        }
        $values[$key]=$status;
        $values[$reasonKey]=$reason;
    }
    return $values;
}
function eightd_decision_schema_present(array $row): bool {
    foreach (eightd_decision_definitions() as $key=>$def) {
        if (!array_key_exists($key,$row) || !array_key_exists($def['reason'],$row)) return false;
    }
    return true;
}
function eightd_require_decision_schema(PDO $db): void {
    $stmt=$db->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='qm8d_claim_details' AND COLUMN_NAME IN ('justification_status','justification_reason','approval_status','approval_reason')");
    $stmt->execute();
    if (count($stmt->fetchAll(PDO::FETCH_COLUMN))!==4) {
        throw new InvalidArgumentException('Die SQL-Erweiterung 06_8d_bewertung_genehmigung.sql fehlt. Bitte zuerst die Datenbank aktualisieren.');
    }
}
function eightd_decision_fields_html(string $prefix, array $row = []): string {
    $esc=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $html='';
    foreach (eightd_decision_definitions() as $key=>$def) {
        $status=(string)($row[$key]??'open');
        $reason=(string)($row[$def['reason']]??'');
        $id=$prefix.'_'.$key;
        $reasonId=$prefix.'_'.$def['reason'];
        $html.='<div class="col-12 col-md-6" data-eightd-decision><div class="border rounded p-3 h-100">';
        $html.='<label class="form-label fw-bold" for="'.$esc($id).'">'.$esc($def['label']).'</label>';
        $html.='<select class="form-select" data-eightd-decision-status id="'.$esc($id).'" name="'.$esc($key).'" required>';
        foreach (eightd_decision_labels() as $code=>$label) {
            $html.='<option value="'.$esc($code).'"'.($code===$status?' selected':'').'>'.$esc($label).'</option>';
        }
        $html.='</select><div class="mt-3" data-eightd-decision-reason>';
        $html.='<label class="form-label" for="'.$esc($reasonId).'">'.$esc($def['reason_label']).' <span aria-hidden="true">*</span></label>';
        $html.='<textarea class="form-control" id="'.$esc($reasonId).'" name="'.$esc($def['reason']).'" rows="3" maxlength="4000" placeholder="Bei Ja oder Nein bitte begründen."'.($status!=='open'?' required':'').'>'.$esc($reason).'</textarea>';
        $html.='</div></div></div>';
    }
    return $html;
}

function eightd_validate(PDO $db, array $input, ?array $previous = null): array {
    $get = static function (string $field, int $limit = 180) use ($input): string {
        $value = $input[$field] ?? '';
        if (!is_string($value)) { throw new InvalidArgumentException('Ungültige Eingabe: '.$field); }
        $value = trim($value);
        if ((function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value)) > $limit) { throw new InvalidArgumentException('Eingabe zu lang: '.$field); }
        return $value;
    };
    $site = (int)($input['site_unit_id'] ?? 0);
    $area = (int)($input['service_area_id'] ?? 0);
    $stmt = $db->prepare('SELECT 1 FROM qm8d_service_areas a JOIN qm8d_site_units s ON s.id=a.site_id WHERE a.id=? AND a.site_id=? AND a.active=1 AND s.active=1');
    $stmt->execute([$area,$site]);
    $areaAvailable = (bool)$stmt->fetchColumn();
    $sameHistoricalArea = $previous !== null
        && (int)($previous['site_unit_id'] ?? 0) === $site
        && (int)($previous['service_area_id'] ?? 0) === $area;
    if (!$site || !$area || (!$areaAvailable && !$sameHistoricalArea)) {
        throw new InvalidArgumentException('Bitte einen gültigen Standort und Leistungsbereich auswählen.');
    }
    $ref = $get('case_reference_type',16);
    if (!in_array($ref,['article','incident'],true)) {throw new InvalidArgumentException('Ungültiger Vorfallbezug.');}
    $impact = $get('customer_impact',16);
    if (!in_array($impact,['yes','no','unknown'],true)) {throw new InvalidArgumentException('Ungültige Kundenbetroffenheit.');}
    $channel = $get('notification_channel',32);
    if (!array_key_exists($channel, eightd_notification_channels())) {throw new InvalidArgumentException('Ungültiger Meldekanal.');}
    // Historische Verantwortlichkeit bleibt unverändert; keine Umdeutung alter Statuswerte.
    $resp = $previous['responsibility_status'] ?? 'open';
    $decisions = eightd_decision_values($input,$previous);

    $category = $get('error_category',80);
    $pattern = $get('error_pattern',80);
    $process = $get('process_area',80);
    $cause = $get('root_cause_category',80) ?: 'unklar';
    if ($category !== '') {
        $grandfathered = $previous !== null
            && (string)($previous['error_category'] ?? '') === $category
            && (int)($previous['site_unit_id'] ?? 0) === $site;
        if (!eightd_valid_choice($db, 'qm8d_error_categories', $category) && !$grandfathered) {
            throw new InvalidArgumentException('Unbekannte Fehlerkategorie.');
        }
        $enabled = $db->prepare('SELECT 1 FROM qm8d_site_category_config WHERE site_id=? AND category_code=? AND enabled=1');
        $enabled->execute([$site,$category]);
        if (!$enabled->fetchColumn() && !$grandfathered) {
            throw new InvalidArgumentException('Fehlerkategorie für diesen Standort nicht freigegeben.');
        }
    }
    if ($pattern !== '') {
        $stmt = $db->prepare('SELECT 1 FROM qm8d_error_patterns WHERE code=? AND category_code=? AND active=1');
        $stmt->execute([$pattern,$category]);
        $validPattern = (bool)$stmt->fetchColumn();
        $oldPattern = $previous !== null && (string)($previous['error_pattern'] ?? '') === $pattern
            && (string)($previous['error_category'] ?? '') === $category
            && (int)($previous['site_unit_id'] ?? 0) === $site;
        if (!$validPattern && !$oldPattern) {throw new InvalidArgumentException('Fehlerbild passt nicht zur Fehlerkategorie.');}
    }
    if ($process!=='' && !eightd_valid_choice($db,'qm8d_process_areas',$process) && (string)($previous['process_area'] ?? '') !== $process) {throw new InvalidArgumentException('Unbekannter Prozessbereich.');}
    if (!eightd_valid_choice($db,'qm8d_root_cause_categories',$cause) && (string)($previous['root_cause_category'] ?? '') !== $cause) {throw new InvalidArgumentException('Unbekannte Ursachenkategorie.');}
    $eventAt = $get('event_at',24);
    if ($eventAt !== '') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i',$eventAt);
        if (!$date || $date->format('Y-m-d\\TH:i') !== $eventAt) {throw new InvalidArgumentException('Ungültiger Vorfallzeitpunkt.');}
        $eventAt = $date->format('Y-m-d H:i:s');
    }
    if (trim($get('problem_description',20000))==='') {throw new InvalidArgumentException('Bitte den Vorfall in Abschnitt 4 beschreiben.');}
    if ($ref === 'article' && $get('article_number',120)==='') {throw new InvalidArgumentException('Bei Artikelbezug ist eine Artikelnummer erforderlich.');}
    if ($impact === 'yes') {
        // Kundenauswirkung hat Vorrang bei der formalen Reklamationsart.
        $claimType = 'customer';
    } else {
        $claimType = $get('claim_type',16);
    }
    if (!in_array($claimType, ['customer','supplier','internal'], true)) {throw new InvalidArgumentException('Ungültige Reklamationsart.');}
    if ($claimType === 'customer' && $impact === 'no') {throw new InvalidArgumentException('Kundenreklamation benötigt Kundenbetroffenheit Ja oder Ungeklärt.');}
    $causer = $get('suspected_causer') ?: 'unknown';
    if ($causer === 'legacy' && $previous !== null && !empty($previous['suspected_causer']) && !isset(eightd_causer_options()[$previous['suspected_causer']])) {
        $causer = $previous['suspected_causer']; // nicht anzeigen oder als neue Eingabe zulassen
    } elseif (!isset(eightd_causer_options()[$causer])) {
        throw new InvalidArgumentException('Bitte eine Organisation bzw. einen Bereich als möglichen Verursacher auswählen (keine Personennamen).');
    }
    $risks = eightd_risk_values($input,$previous);
    return array_merge([
        'claim_type'=>$claimType,
        'site_unit_id'=>$site,
        'service_area_id'=>$area,
        'case_reference_type'=>$ref,
        'customer_impact'=>$impact,
        'notification_channel'=>$channel,
        'notified_by'=>$get('notified_by'),
        'involved_party'=>$get('involved_party'),
        'external_incident_id'=>$get('external_incident_id',120),
        'article_reference'=>$ref === 'article' ? $get('article_reference',120) : '',
        'delivery_note'=>$ref === 'article' ? $get('delivery_note',120) : '',
        'event_at'=>$eventAt ?: null,
        'event_location'=>$get('event_location'),
        'impact_description'=>$get('impact_description',20000),
        'reporter_name'=>$get('reporter_name'),
        'suspected_causer'=>$causer,
        'responsibility_status'=>$resp,
        'immediate_action'=>$get('immediate_action',20000),
        // Keine neue Eingabe; Altbestände bei jeder Bearbeitung unverändert bewahren.
        'evidence_notes'=>$previous['evidence_notes'] ?? null,
        'error_category'=>$category,
        'error_pattern'=>$pattern,
        'process_area'=>$process,
        'root_cause_category'=>$cause,
    ],$risks,$decisions);
}

function eightd_save_claim(PDO $db, int $claimId, array $validated): void {
    $fields = [
        'site_unit_id','service_area_id','case_reference_type','customer_impact','notification_channel',
        'notified_by','involved_party','external_incident_id','article_reference','delivery_note','event_at','event_location',
        'impact_description','reporter_name','suspected_causer','responsibility_status',
        'justification_status','justification_reason','approval_status','approval_reason',
        'immediate_action','evidence_notes','safety_relevant','environment_relevant',
        'occupational_safety','hazardous_substances','dangerous_goods','environmental_impact','product_release',
        'error_category','error_pattern','process_area','root_cause_category'
    ];
    $columns = implode(',',array_map(static fn(string $x):string=>'`'.$x.'`',$fields));
    $placeholders = implode(',',array_fill(0,count($fields)+1,'?'));
    $sql='INSERT INTO qm8d_claim_details(claim_id,'.$columns.') VALUES ('.$placeholders.')';
    $values = [$claimId];
    foreach ($fields as $field) {$values[] = $validated[$field];}
    $db->prepare($sql)->execute($values);
}

/** Der Legacy-QM-Helper kennt neue Codes moeglicherweise noch nicht.
 *  Neue Werte gehen vollstaendig in qm8d_claim_details, Altwerte wie gehabt ins QM.
 */
function eightd_legacy_qm_post(array $post): array {
    $legacy = [
        'error_category'=>['etikett_kennzeichnung','menge_fehlmenge','falscher_artikel','verpackung_beschaedigt','transport','dokumentation','materialqualitaet','liefertermin','prozess_system','sonstiges'],
        'error_pattern'=>['falsches_etikett','etikett_fehlt','falsche_kennzeichnung','falsche_menge','fehlmenge','falscher_artikel','falsche_charge','beschaedigte_verpackung','transportschaden','dokument_fehlt','falsche_dokumente','material_beschaedigt','massabweichung','prozess_nicht_eingehalten','systemfehler','sonstiges'],
        'process_area'=>['wareneingang','lager','kommissionierung','warenausgang','transport','dokumentation','qualitaetspruefung','lieferant','kunde','intern','sonstiges'],
        'root_cause_category'=>['mensch','methode_prozess','maschine_technik','material','messung_pruefung','lieferant','system_it','umgebung','unklar','sonstiges']
    ];
    foreach ($legacy as $key=>$list) {
        if (!in_array((string)($post[$key] ?? ''),$list,true)) {$post[$key]='';}
    }
    return $post;
}

/** Lädt die erweiterten Vorfalldaten eines bereits zugriffsgeprüften Falls.
 * Aufrufer muss require_claim_access($claimId) vorher ausführen.
 * Historische Fälle ohne Erweiterungsdatensatz liefern null.
 */
function eightd_claim_detail(PDO $db, int $claimId): ?array {
    if ($claimId <= 0) return null;
    $stmt = $db->prepare('SELECT d.*, s.name AS site_name, a.name AS area_name
        FROM qm8d_claim_details d
        LEFT JOIN qm8d_site_units s ON s.id = d.site_unit_id
        LEFT JOIN qm8d_service_areas a ON a.id = d.service_area_id
        WHERE d.claim_id = ? LIMIT 1');
    $stmt->execute([$claimId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}
