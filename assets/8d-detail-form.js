/* 8D detail editor v1.3.2 – single initialization, canonical catalog contract */
(function () {
  'use strict';
  const init = () => {
    const root = document.getElementById('eightdDetailForm');
    if (!root || root.dataset.eightdInitialized === '1') return;
    const byId = id => document.getElementById(id);
    const site = byId('detailSiteSelect'), area = byId('detailAreaSelect');
    const category = byId('detailCategorySelect'), pattern = byId('detailPatternSelect');
    const fail = () => {
      const message = byId('eightdDetailCatalogError');
      if (message) message.hidden = false;
      root.querySelectorAll('button[type="submit"],input[type="submit"]').forEach(el => {el.disabled = true;});
    };
    let data, selected;
    try {
      data = JSON.parse(byId('eightdDetailCatalogData').textContent);
      selected = JSON.parse(byId('eightdSelectedData').textContent);
      if (!data || !selected || !site || !area || !category || !pattern) throw new Error('Missing detail form data');
      // Older deployments may have used snake_case for this key.
      if (!Array.isArray(data.siteCategories) && Array.isArray(data.site_categories)) data.siteCategories = data.site_categories;
      if (!['areas','categories','patterns','siteCategories'].every(key => Array.isArray(data[key]))) throw new Error('Incomplete detail catalog');
    } catch (error) {
      fail();
      console.warn('8D: Detailkatalog unvollständig. Bitte PHP-/JS-Versionsstand prüfen.', error);
      return;
    }
    const str = value => String(value ?? '');
    const fill = (el, rows, key, label, wanted, historical) => {
      const value = str(wanted);
      el.replaceChildren(new Option('Bitte auswählen',''));
      rows.forEach(row => el.add(new Option(str(row[label]), str(row[key]))));
      if (historical && value && !Array.from(el.options).some(o => o.value === value)) {
        el.add(new Option(value + ' (bisheriger Wert – deaktiviert)', value));
      }
      el.value = value;
      if (el.selectedIndex < 0) el.value = '';
    };
    const fillAreas = (value, historical) => fill(area, data.areas.filter(a => str(a.site_id) === str(site.value)), 'id', 'name', value, historical);
    const fillPatterns = (value, historical) => fill(pattern, data.patterns.filter(p => str(p.category_code) === str(category.value)), 'code', 'name', value, historical);
    const fillCategories = (value, patternValue, historical) => {
      const allowed = new Set(data.siteCategories.filter(c => str(c.site_id) === str(site.value)).map(c => str(c.category_code)));
      fill(category, data.categories.filter(c => allowed.has(str(c.code))), 'code', 'name', value, historical);
      fillPatterns(patternValue, historical);
    };
    fillAreas(selected.area, true);
    fillCategories(selected.category, selected.pattern, true);
    site.addEventListener('change', () => {fillAreas('', false); fillCategories('', '', false);});
    category.addEventListener('change', () => fillPatterns('', false));
    root.dataset.eightdInitialized = '1';
  };
  if (document.readyState === 'loading' && !document.getElementById('eightdDetailForm')) {
    document.addEventListener('DOMContentLoaded', init, {once:true});
  } else init();
})();
