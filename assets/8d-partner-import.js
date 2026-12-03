(() => {
  'use strict';
  const form = document.getElementById('partnerImportForm');
  if (!form) return;
  const choices = () => [...form.querySelectorAll('.pi-choice')];
  document.getElementById('piSelectAll')?.addEventListener('click', () => choices().forEach(c => { c.checked = true; }));
  document.getElementById('piClearAll')?.addEventListener('click', () => choices().forEach(c => { c.checked = false; }));
  form.addEventListener('submit', event => {
    if (!choices().some(c => c.checked)) { event.preventDefault(); window.alert('Bitte mindestens einen Partner auswählen.'); }
  });
})();
