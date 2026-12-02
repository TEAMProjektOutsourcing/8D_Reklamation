/* 8D Reklamationsformular v1.0: keine Netzwerkzugriffe, kein doppeltes Absenden */
(function () {
  'use strict';
  const form = document.getElementById('claimCreateForm');
  const dataElement = document.getElementById('eightdCatalogData');
  if (!form || !dataElement) return;
  let data;
  try { data = JSON.parse(dataElement.textContent); } catch (_) { return; }

  const byId = id => document.getElementById(id);
  const site = byId('siteUnitSelect');
  const area = byId('serviceAreaSelect');
  const category = byId('errorCategorySelect');
  const pattern = byId('errorPatternSelect');
  const impact = byId('customerImpactSelect');
  const type = byId('claimTypeSelect');
  const ref = byId('caseReferenceType');
  const article = byId('articleSection');
  const hint = byId('customerImpactHint');

  function options(select, items, valKey, labelKey, placeholder) {
    const previous = select.value;
    select.replaceChildren();
    select.add(new Option(placeholder, ''));
    for (const item of items) {
      select.add(new Option(item[labelKey], String(item[valKey])));
    }
    if ([...select.options].some(o => o.value === previous)) select.value = previous;
  }
  function updateAreas() {
    const rows = data.areas.filter(a => String(a.site_id) === site.value);
    options(area, rows, 'id', 'name', 'Bitte auswählen');
    if (rows.length === 1) area.value = String(rows[0].id);
    area.disabled = !site.value;
  }
  function updateCategories() {
    const allowed = new Set(data.siteCategories.filter(row => String(row.site_id) === site.value).map(row => row.category_code));
    options(category, data.categories.filter(row => allowed.has(row.code)), 'code', 'name', 'Bitte auswählen');
    updatePatterns();
  }
  function updatePatterns() {
    options(pattern, data.patterns.filter(row => row.category_code === category.value), 'code', 'name', 'Bitte auswählen');
  }
  function updateSite() {
    updateAreas(); updateCategories();
    const user = form.querySelector('[name="responsible_user_id"]');
    if (user) {
      user.value = '';
      options(user, data.siteUsers.filter(row=>String(row.site_id)===site.value), 'id', 'name', 'Bitte wählen');
    }
  }
  function updateArticle() {
    const articleRelated = ref.value === 'article';
    article.classList.toggle('d-none', !articleRelated);
    article.querySelectorAll('input').forEach(field => {
      field.disabled = !articleRelated;
      if (!articleRelated) field.value = '';
      field.required = articleRelated && field.name === 'article_number';
    });
  }
  function updateImpact() {
    if (impact.value === 'yes') {
      type.value = 'customer';
      hint.textContent = 'Kundenauswirkung: Der Fall wird als Kundenreklamation eingestuft. Der Meldekanal dokumentiert, wer ihn entdeckt hat.';
    } else {
      hint.textContent = impact.value === 'no'
        ? 'Ohne Kundenauswirkung: interne oder Lieferantenreklamation möglich.'
        : 'Kundenbetroffenheit noch ungeklärt: bitte im 8D-Verlauf prüfen.';
    }
  }
  function updateType() {
    if (impact.value === 'yes' && type.value !== 'customer') {
      type.value = 'customer';
      hint.textContent = 'Bei bestätigter Kundenauswirkung bleibt die Reklamationsart „Kundenreklamation“.';
    }
    if (type.value === 'customer' && impact.value === 'no') {
      impact.value = 'unknown';
      updateImpact();
    }
  }
  site.addEventListener('change', () => { area.value=''; category.value=''; pattern.value=''; updateSite(); });
  category.addEventListener('change', updatePatterns);
  ref.addEventListener('change', updateArticle);
  impact.addEventListener('change', updateImpact);
  type.addEventListener('change', updateType);
  updateSite(); updateArticle(); updateImpact();

  // Eingabetaste in einem normalen Textfeld löst kein versehentliches Speichern aus.
  form.addEventListener('keydown', event => {
    if (event.key === 'Enter' && event.target.matches('input:not([type=submit]):not([type=button])')) event.preventDefault();
  });
  let submitting = false;
  form.addEventListener('submit', event => {
    updateType();
    if (!form.reportValidity()) { event.preventDefault(); return; }
    if (submitting) { event.preventDefault(); return; }
    submitting = true;
    const button = form.querySelector('button[type=submit]');
    if (button) button.textContent = 'Wird gespeichert ...';
  });
})();
