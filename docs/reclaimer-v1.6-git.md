# Kumulative Sicherung v1.6.3

Programmdateien aus v1.5.1, v1.6, v1.6.1, v1.6.2 und v1.6.3 in dieser Reihenfolge überlagert. Kein erneuter Import der bereits installierten SQL-Dateien. Für die bestehende Installation ab v1.6.2 ist ausschließlich SQL 10 neu. Die KAS-Variante ist als `.sql.example` mit Platzhalter abgelegt und nicht direkt ausführbar. Rollback-SQL 07c nur im Rollback-Fall verwenden.

Vor Übernahme lokalen und Live-Stand sichern und gegen dieses Paket vergleichen. Bei eigenen zusätzlichen Änderungen nicht überschreiben, sondern zusammenführen. Repository vor Push auf private Sichtbarkeit prüfen; internes Quellmaterial nicht ohne Freigabe öffentlich veröffentlichen.

## Enthaltene Programmdateien

- `assets/8d-partner-catalog.js`
- `claim_create.php`
- `claim_meta_save.php`
- `claim_report.php`
- `claim_status_save.php`
- `claim_store.php`
- `claim_view.php`
- `close_review_admin.php`
- `close_reviews.php`
- `header.php`
- `includes/8d_claim_detail_panel.php`
- `includes/8d_close_review.php`
- `includes/8d_close_review_panel.php`
- `includes/8d_document_panel.php`
- `includes/8d_email_panel.php`
- `includes/8d_partner_admin.php`
- `includes/8d_partner_catalog.php`
- `partner_catalog_admin.php`
