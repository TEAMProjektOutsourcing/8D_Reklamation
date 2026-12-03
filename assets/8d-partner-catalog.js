(() => {
    'use strict';
    const labels = {
        customer: {pick:'Kunden auswählen', question:'Als festen Kunden übernehmen?'},
        supplier: {pick:'Lieferanten auswählen', question:'Als festen Lieferanten übernehmen?'},
        internal: {pick:'Internen Bereich auswählen', question:'Als festen internen Bereich übernehmen?'}
    };
    document.querySelectorAll('[data-qm8d-partner-widget]').forEach(root => {
        if (root.dataset.initialized) return;
        const form=root.closest('form');
        const type=form?.querySelector('select[name="claim_type"]');
        const site=root.dataset.siteSelect ? document.getElementById(root.dataset.siteSelect) : null;
        const select=root.querySelector('[data-partner-choice]');
        const other=root.querySelector('[data-partner-other]');
        const input=root.querySelector('[data-partner-name]');
        const save=root.querySelector('[data-partner-save]');
        const question=root.querySelector('[data-partner-question]');
        const radios=Array.from(save.querySelectorAll('input[type="radio"]'));
        if (!form || !type) return;
        let catalog;
        try {catalog=JSON.parse(root.dataset.catalog);} catch (_) {return;}
        root.dataset.initialized='1';
        let previousScope=null;
        const getSite=()=>site?site.value:root.dataset.initialSite;
        const add=(value,text)=>{const option=document.createElement('option');option.value=value;option.textContent=text;select.append(option);};
        function syncOther(reset=false, historical=false) {
            const visible=select.value==='other';
            other.hidden=!visible;save.hidden=!visible;
            other.classList.toggle('d-none',!visible);save.classList.toggle('d-none',!visible);
            input.disabled=!visible;input.required=visible;
            input.classList.toggle('mt-2',visible);
            for(const r of radios){r.disabled=!visible;r.required=visible;if(reset||!visible)r.checked=false;}
            if(visible && historical) radios.find(r=>r.value==='no').checked=true;
        }
        function rebuild(initial=false) {
            const s=getSite(),t=type.value,scope=s+'|'+t;
            if (!initial && scope===previousScope) return;
            previousScope=scope;
            const label=labels[t] || labels.customer;
            question.textContent=label.question;
            const known=Object.prototype.hasOwnProperty.call(catalog,s);
            select.replaceChildren();select.hidden=false;select.classList.remove('d-none');select.disabled=false;select.required=true;
            if(!known){add('','Bitte zuerst Standort auswählen');input.value='';syncOther(true);return;}
            const rows=Array.isArray(catalog[s][t])?catalog[s][t]:[];
            add('',label.pick+' …');
            for(const row of rows)add(String(row.id),String(row.name));
            add('other','Sonstiges');
            input.value='';
            const old=initial && s===root.dataset.initialSite && t===root.dataset.initialType ? root.dataset.oldName : '';
            if(old){
                // Unveränderte historische Schreibweisen nicht unbemerkt ersetzen.
                const exact=rows.find(r=>r.name===old);
                if(exact)select.value=String(exact.id);
                else {select.value='other';input.value=old;}
            }
            syncOther(true,!!old && select.value==='other');
        }
        select.addEventListener('change',()=>syncOther(true));
        type.addEventListener('change',()=>rebuild());
        site?.addEventListener('change',()=>rebuild());
        // Das bestehende Erfassungsformular setzt bei Kundenbetroffenheit=Ja die Art programmatisch.
        form.querySelector('select[name="customer_impact"]')?.addEventListener('change',()=>rebuild());
        form.addEventListener('submit',event=>{
            if (previousScope!==getSite()+'|'+type.value) {
                rebuild();event.preventDefault();event.stopImmediatePropagation();select.reportValidity();
            }
        },true);
        rebuild(true);
    });
})();
