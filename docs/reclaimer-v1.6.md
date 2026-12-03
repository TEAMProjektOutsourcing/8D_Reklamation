# 8D-Reclaimer v1.6 – Abschlussfreigabe

**Status: Testrelease, 03.12.2026.** PHP-Syntax, Regeltests und simulierte Handler-Abläufe lokal geprüft. Eine tatsächliche Ausführung der SQL-Trigger, ein Browser-Test mit der produktiven Datenbank und echter Mailversand stehen aus. Nicht ungeprüft produktiv installieren.

## Funktionsumfang

- Der eingetragene Fallverantwortliche reicht eine Reklamation erst ein, wenn D1–D8 genau einmal vorhanden und alle erledigt sind und sämtliche Maßnahmen `done` oder `cancelled` sind. Ein Klick auf „Zur Freigabe einreichen“ startet den vorhandenen D8-Dialog. Ein alter POST mit `status=closed` und `close_source=d8` ist nur noch eine Einreichung und kein endgültiger Abschluss.
- Je **Berechtigungsstandort** (claims.standort_id, bestehende Standort-ACL) bestimmt ein Admin einen aktiven Benutzer mit Bearbeitungsrecht, Standortberechtigung und gültiger E-Mail-Adresse als Vorgesetzten. Die Wahl ist explizit, also keine automatische Annahme aus Rollen oder Gruppen.
- Einreichung erhält den vorhandenen Fallstatus `waiting`. Die Freigabeansicht und die neue Übersicht kennzeichnen ihn ausdrücklich als „Wartet auf Freigabe“. In anderen bestehenden Übersichten lautet der Status weiterhin „Wartet“; ein neuer ENUM-Wert ist nicht erforderlich. `closed_by` und `closed_at` werden erst bei endgültiger Freigabe gesetzt.
- Der konkret zugewiesene Vorgesetzte erhält eine automatische E-Mail mit HTTPS-Link und kann alle Maßnahmen und Nachweise sehen. Der eingetragene Vorgesetzte darf weder der Einreicher noch der aktuelle Fallverantwortliche sein. Auch ein nicht zugewiesener Admin kann nicht freigeben. Änderungen der Standortkonfiguration betreffen nur neue Einreichungen.
- Nur der zugewiesene, weiterhin aktive und standortberechtigte Prüfer kann freigeben oder zurückweisen. Bei Rückweisung ist eine Begründung Pflicht. Der Fall geht zurück in `in_progress`, der Fallverantwortliche erhält die Begründung per E-Mail. Verantwortliche und Admins können eine offene Einreichung begründet zurückziehen. Bei geänderten Inhalten muss erneut eingereicht werden.
- Eine Freigabe wiederholt die vollständige D1–D8-/Maßnahmenprüfung und vergleicht den bei Einreichung gespeicherten SHA-256-Fingerabdruck. Der Fingerabdruck erfasst Datenbank-Grunddaten, D-Schritte, Maßnahmen, Dateimetadaten und Zuordnung, erweiterte Vorfalldaten, E-Mail-Text/Originaldatei und Gruppenzuordnungen. Er ist kein Hash der physischen Dateien auf dem Dateisystem und keine revisionssichere digitale Signatur.
- Neue Datenbank-Trigger synchronisieren die geschützten Schreibvorgänge über die claims-Zeile und verhindern den direkten Abschluss sowie Änderungen an final freigegebenen Fällen über die üblichen Datenbank-Schreibwege. Sie schützen nicht vor privilegierter Manipulation der Freigabetabelle/Dateisystems, MySQL-FK-Kaskaden oder einem alternativen Datenbanksystem. Vorhandene Admin-/Importskripte sind im Testsystem zu prüfen. Die Trigger werden auch beim Schreiben aus anderen Anwendungen wirksam; neue Demo-Datensätze mit terminalem Status werden bewusst nicht zugelassen.
- Die endgültige Freigabe setzt `closed` mit Prüfer und Zeitpunkt. Die bisherige Abschluss-Benachrichtigungsfunktion wird erst danach aufgerufen. Einreichungs- und Rückgabe-Mails nutzen den bestehenden Mailhelfer `claim_group_send_mail`. Ein Fehler beim Mailversand macht die gespeicherte Entscheidung nicht rückgängig; fehlgeschlagene Einreichungs- und Rückgabe-Mails können aus der Detailansicht erneut versendet werden. `mail()`-Erfolg bedeutet Übergabe an den Mailserver, nicht garantierte Zustellung. Bei einem Abbruch nach erfolgreicher Übergabe vor dem Statusupdate kann nach Ablauf der fünfminütigen Versandreservierung eine doppelte Mail auftreten. Die bisherigen finalen Abschlussmails bleiben unverändert und haben keinen neuen Retry-Mechanismus.
- Eine separate Entscheidung „Ist gerechtfertigt?“/„Ist genehmigt?“ aus v1.4 bleibt unverändert. Die v1.5-Dokumentensammlung bleibt erhalten. Der Bericht aus v1.5.1 wird nicht mitgeliefert und damit nicht überschrieben; Unterschriftenfelder kommen nicht zurück.
- Bestehende abgeschlossene/abgelehnte/archivierte Fälle bleiben unverändert und werden nicht rückwirkend als freigegeben markiert. Neue fachliche Ablehnungen werden über „Ist gerechtfertigt?“ dokumentiert, nicht über einen direkten terminalen Status `rejected`. Neue Archivierung ist nur nach Abschluss bzw. bei historisch abgelehnten Fällen durch Admin möglich. Wiederöffnen ist Admin-Aufgabe mit Begründung; eine neue Freigabe ist danach nötig.

