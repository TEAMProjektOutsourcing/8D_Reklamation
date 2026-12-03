-- 8D Erweiterung v1.0 / 03.11.2026, MySQL 8+ / MariaDB 10.5+
-- Vorher Datenbankbackup anlegen. Keine vorhandenen claims-Spalten werden veraendert.
CREATE TABLE IF NOT EXISTS qm8d_site_units (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(80) NOT NULL UNIQUE,
 name VARCHAR(180) NOT NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS qm8d_service_areas (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 site_id INT UNSIGNED NOT NULL,
 code VARCHAR(80) NOT NULL,
 name VARCHAR(160) NOT NULL,
 is_summary TINYINT(1) NOT NULL DEFAULT 0,
 active TINYINT(1) NOT NULL DEFAULT 1,
 UNIQUE KEY u_site_code(site_id,code),
 KEY idx_site(site_id),
 CONSTRAINT fk_8d_area_site FOREIGN KEY (site_id) REFERENCES qm8d_site_units(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS qm8d_error_categories (
 code VARCHAR(80) NOT NULL PRIMARY KEY,
 name VARCHAR(160) NOT NULL,
 is_legacy TINYINT(1) NOT NULL DEFAULT 0,
 active TINYINT(1) NOT NULL DEFAULT 1,
 sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS qm8d_error_patterns (
 code VARCHAR(80) NOT NULL PRIMARY KEY,
 category_code VARCHAR(80) NOT NULL,
 name VARCHAR(180) NOT NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 sort_order INT NOT NULL DEFAULT 0,
 KEY idx_category(category_code),
 CONSTRAINT fk_8d_pattern_category FOREIGN KEY(category_code) REFERENCES qm8d_error_categories(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS qm8d_process_areas (
 code VARCHAR(80) NOT NULL PRIMARY KEY,
 name VARCHAR(160) NOT NULL,
 legacy_only TINYINT(1) NOT NULL DEFAULT 0,
 active TINYINT(1) NOT NULL DEFAULT 1,
 sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS qm8d_root_cause_categories (
 code VARCHAR(80) NOT NULL PRIMARY KEY,
 name VARCHAR(160) NOT NULL,
 legacy_only TINYINT(1) NOT NULL DEFAULT 0,
 active TINYINT(1) NOT NULL DEFAULT 1,
 sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS qm8d_site_category_config (
 site_id INT UNSIGNED NOT NULL,
 category_code VARCHAR(80) NOT NULL,
 enabled TINYINT(1) NOT NULL DEFAULT 1,
 PRIMARY KEY(site_id,category_code),
 CONSTRAINT fk_8d_config_site FOREIGN KEY(site_id) REFERENCES qm8d_site_units(id),
 CONSTRAINT fk_8d_config_category FOREIGN KEY(category_code) REFERENCES qm8d_error_categories(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS qm8d_claim_details (
 claim_id INT NOT NULL PRIMARY KEY,
 site_unit_id INT UNSIGNED NOT NULL,
 service_area_id INT UNSIGNED NOT NULL,
 case_reference_type VARCHAR(16) NOT NULL DEFAULT 'incident',
 customer_impact VARCHAR(16) NOT NULL DEFAULT 'unknown',
 notification_channel VARCHAR(32) NOT NULL DEFAULT 'other',
 notified_by VARCHAR(180) DEFAULT NULL,
 involved_party VARCHAR(180) DEFAULT NULL,
 external_incident_id VARCHAR(120) DEFAULT NULL,
 article_reference VARCHAR(120) DEFAULT NULL,
 delivery_note VARCHAR(120) DEFAULT NULL,
 event_at DATETIME DEFAULT NULL,
 event_location VARCHAR(180) DEFAULT NULL,
 impact_description TEXT NULL,
 reporter_name VARCHAR(180) DEFAULT NULL,
 suspected_causer VARCHAR(180) DEFAULT NULL,
 responsibility_status VARCHAR(16) NOT NULL DEFAULT 'open',
 immediate_action TEXT NULL,
 evidence_notes TEXT NULL,
 safety_relevant TINYINT(1) NOT NULL DEFAULT 0,
 environment_relevant TINYINT(1) NOT NULL DEFAULT 0,
 error_category VARCHAR(80) DEFAULT NULL,
 error_pattern VARCHAR(80) DEFAULT NULL,
 process_area VARCHAR(80) DEFAULT NULL,
 root_cause_category VARCHAR(80) NOT NULL DEFAULT 'unklar',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY idx_sitearea(site_unit_id,service_area_id),
 KEY idx_category(error_category,error_pattern),
 KEY idx_customer(customer_impact),
 CONSTRAINT fk_8d_claim_site FOREIGN KEY (site_unit_id) REFERENCES qm8d_site_units(id),
 CONSTRAINT fk_8d_claim_area FOREIGN KEY (service_area_id) REFERENCES qm8d_service_areas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- idempotente Stammdaten: kein Ueberschreiben vorhandener Konfigurationen
INSERT IGNORE INTO qm8d_site_units(code,name,sort_order) VALUES ('bayer_iph','Bayer IPH',0);
INSERT IGNORE INTO qm8d_service_areas(site_id,code,name,is_summary) SELECT id,'feststoffabfullung','Feststoffabfüllung',0 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_service_areas(site_id,code,name,is_summary) SELECT id,'copack','CoPack',0 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_service_areas(site_id,code,name,is_summary) SELECT id,'flussigstoffabfullung','Flüssigstoffabfüllung',0 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_units(code,name,sort_order) VALUES ('topas_oberhausen','Topas Oberhausen',10);
INSERT IGNORE INTO qm8d_service_areas(site_id,code,name,is_summary) SELECT id,'abfullung','Abfüllung',0 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_units(code,name,sort_order) VALUES ('tpo_gmbh','TEAMProjekt-Outsourcing GmbH',20);
INSERT IGNORE INTO qm8d_service_areas(site_id,code,name,is_summary) SELECT id,'betriebsmanagement','Betriebsmanagement',0 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_service_areas(site_id,code,name,is_summary) SELECT id,'verwaltung','Verwaltung',0 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_units(code,name,sort_order) VALUES ('lhl_kassel','LHL Kassel',30);
INSERT IGNORE INTO qm8d_service_areas(site_id,code,name,is_summary) SELECT id,'probentransport','Probentransport',0 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_units(code,name,sort_order) VALUES ('celanese_iph','Celanese IPH',40);
INSERT IGNORE INTO qm8d_service_areas(site_id,code,name,is_summary) SELECT id,'granulierung','Granulierung',0 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_service_areas(site_id,code,name,is_summary) SELECT id,'gesamt','Gesamt',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_units(code,name,sort_order) VALUES ('bayer_bergkamen','Bayer Bergkamen',50);
INSERT IGNORE INTO qm8d_service_areas(site_id,code,name,is_summary) SELECT id,'werkstransporte','Werkstransporte',0 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_units(code,name,sort_order) VALUES ('bayer_knapsack','Bayer Knapsack',60);
INSERT IGNORE INTO qm8d_service_areas(site_id,code,name,is_summary) SELECT id,'abfullung','Abfüllung',0 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('etikett_kennzeichnung','Etikett / Kennzeichnung',1,0);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('menge_fehlmenge','Menge / Fehlmenge',1,10);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('falscher_artikel','Falscher Artikel',1,20);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('verpackung_beschaedigt','Verpackung beschädigt',1,30);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('transport','Transport / Handling',1,40);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('dokumentation','Dokumentation / Papiere',1,50);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('materialqualitaet','Materialqualität',1,60);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('liefertermin','Liefertermin / Verzug',1,70);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('prozess_system','Prozess / System',1,80);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('sonstiges','Sonstiges',1,90);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('verunreinigung','Verunreinigung / Vermischung',0,100);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('dichtheit_austritt','Dichtheit / Produktaustritt',0,110);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('abfuellung_umpackung','Abfüllung / Umpackung',0,120);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('lagerbedingungen','Lagerbedingungen / Haltbarkeit',0,130);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('bestand_rueckverfolgbar','Bestand / Rückverfolgbarkeit',0,140);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('sperrung_freigabe','Sperrung / Freigabe',0,150);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('verladung_sicherung','Verladung / Ladungssicherung',0,160);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('reinigung_sauberkeit','Reinigung / Sauberkeit',0,170);
INSERT IGNORE INTO qm8d_error_categories(code,name,is_legacy,sort_order) VALUES ('dienstleistung','Dienstleistung / Auftragsausführung',0,180);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('falsches_etikett','etikett_kennzeichnung','Falsches Etikett / Label',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('etikett_fehlt','etikett_kennzeichnung','Etikett / Label fehlt',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('falsche_kennzeichnung','etikett_kennzeichnung','Falsche Kennzeichnung',20);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('charge_angabe','etikett_kennzeichnung','Chargenangabe falsch / fehlt',30);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('barcode_nicht_lesbar','etikett_kennzeichnung','Barcode nicht lesbar',40);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('gefahrgut_kennzeichnung','etikett_kennzeichnung','Gefahrstoff- / Gefahrgutkennzeichnung fehlerhaft',50);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('falsche_menge','menge_fehlmenge','Falsche Menge',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('fehlmenge','menge_fehlmenge','Fehlmenge',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('uebermenge','menge_fehlmenge','Übermenge',20);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('fuellgewicht','menge_fehlmenge','Falsches Füllgewicht',30);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('tara_falsch','menge_fehlmenge','Falsches Leergewicht / Tara',40);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('falscher_artikel','falscher_artikel','Falscher Artikel',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('falsche_charge','falscher_artikel','Falsche Charge / Version',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('chargen_vermischt','falscher_artikel','Chargen vermischt',20);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('produktvariante_falsch','falscher_artikel','Falsche Produktvariante',30);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('beschaedigte_verpackung','verpackung_beschaedigt','Beschädigte Verpackung',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('bigbag_beschaedigt','verpackung_beschaedigt','Sack / Big Bag beschädigt',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('fass_ibc_beschaedigt','verpackung_beschaedigt','Fass / IBC beschädigt',20);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('falsches_gebinde','verpackung_beschaedigt','Falsches Gebinde',30);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('verschluss_fehler','verpackung_beschaedigt','Verschluss fehlt / fehlerhaft',40);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('palette_beschaedigt','verpackung_beschaedigt','Palette beschädigt',50);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('transportschaden','transport','Transportschaden',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('falsches_fahrzeug','transport','Falsches Fahrzeug beladen',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('ladungssicherung','transport','Ladung unzureichend gesichert',20);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('empfaenger_falsch','transport','Falscher Empfänger',30);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('plombe_fehlt','transport','Plombe fehlt / stimmt nicht überein',40);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('dokument_fehlt','dokumentation','Dokument fehlt',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('falsche_dokumente','dokumentation','Falsche Dokumente',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('pruefzeugnis_fehlt','dokumentation','Prüfzeugnis fehlt / falsch',20);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('reinigungsnachweis_fehlt','dokumentation','Reinigungsnachweis fehlt / falsch',30);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('sdb_falsch','dokumentation','Sicherheitsdatenblatt fehlt / falsche Version',40);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('material_beschaedigt','materialqualitaet','Material beschädigt',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('massabweichung','materialqualitaet','Maßabweichung / Spezifikation nicht erfüllt',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('termin_verzug','liefertermin','Termin überschritten',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('leistung_nicht_rechtzeitig','liefertermin','Leistung verspätet',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('prozess_nicht_eingehalten','prozess_system','Prozess nicht eingehalten',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('systemfehler','prozess_system','Systemfehler / IT-Fehler',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('schnittstellenfehler','prozess_system','Schnittstellenübertragung fehlerhaft',20);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('auftrag_falsch','prozess_system','Auftrag falsch übernommen',30);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('rueckmeldung_fehlt','prozess_system','Rückmeldung fehlt',40);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('sonstiges','sonstiges','Sonstiges',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('fremdkoerper','verunreinigung','Fremdkörper',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('produktruckstaende','verunreinigung','Produktrückstände',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('gebinde_verunreinigt','verunreinigung','Verunreinigtes Gebinde',20);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('produkte_vermischt','verunreinigung','Produkte vermischt',30);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('feuchtigkeit','verunreinigung','Feuchtigkeit eingedrungen',40);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('gebinde_undicht','dichtheit_austritt','Gebinde undicht',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('schlauch_undicht','dichtheit_austritt','Schlauch / Anschluss undicht',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('produkt_verschuttet','dichtheit_austritt','Produkt verschüttet',20);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('produktverlust','dichtheit_austritt','Produktverlust',30);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('produkt_falsch_abgefuellt','abfuellung_umpackung','Falsches Produkt abgefüllt',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('abfuellstelle_falsch','abfuellung_umpackung','Falsche Abfüllstelle verwendet',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('gebinde_nicht_verschlossen','abfuellung_umpackung','Gebinde fehlerhaft verschlossen',20);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('umpackauftrag_unvollstaendig','abfuellung_umpackung','Umpackauftrag unvollständig',30);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('lagervorgabe','lagerbedingungen','Lagervorgabe nicht eingehalten',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('temperaturabweichung','lagerbedingungen','Temperaturabweichung',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('ware_feucht','lagerbedingungen','Ware feucht geworden',20);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('fifo_fefo','lagerbedingungen','FIFO / FEFO nicht eingehalten',30);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('haltbarkeit','lagerbedingungen','Haltbarkeit überschritten',40);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('buchung_falsch','bestand_rueckverfolgbar','Fehlende / falsche Buchung',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('lagerplatz_falsch','bestand_rueckverfolgbar','Falscher Lagerplatz',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('charge_nicht_verfolgbar','bestand_rueckverfolgbar','Charge nicht nachvollziehbar',20);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('bestandsdifferenz','bestand_rueckverfolgbar','Bestandsdifferenz',30);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('gesperrt_verwendet','sperrung_freigabe','Gesperrte Ware verwendet / verladen',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('freigabe_fehlt','sperrung_freigabe','Freigabe fehlt',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('sperrkennzeichnung_fehlt','sperrung_freigabe','Sperrkennzeichnung fehlt',20);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('pruefstatus_falsch','sperrung_freigabe','Prüfstatus falsch',30);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('verladung_falsch','verladung_sicherung','Falsches Fahrzeug / Ziel beladen',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('ladung_ungenuegend','verladung_sicherung','Ladung unzureichend gesichert',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('plombe_abweichend','verladung_sicherung','Plombe fehlt / abweichend',20);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('reinigung_fehlend','reinigung_sauberkeit','Reinigung nicht durchgeführt',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('reinigung_mangelhaft','reinigung_sauberkeit','Reinigung unzureichend',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('reinigungsnachweis','reinigung_sauberkeit','Reinigungsnachweis fehlt',20);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('arbeitsbereich_verschmutzt','reinigung_sauberkeit','Arbeitsbereich verschmutzt',30);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('leistung_nicht_erbracht','dienstleistung','Leistung nicht erbracht',0);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('leistung_falsch','dienstleistung','Leistung unvollständig / falsch ausgeführt',10);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('dienstleistung_verspaetet','dienstleistung','Termin nicht eingehalten',20);
INSERT IGNORE INTO qm8d_error_patterns(code,category_code,name,sort_order) VALUES ('uebergabe_fehlt','dienstleistung','Übergabe fehlt',30);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('wareneingang','Wareneingang',0);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('lager','Lager',10);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('kommissionierung','Kommissionierung',20);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('warenausgang','Warenausgang',30);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('transport','Transport',40);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('dokumentation','Dokumentation',50);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('qualitaetspruefung','Qualitätsprüfung',60);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('lieferant','Lieferant (Altwert)',70);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('kunde','Kunde (Altwert)',80);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('intern','Interner Prozess (Altwert)',90);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('sonstiges','Sonstiges',100);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('entladung','Entladung / Warenübernahme',110);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('abfuellung','Abfüllung / Umfüllung',120);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('umpackung','Umpackung / Konfektionierung',130);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('etikettierung','Etikettierung / Kennzeichnung',140);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('produktionsversorgung','Produktionsversorgung',150);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('verladung','Verladung / Ladungssicherung',160);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('werksverkehr','Werksverkehr / Shuttle',170);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('reinigung','Reinigung',180);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('instandhaltung','Instandhaltung',190);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('entsorgung','Entsorgung / Reststoffhandling',200);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('disposition','Auftragssteuerung / Disposition',210);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('granulierung','Granulierung',220);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('probentransport','Probentransport',230);
INSERT IGNORE INTO qm8d_process_areas(code,name,sort_order) VALUES ('verwaltung','Verwaltung / Betriebsmanagement',240);
INSERT IGNORE INTO qm8d_root_cause_categories(code,name,sort_order) VALUES ('mensch','Mensch / Qualifikation',0);
INSERT IGNORE INTO qm8d_root_cause_categories(code,name,sort_order) VALUES ('methode_prozess','Methode / Prozess',10);
INSERT IGNORE INTO qm8d_root_cause_categories(code,name,sort_order) VALUES ('maschine_technik','Maschine / Technik',20);
INSERT IGNORE INTO qm8d_root_cause_categories(code,name,sort_order) VALUES ('material','Material / Verpackung',30);
INSERT IGNORE INTO qm8d_root_cause_categories(code,name,sort_order) VALUES ('messung_pruefung','Messung / Prüfung',40);
INSERT IGNORE INTO qm8d_root_cause_categories(code,name,sort_order) VALUES ('lieferant','Lieferant (Altwert)',50);
INSERT IGNORE INTO qm8d_root_cause_categories(code,name,sort_order) VALUES ('system_it','System / IT / Stammdaten',60);
INSERT IGNORE INTO qm8d_root_cause_categories(code,name,sort_order) VALUES ('umgebung','Umgebung / Arbeitsbedingungen',70);
INSERT IGNORE INTO qm8d_root_cause_categories(code,name,sort_order) VALUES ('unklar','Noch unklar',80);
INSERT IGNORE INTO qm8d_root_cause_categories(code,name,sort_order) VALUES ('sonstiges','Sonstiges',90);
INSERT IGNORE INTO qm8d_root_cause_categories(code,name,sort_order) VALUES ('organisation_kommunikation','Organisation / Kommunikation',100);
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'etikett_kennzeichnung',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'menge_fehlmenge',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'falscher_artikel',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verpackung_beschaedigt',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'transport',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dokumentation',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'materialqualitaet',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'liefertermin',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'prozess_system',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'sonstiges',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verunreinigung',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dichtheit_austritt',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'abfuellung_umpackung',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'lagerbedingungen',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'bestand_rueckverfolgbar',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'sperrung_freigabe',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verladung_sicherung',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'reinigung_sauberkeit',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dienstleistung',1 FROM qm8d_site_units WHERE code='bayer_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'etikett_kennzeichnung',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'menge_fehlmenge',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'falscher_artikel',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verpackung_beschaedigt',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'transport',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dokumentation',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'materialqualitaet',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'liefertermin',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'prozess_system',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'sonstiges',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verunreinigung',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dichtheit_austritt',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'abfuellung_umpackung',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'lagerbedingungen',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'bestand_rueckverfolgbar',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'sperrung_freigabe',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verladung_sicherung',0 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'reinigung_sauberkeit',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dienstleistung',1 FROM qm8d_site_units WHERE code='topas_oberhausen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'etikett_kennzeichnung',1 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'menge_fehlmenge',1 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'falscher_artikel',1 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verpackung_beschaedigt',1 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'transport',1 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dokumentation',1 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'materialqualitaet',1 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'liefertermin',1 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'prozess_system',1 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'sonstiges',1 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verunreinigung',0 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dichtheit_austritt',0 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'abfuellung_umpackung',0 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'lagerbedingungen',0 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'bestand_rueckverfolgbar',1 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'sperrung_freigabe',0 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verladung_sicherung',0 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'reinigung_sauberkeit',1 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dienstleistung',1 FROM qm8d_site_units WHERE code='tpo_gmbh';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'etikett_kennzeichnung',1 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'menge_fehlmenge',1 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'falscher_artikel',1 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verpackung_beschaedigt',1 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'transport',1 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dokumentation',1 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'materialqualitaet',1 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'liefertermin',1 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'prozess_system',1 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'sonstiges',1 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verunreinigung',0 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dichtheit_austritt',0 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'abfuellung_umpackung',0 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'lagerbedingungen',0 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'bestand_rueckverfolgbar',0 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'sperrung_freigabe',0 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verladung_sicherung',1 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'reinigung_sauberkeit',0 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dienstleistung',1 FROM qm8d_site_units WHERE code='lhl_kassel';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'etikett_kennzeichnung',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'menge_fehlmenge',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'falscher_artikel',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verpackung_beschaedigt',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'transport',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dokumentation',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'materialqualitaet',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'liefertermin',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'prozess_system',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'sonstiges',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verunreinigung',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dichtheit_austritt',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'abfuellung_umpackung',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'lagerbedingungen',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'bestand_rueckverfolgbar',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'sperrung_freigabe',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verladung_sicherung',0 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'reinigung_sauberkeit',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dienstleistung',1 FROM qm8d_site_units WHERE code='celanese_iph';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'etikett_kennzeichnung',1 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'menge_fehlmenge',1 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'falscher_artikel',1 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verpackung_beschaedigt',1 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'transport',1 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dokumentation',1 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'materialqualitaet',1 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'liefertermin',1 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'prozess_system',1 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'sonstiges',1 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verunreinigung',0 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dichtheit_austritt',0 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'abfuellung_umpackung',0 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'lagerbedingungen',0 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'bestand_rueckverfolgbar',1 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'sperrung_freigabe',0 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verladung_sicherung',1 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'reinigung_sauberkeit',1 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dienstleistung',1 FROM qm8d_site_units WHERE code='bayer_bergkamen';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'etikett_kennzeichnung',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'menge_fehlmenge',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'falscher_artikel',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verpackung_beschaedigt',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'transport',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dokumentation',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'materialqualitaet',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'liefertermin',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'prozess_system',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'sonstiges',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verunreinigung',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dichtheit_austritt',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'abfuellung_umpackung',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'lagerbedingungen',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'bestand_rueckverfolgbar',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'sperrung_freigabe',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'verladung_sicherung',0 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'reinigung_sauberkeit',1 FROM qm8d_site_units WHERE code='bayer_knapsack';
INSERT IGNORE INTO qm8d_site_category_config(site_id,category_code,enabled) SELECT id,'dienstleistung',1 FROM qm8d_site_units WHERE code='bayer_knapsack';


-- Historisch beibehalten, bei neuen Reklamationen nicht als Prozess/Ursache waehlen.
UPDATE qm8d_process_areas SET legacy_only=1 WHERE code IN ('lieferant','kunde','intern');
UPDATE qm8d_root_cause_categories SET legacy_only=1 WHERE code='lieferant';
