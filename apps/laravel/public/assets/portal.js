(() => {
    'use strict';
    document.querySelectorAll('.site-header nav a').forEach(a => {
        if (a.pathname === location.pathname) a.setAttribute('aria-current', 'page');
    });
    const text = el => (el.textContent || '').toLocaleLowerCase();
    const bankSearch = document.querySelector('[data-bank-search]'), type = document.querySelector('[data-bank-type]');
    function filterBanks() {
        let count = 0;
        document.querySelectorAll('[data-fee-row]').forEach(row => {
            row.hidden = !text(row).includes((bankSearch?.value || '').toLowerCase()) || Boolean(type?.value && row.dataset.type !== type.value);
            if (!row.hidden) count++;
        });
        const counter = document.querySelector('[data-matrix-count]'); if (counter) counter.textContent = count + ' fee disclosures';
        const empty = document.querySelector('[data-matrix-empty]'); if (empty) empty.hidden = count > 0;
    }
    [bankSearch,type].forEach(el => el?.addEventListener('input', filterBanks));
    document.querySelector('[data-fee-client]')?.addEventListener('change', event => {
        document.querySelectorAll('[data-fee-customer]').forEach(el => { el.hidden = el.dataset.feeCustomer !== event.target.value; });
    });
    document.querySelector('[data-directory-search]')?.addEventListener('input', event => {
        let count = 0;
        document.querySelectorAll('[data-directory-card]').forEach(card => { card.hidden = !text(card).includes(event.target.value.toLowerCase()); if (!card.hidden) count++; });
        document.querySelector('[data-directory-count]').textContent = count + ' banks';
    });
    const newsSearch = document.querySelector('[data-news-search]'), newsTopic = document.querySelector('[data-news-topic]');
    function filterNews() {
        let count = 0;
        document.querySelectorAll('[data-news-item]').forEach(item => {
            item.hidden = !text(item).includes((newsSearch?.value || '').toLowerCase()) || Boolean(newsTopic?.value && item.dataset.topic !== newsTopic.value);
            if (!item.hidden) count++;
        });
        const counter = document.querySelector('[data-news-count]'); if (counter) counter.textContent = count + ' headlines';
    }
    [newsSearch,newsTopic].forEach(el => el?.addEventListener('input',filterNews));
    function logoFallback(img) {
        const fallback = document.createElement('span'); fallback.className = 'institution-logo logo-initial'; fallback.textContent = img.alt.slice(0,2); img.replaceWith(fallback);
    }
    document.querySelectorAll('[data-source-logo]').forEach(img => { img.addEventListener('error', () => logoFallback(img), {once:true}); if (img.complete && !img.naturalWidth) logoFallback(img); });
    const form = document.getElementById('tax-form');
    const php = value => new Intl.NumberFormat('en-PH',{style:'currency',currency:'PHP'}).format(value);
    async function calculate() {
        if (!form) return;
        const button = form.querySelector('button[type=submit]'), error = document.getElementById('tax-error');
        error.textContent = ''; button.disabled = true;
        const payload = Object.fromEntries([...new FormData(form)].filter(([,value]) => value !== '').map(([key,value]) => [key,Number(value)]));
        try {
            const response = await fetch('/api/v1/taxes/calculate',{method:'POST',headers:{'Accept':'application/json','Content-Type':'application/json'},body:JSON.stringify(payload),signal:AbortSignal.timeout(15000)});
            const result = await response.json();
            if (!response.ok) throw new Error(Object.values(result.errors || {}).flat().join(' ') || result.message || 'Calculation failed.');
            document.querySelectorAll('[data-tax]').forEach(el => { el.textContent = php(result.amounts[el.dataset.tax]); });
        } catch (failure) { error.textContent = failure.message; }
        finally { button.disabled = false; }
    }
    form?.addEventListener('submit',event => { event.preventDefault(); if (form.reportValidity()) calculate(); });
    calculate();
    const toggle = document.getElementById('auto-location');
    let enabled = true;
    try { enabled = localStorage.getItem('pesolens-location-off') !== 'true'; } catch (_) {}
    if (toggle) toggle.checked = enabled;
    if (enabled && window.pesolensLocate) window.pesolensLocate(true);
    else document.querySelectorAll('[data-location-pill]').forEach(el => { el.textContent = '⌖ Location off'; });
    toggle?.addEventListener('change',() => {
        try { localStorage.setItem('pesolens-location-off',String(!toggle.checked)); } catch (_) {}
        if (toggle.checked) window.pesolensLocate?.(true);
        else { window.pesolensStopLocation?.(); const status = document.getElementById('location-status'); if (status) status.textContent = 'Location is off. Choose a region manually.'; }
    });
})();