## Installation im Testsystem / Wartungsfenster

1. Vollständiges Backup des aktuellen Reclaimer-Programmverzeichnisses und der Datenbank erstellen. GitHub-Stand und produktive Dateien können abweichen; insbesondere `claim_status_save.php`, `claim_view.php`, `header.php` und die Includes vor Überschreiben vergleichen. Keine produktiven Dokumente oder Zugangsdaten ins Git-Repository legen.
2. Reclaimer in ein Testsystem mit einer geeigneten Testdatenbank kopieren; echten Mailversand nur mit Testkonten/Empfängern prüfen. Die neuen Freigabe-Links zeigen fest auf `https://www.reclaimer.tp-o.de/claim_view.php`; bei einem Testsystem für den Mail-Link in `includes/8d_close_review.php` die Funktion `qm8d_review_url` entsprechend anpassen. Produktiv keine fremde URL und keinen unsicheren Host-Header verwenden.
3. In phpMyAdmin in der **Reclaimer-Datenbank** die rein lesende `07_preflight_8d_abschlussfreigabe.sql` ausführen. Alle elf vorhandenen Tabellen müssen `OK` / `InnoDB` sein; die sechs abgefragten claims-Spalten müssen vorhanden sein. Erforderlich ist MySQL 5.7.2+/8.x oder MariaDB 10.2.3+ sowie die Berechtigung `CREATE TABLE`, `TRIGGER` und Sichtbarkeit der Trigger in information_schema für den Anwendungs-DB-Benutzer. Vorhandene Trigger und Wechselwirkungen prüfen. SQL 01–06 müssen bereits installiert sein.
4. **Im Wartungsfenster**, ohne parallele Nutzerzugriffe, `07a_8d_abschlussfreigabe_tabellen.sql` ausführen (zwei additive Tabellen).
5. Danach `07b_8d_abschlussfreigabe_schutz.sql` ausführen (20 neue, eindeutig benannte Trigger). Der letzte SELECT muss 20 liefern. Fehler bei der Triggerinstallation nicht ignorieren. Bei einer teilweise fehlgeschlagenen Installation siehe Rollback.
6. Inhalt der Server-ZIP direkt im bestehenden Reclaimer-Hauptverzeichnis hochladen/entpacken. Es gibt keinen zusätzlichen Reclaimer-Zwischenordner. Die ZIP enthält nur die zehn geänderten bzw. neuen PHP-Dateien. `config.php`, `db.php`, `claim_report.php`, `claim_step_save.php`, `claim_close_notify.php`, `claim_group_helper.php` und alle übrigen Programmdateien bleiben unverändert. Die beiden Mailhelfer müssen auf dem Server vorhanden sein (im GitHub-Stand vorhanden).
7. Als Admin: **Administration → Abschlussfreigabe je Standort** öffnen und für jeden aktiven Standort einen unabhängigen Vorgesetzten zuweisen. Ein Fall ohne gültigen Standort, verantwortlichen Benutzer, E-Mail-Adresse oder unabhängigen Prüfer kann nicht eingereicht werden.
8. Eine Testreklamation anlegen, D1–D8 und Maßnahmen abschließen, als Fallverantwortlicher einreichen. Als anderer Benutzer prüfen, dass keine Freigabe möglich ist. Als zugewiesener Vorgesetzter zuerst zurückweisen, Benachrichtigung prüfen, Änderungen vornehmen und erneut einreichen. Danach endgültig freigeben. Prüfen, dass `closed_by` und `closed_at` erst jetzt gesetzt sind. Alle Schritte unten testen, bevor das Update produktiv verwendet wird.

## Abnahmetests mit echter Datenbank (noch offen)

