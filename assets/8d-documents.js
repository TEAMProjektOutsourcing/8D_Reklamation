(() => {
  'use strict';
  const allowed = /\.(jpe?g|png|gif|webp|pdf|docx|xlsx|txt|eml|msg)$/i;
  const maxBytes = 8 * 1024 * 1024, totalBytes = 24 * 1024 * 1024;
  document.querySelectorAll('[data-qm8d-document-upload]').forEach(root => {
    if (root.dataset.initialized === '1') return;
    root.dataset.initialized = '1';
    const input = root.querySelector('[data-qm8d-document-input]');
    const drop = root.querySelector('[data-qm8d-document-drop]');
    const list = root.querySelector('[data-qm8d-document-list]');
    const error = root.querySelector('[data-qm8d-document-error]');
    if (!input || !drop || !list || !error) return;
    const transferSupported = (() => { try { return !!new DataTransfer(); } catch (_) { return false; } })();
    let selected = [];
    const validate = files => {
      if (files.length > 6) return 'Maximal 6 Dateien.';
      if (files.some(f => !allowed.test(f.name))) return 'Nicht unterstützter Dateityp.';
      if (files.some(f => f.size < 1 || f.size > maxBytes)) return 'Datei leer oder größer als 8 MB.';
      if (files.reduce((sum,f) => sum + f.size,0)>totalBytes) return 'Maximal 24 MB insgesamt.';
      return '';
    };
    const render = () => {
      list.replaceChildren();
      selected.forEach((f,i) => {
        const row=document.createElement('div'); row.className='d-flex justify-content-between align-items-center gap-2 border-bottom py-1';
        const label=document.createElement('span'); label.className='text-break'; label.textContent=f.name+' · '+Math.ceil(f.size/1024)+' KB';row.append(label);
        if (transferSupported) {
          const button=document.createElement('button');button.type='button';button.className='btn btn-sm btn-outline-secondary';button.textContent='Entfernen';
          button.addEventListener('click',()=>setFiles(selected.filter((_,n)=>n!==i)));row.append(button);
        }
        list.append(row);
      });
    };
    function setFiles(files) {
      const message=validate(files);
      if (message) {error.textContent=message;return false;}
      if (!transferSupported) {error.textContent='Dieser Browser unterstützt nur die normale Dateiauswahl.';return false;}
      try {const transfer=new DataTransfer();files.forEach(f=>transfer.items.add(f));input.files=transfer.files;}
      catch (_) {error.textContent='Dateien konnten nicht übernommen werden. Bitte Dateiauswahl verwenden.';return false;}
      selected=Array.from(input.files);input.setCustomValidity('');error.textContent='';render();return true;
    }
    input.addEventListener('change',()=>{
      const files=Array.from(input.files),message=validate(files);
      if (message) {if (transferSupported) setFiles(selected);else {input.value='';selected=[];render();}error.textContent=message;return;}
      if (transferSupported) {
        const combined=[...selected,...files].filter((f,i,a)=>a.findIndex(x=>x.name===f.name&&x.size===f.size&&x.lastModified===f.lastModified)===i);
        const message=validate(combined);
        if(message){setFiles(selected);error.textContent=message;} else if(!setFiles(combined)){input.value='';selected=[];render();}
      }
      else {selected=files;error.textContent='';render();}
    });
    drop.addEventListener('click',e=>{if(e.target===drop||!e.target.closest('input,button'))drop.focus();});
    drop.addEventListener('dragover',e=>{e.preventDefault();drop.classList.add('border-primary');});
    drop.addEventListener('dragleave',()=>drop.classList.remove('border-primary'));
    drop.addEventListener('drop',e=>{e.preventDefault();drop.classList.remove('border-primary');setFiles([...selected,...Array.from(e.dataTransfer?.files||[])]);});
    drop.addEventListener('paste',e=>{
      const files=Array.from(e.clipboardData?.files||[]);
      if(!files.length) for (const item of Array.from(e.clipboardData?.items||[])) if(item.kind==='file'){const file=item.getAsFile();if(file)files.push(file);}
      if(!files.length)return;
      e.preventDefault();e.stopPropagation();
      const renamed=files.map((f,i)=>{
        if(allowed.test(f.name))return f;
        const ext={'image/png':'png','image/jpeg':'jpg','image/webp':'webp','image/gif':'gif'}[f.type];
        return ext?new File([f],`Screenshot-${Date.now()}-${i}.${ext}`,{type:f.type}):f;
      });
      setFiles([...selected,...renamed]);
    });
    input.form?.addEventListener('submit',e=>{const message=validate(Array.from(input.files));if(message){e.preventDefault();error.textContent=message;input.focus();}});
  });
})();
