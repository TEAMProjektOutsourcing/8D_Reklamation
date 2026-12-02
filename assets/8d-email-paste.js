(() => {
  'use strict';
  const maxFile = 8 * 1024 * 1024;
  const maxText = 256 * 1024;
  document.querySelectorAll('[data-original-mail]').forEach(box => {
    if (box.dataset.mailReady) return;
    box.dataset.mailReady = '1';
    const text = box.querySelector('[data-mail-text]');
    const input = box.querySelector('[data-mail-file]');
    const status = box.querySelector('[data-mail-status]');
    const clear = box.querySelector('[data-mail-clear]');
    const form = input.form;
    const say = (message, error = false) => {
      status.textContent = message;
      status.classList.toggle('text-danger', error);
      status.classList.toggle('text-muted', !error);
    };
    const check = file => !/\.(msg|eml)$/i.test(file.name) ? 'Bitte nur .msg- oder .eml-Dateien verwenden.' : (file.size < 1 || file.size > maxFile ? 'Die Datei ist leer oder größer als 8 MB.' : '');
    const selected = () => {
      const file = input.files[0];
      const error = file ? check(file) : '';
      input.setCustomValidity(error);
      say(error || (file ? `${file.name} · ${(file.size/1024).toFixed(1)} KB · bereit zum Speichern` : 'Keine Datei ausgewählt.'), !!error);
      return !error;
    };
    const receive = files => {
      if (files.length !== 1) { say('Bitte jeweils eine E-Mail-Datei einfügen. Weitere Mails können nach dem Speichern hinzugefügt werden.', true); return; }
      const error = check(files[0]);
      if (error) { say(error, true); return; }
      if (input.files.length && !window.confirm('Die ausgewählte E-Mail-Datei ersetzen?')) return;
      try {
        const dt = new DataTransfer(); dt.items.add(files[0]); input.files = dt.files;
        if (!input.files.length) throw new Error('Datei nicht übernommen');
        selected();
      } catch (_) { say('Der Browser kann diese Datei nicht direkt übernehmen. Bitte als .msg/.eml speichern und über Dateiauswahl hinzufügen.', true); }
    };
    box.addEventListener('paste', event => {
      const data = event.clipboardData;
      if (!data) return;
      const files = Array.from(data.files || []);
      if (!files.length) {
        for (const item of Array.from(data.items || [])) {
          if (item.kind === 'file') { const f = item.getAsFile(); if (f) files.push(f); }
        }
      }
      const mailFiles = files.filter(f => /\.(msg|eml)$/i.test(f.name));
      if (mailFiles.length) { event.preventDefault(); receive(mailFiles); }
      else if (files.length && !data.getData('text/plain')) { event.preventDefault(); say('Keine E-Mail-Datei in der Zwischenablage. Bitte Mailtext kopieren oder Originalmail als .msg/.eml auswählen.', true); }
      // Text wird ganz normal ins Textfeld eingefügt, ohne HTML-Ausführung.
    });
    box.addEventListener('dragover', event => {
      if (Array.from(event.dataTransfer?.types || []).includes('Files')) event.preventDefault();
    });
    box.addEventListener('drop', event => {
      const files = Array.from(event.dataTransfer?.files || []);
      if (files.length) { event.preventDefault(); receive(files); }
    });
    input.addEventListener('change', selected);
    clear.addEventListener('click', () => { input.value = ''; selected(); });
    const checkText = () => {
      const valid = new TextEncoder().encode(text.value).length <= maxText;
      text.setCustomValidity(valid ? '' : 'E-Mail-Text größer als 256 KB. Bitte als Datei anhängen.');
      return valid;
    };
    text.addEventListener('input', checkText);
    form.addEventListener('submit', event => {
      if (!selected() || !checkText()) { event.preventDefault(); event.stopImmediatePropagation(); form.reportValidity(); }
    }, true);
  });
})();