- [ ] SQL-Tabellen und alle 20 Trigger erfolgreich installiert; bestehende Fälle/Zahlen unverändert.
- [ ] Neuer Fall, D-Schritt-Speicherung, Maßnahmen, Gruppenzuordnung, Dokumentenupload, Original-E-Mail, Bewertung/Genehmigung funktionieren wie bisher.
- [ ] Fehlender D-Schritt, offene Maßnahme, fehlender Prüfer, falscher Standort und Selbstfreigabe blockieren die Einreichung.
- [ ] Einreichungs-E-Mail erreicht genau den konfigurierten Vorgesetzten; Status ist noch `waiting`.
- [ ] Freigabeübersicht zeigt nur berechtigte Vorgänge; zugewiesener Vorgesetzter sieht alle Maßnahmen, normale Benutzer weiterhin nur eigene.
- [ ] Rückweisung ohne Grund scheitert; mit Grund kommt E-Mail beim Fallverantwortlichen an; Status `in_progress`.
- [ ] Änderungen an D-Schritt, Maßnahme, Nachweis, Original-E-Mail und Vorfalldaten nach Einreichung verhindern die Freigabe; neue Einreichung funktioniert.
- [ ] Zwei parallele Sitzungen: doppelte Einreichung/Freigabe, Statuswechsel während Prüfung, parallele Dokumenten- und Maßnahmenänderungen. Bei konkurrierenden Sperren muss die Transaktion sicher abbrechen bzw. erneut versucht werden können.
- [ ] Nach Freigabe `closed`, korrekter `closed_by`/`closed_at`, bisherige Abschluss-E-Mails; kein direkter Statuswechsel oder fachliche Bearbeitung eines final freigegebenen Falls möglich. Ein alter Bearbeitungs-POST kann durch den Datenbankschutz abgewiesen werden; einige ältere Handler zeigen dabei möglicherweise noch eine generische Fehlermeldung. Normale Bearbeitungsformulare im Detailbereich sind ausgeblendet.
- [ ] Admin-Wiederöffnung nur mit Grund; neuer Abschluss erneut über die Freigabe. Alte Freigabe bleibt protokolliert.
- [ ] Bericht/PDF bleibt ohne Unterschriften, bestehende Druckoptionen und Anhänge funktionieren.

## Rollback

Nur im Wartungsfenster: Bei nicht erfolgreich installierten Schutz-Triggern bzw. einem bewusst gewählten Rückbau `07c_NUR_ROLLBACK_8d_abschlussfreigabe_schutz.sql` ausführen, anschließend die vorher gesicherten Programmdateien wiederherstellen und neu hinzugekommene PHP-Dateien entfernen. Die beiden neuen Tabellen nicht automatisch löschen: Sie enthalten Freigaben/Begründungen, falls die Funktion bereits verwendet wurde. Bereits eingereichte Fälle müssen nach einem bewussten Rollback individuell behandelt werden (Status `waiting` bleibt erhalten). Ein Rollback deaktiviert den Vier-Augen-Schutz; nicht im regulären Betrieb anwenden. Wenn bereits Freigaben produktiv erteilt wurden, keine unüberlegte Rückkehr zum alten direkten Abschluss-Handler.

## GitHub (optional nach erfolgreicher Abnahme)

Der Quellstand stammt aus TEAMProjektOutsourcing/8D_Reklamation, main. Die lokalen Baselines von claim_view.php, header.php (LF-normalisiert), includes/8d_claim_detail_panel.php, includes/8d_email_panel.php und includes/8d_document_panel.php stimmen per Git-Blob-SHA mit den gelesenen Repository-Dateien überein. Der Handler wurde anhand des tatsächlich gelesenen Originals neu aufgebaut. Das Repository ist weiterhin öffentlich, der direkte ChatGPT-Zugang lesend; keine Änderungen gepusht. Repository möglichst auf Private umstellen, vor Push Code, Dokumentation und SQL prüfen.

Server-ZIP in `C:\8D REport\8D_Reklamation` entpacken; Inhalt der SQL-ZIP in `sql\reclaimer-v1.6\` ablegen, diese Datei als `docs\reclaimer-v1.6.md` speichern. Rollback-SQL deutlich als solche gekennzeichnet lassen. Anschließend den spezifischen Dateisatz vormerken:

```powershell
cd "C:\8D REport\8D_Reklamation"
git add -- claim_status_save.php claim_view.php header.php close_review_admin.php close_reviews.php includes/8d_close_review.php includes/8d_close_review_panel.php includes/8d_claim_detail_panel.php includes/8d_email_panel.php includes/8d_document_panel.php sql/reclaimer-v1.6/ docs/reclaimer-v1.6.md
git --no-pager diff --cached --stat
git --no-pager diff --cached --check
git commit -m "v1.6 - Zweistufige Abschlussfreigabe mit Vorgesetztenpruefung"
git push origin main
```

## Lokale Prüfung

- 10 PHP-Dateien: Syntaxprüfung mittels `php -l` erfolgreich.
- 37 PHP-Regeltests: erfolgreich.
- 24 simulierte Handler-/Zustandswechseltests mit PDO-Testdouble und simulierter Mailfunktion: erfolgreich.
- ZIP-Inhalts- und Integritätsprüfung sowie Abgleich der 20 Trigger-Namen mit dem PHP-Helper.
- Keine echte MySQL-/MariaDB-Ausführung in dieser Umgebung, kein tatsächlicher E-Mail-Versand, kein Browser-/Produktivtest. Die Simulation ist ausdrücklich kein Nachweis funktionierender SQL-Trigger oder Live-Integration.
