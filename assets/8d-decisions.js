/* v1.4 – independent decisions, no network requests */
(function () {
    'use strict';
    function init() {
        document.querySelectorAll('[data-eightd-decision]').forEach(box => {
            if (box.dataset.decisionInitialized === '1') return;
            const status=box.querySelector('[data-eightd-decision-status]');
            const wrap=box.querySelector('[data-eightd-decision-reason]');
            const reason=wrap && wrap.querySelector('textarea');
            if (!status || !wrap || !reason) return;
            function sync() {
                const needed=status.value==='yes' || status.value==='no';
                wrap.hidden=!needed;
                reason.disabled=!needed;
                reason.required=needed;
                reason.setCustomValidity(needed && !reason.value.trim() ? 'Bitte eine Begründung eingeben.' : '');
            }
            status.addEventListener('change',sync);
            reason.addEventListener('input',sync);
            box.dataset.decisionInitialized='1';
            sync();
        });
    }
    if (document.readyState==='loading') document.addEventListener('DOMContentLoaded',init,{once:true});
    else init();
})();
