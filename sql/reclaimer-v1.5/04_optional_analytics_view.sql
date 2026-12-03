-- Berichtsfähige, standortbezogene Auswertung, ohne bestehende claims-Spalten zu aendern.
CREATE OR REPLACE VIEW qm8d_claim_analytics AS
SELECT c.id, c.claim_number, c.claim_type, c.partner_name, c.claim_date, c.status,
       d.customer_impact, d.case_reference_type,
       COALESCE(NULLIF(d.error_category,''), c.error_category) AS error_category,
       COALESCE(NULLIF(d.error_pattern,''), c.error_pattern) AS error_pattern,
       COALESCE(NULLIF(d.process_area,''), c.process_area) AS process_area,
       COALESCE(NULLIF(d.root_cause_category,''), c.root_cause_category) AS root_cause_category,
       d.safety_relevant, d.environment_relevant,
       d.occupational_safety, d.hazardous_substances, d.dangerous_goods, d.environmental_impact, d.product_release,
       s.code AS site_code, s.name AS site_name,
       a.code AS service_area_code, a.name AS service_area_name, a.is_summary
FROM claims c
LEFT JOIN qm8d_claim_details d ON d.claim_id=c.id
LEFT JOIN qm8d_site_units s ON s.id=d.site_unit_id
LEFT JOIN qm8d_service_areas a ON a.id=d.service_area_id;
