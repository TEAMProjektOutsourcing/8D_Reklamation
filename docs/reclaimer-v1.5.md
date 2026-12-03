# 8D-Reclaimer – Version 1.5

Stand: 02.12.2026. Programm-Commit laut erfolgreichem Push: `0186e10` (main).
Dieses Ergänzungspaket archiviert die sechs ursprünglichen SQL-Migrationen und dokumentiert den Entwicklungsstand. Es enthält keine Programmdateien, produktiven Falldaten, Benutzerkonten, Zugangsdaten oder Uploads. Migration 01 enthält jedoch interne Firmen-/Standort- und Leistungskataloge. Nur in einem für diese Daten freigegebenen, vorzugsweise privaten Repository veröffentlichen.

## Versionshistorie

- v1.0: Vorfall-/Artikelbezug, Fehlerklassifizierung, Standorte und Leistungsbereiche, QM-Erweiterung.
- v1.1: Standort-Berechtigungszuordnung, Verursacherauswahl, fünf getrennte Risikokriterien.
- v1.2: Erfassungsformular überarbeitet, redundantes Nachweis-Freitextfeld entfernt.
- v1.3: Original-E-Mail als Text bzw. MSG/EML; v1.3.1–1.3.3: PHP-/JS-Hotfixes und Serverpaket.
- v1.4: Ist gerechtfertigt? / Ist genehmigt? (offen/ja/nein), eigene Pflichtbegründungen bei ja/nein.
- v1.5: Dokumentensammlung, Upload bei Erstellung, spätere D1–D8-Zuordnung, vorhandene claim_files-Struktur.

## Datenbankmigrationen

Pfad: `sql/reclaimer-v1.5/`. Dateien unverändert aus den ursprünglichen Update-Paketen übernommen.

| Datei | Zweck | Reihenfolge |
|---|---|---|
| 01_8d_erweiterung.sql | QM-Tabellen und Ausgangskataloge | 1, Pflicht für neue Erweiterungsinstallation |
| 02_optional_analytics_view.sql | Alte optionale Analytics-View | Historisch; bei v1.5 nicht nötig |
| 03_8d_standort_risiken.sql | Standortzuordnung und Einzelrisiken | 2 |
| 04_optional_analytics_view.sql | Aktualisierte optionale Analytics-View | Optional nach 03; ersetzt 02 |
| 05_8d_original_email.sql | Original-E-Mail-Tabelle | 3 |
| 06_8d_bewertung_genehmigung.sql | Vier Bewertungsfelder | 4 |

## Installation / Voraussetzungen

1. Die bestehende Reclaimer-Basis einschließlich Benutzer-, Standort-, QM-, Maßnahmen-, D1–D8- und Dateitabellen muss installiert sein. Diese sechs Dateien sind kein vollständiges Datenbankschema.
2. Datenbank und Serverdateien sichern. Auf einer Testinstanz die noch fehlenden Pflichtmigrationen in obiger Reihenfolge in der **Reclaimer-Datenbank** ausführen. Bereits installierte Migrationen nicht unnötig wiederholen. Optional nur die aktuelle View 04 anwenden, wenn benötigt und kompatibel. MySQL/MariaDB-DDL ist nicht vollständig transaktional; bei Fehlern stoppen.
3. Programmstand und tatsächliche Abhängigkeiten abgleichen, insbesondere functions.php, auth.php, security_bootstrap.php, claim_group_helper.php, step_template_helper.php und analytics_access_helper.php. Auch claim_meta_save.php und qm_helper.php auf Versionskonsistenz prüfen: sie waren in älteren Gesamtupdates enthalten, nicht jedoch in der Liste der 25 Dateien des Commits 0186e10.
4. Berechtigungsstandorte über 8d_catalog_admin.php zuordnen. Live-Konfigurationen nicht in Git übernehmen.
5. v1.5 setzt bestehende claim_files-Metadaten (step_key, category, caption und übliche Dateispalten) und APP_UPLOAD_DIR voraus; keine neue SQL-Migration für Dokumente. PHP fileinfo und für DOCX/XLSX ZipArchive erforderlich. PHP-Uploadlimits, Dateizugriff und Rollentrennung prüfen.
6. Erfassung, Detailansicht, Bericht, E-Mail, beide Bewertungen, Dokumenten-Upload und D-Zuordnung sowie alte Fälle mit Testdaten prüfen. SQL und Dokumentation nicht öffentlich in den Webroot deployen.

## Offene Punkte

- Verbindlicher zweistufiger Abschluss mit Vorgesetztenfreigabe, Rückweisung und automatischer Freigabe-E-Mail ist noch nicht implementiert. Die v1.4-Bewertung „Ist genehmigt?“ ersetzt keinen Freigabeworkflow.
- Vollständige Übereinstimmung von GitHub, produktivem Server und Datenbankschema ist nicht verifiziert. Die SQL-Dateien wurden aus den Originalpaketen übernommen, nicht erneut gegen die produktive Datenbank ausgeführt.
- Keine Zugangsdaten, produktiven Datenbank-Dumps, Reklamationsbilder, Kundendokumente oder Original-E-Mails versionieren. Sichtbarkeit und Inhalt des gesamten Repositorys separat prüfen.
