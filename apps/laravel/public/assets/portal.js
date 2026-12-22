(() => {
    'use strict';
    document.querySelectorAll('.site-header nav a').forEach(a => {
        if (a.pathname === location.pathname) a.setAttribute('aria-current', 'page');
    });
    const text = el => (el.textContent || '').toLocaleLowerCase();
    function paginator(name, items, size) {
        const element = document.querySelector('[data-pagination="' + name + '"]');
        let page = 0, matching = [...items];
        function render(next, reset = true) {
            if (next) matching = next;
            if (reset) page = 0;
            const pages = Math.max(1, Math.ceil(matching.length / size));
            page = Math.min(page, pages - 1);
            items.forEach(item => { item.hidden = true; });
            matching.slice(page * size, (page + 1) * size).forEach(item => { item.hidden = false; });
            if (!element) return;
            element.hidden = matching.length <= size;
            element.querySelector('[data-page-prev]').disabled = page === 0;
            element.querySelector('[data-page-next]').disabled = page === pages - 1;
            element.querySelector('[data-page-status]').textContent = 'Page ' + (page + 1) + ' of ' + pages + ' · ' + matching.length + ' results';
        }
        element?.querySelector('[data-page-prev]').addEventListener('click', () => { page--; render(null, false); });
        element?.querySelector('[data-page-next]').addEventListener('click', () => { page++; render(null, false); });
        render();
        return render;
    }
    const feeRows = [...document.querySelectorAll('[data-fee-row]')];
    const feePages = paginator('fees', feeRows, 15);
    const bankSearch = document.querySelector('[data-bank-search]'), type = document.querySelector('[data-bank-type]');
    function filterBanks() {
        const matching = feeRows.filter(row => (text(row) + ' ' + (row.dataset.search || '').toLowerCase()).includes((bankSearch?.value || '').toLowerCase()) && (!type?.value || row.dataset.type === type.value));
        const count = matching.length;
        feePages(matching);
        const counter = document.querySelector('[data-matrix-count]'); if (counter) counter.textContent = count + ' fee disclosures';
        const empty = document.querySelector('[data-matrix-empty]'); if (empty) empty.hidden = count > 0;
    }
    [bankSearch,type].forEach(el => el?.addEventListener('input', filterBanks));
    document.querySelector('[data-fee-client]')?.addEventListener('change', event => {
        document.querySelectorAll('[data-fee-customer]').forEach(el => { el.hidden = el.dataset.feeCustomer !== event.target.value; });
    });
    const directoryCards = [...document.querySelectorAll('[data-directory-card]')];
    const directoryPages = paginator('directory', directoryCards, 24);
    document.querySelector('[data-directory-search]')?.addEventListener('input', event => {
        const matching = directoryCards.filter(card => (text(card) + ' ' + (card.dataset.search || '').toLowerCase()).includes(event.target.value.toLowerCase()));
        directoryPages(matching);
        document.querySelector('[data-directory-count]').textContent = matching.length + ' banks';
        document.querySelector('[data-directory-empty]').hidden = matching.length > 0;
    });
    const newsSearch = document.querySelector('[data-news-search]'), newsTopic = document.querySelector('[data-news-topic]'), newsPublisher = document.querySelector('[data-news-publisher]');
    const newsItems = [...document.querySelectorAll('[data-news-item]')];
    const newsPages = paginator('news', newsItems, 18);
    function filterNews() {
        const matching = newsItems.filter(item => text(item).includes((newsSearch?.value || '').toLowerCase()) && (!newsTopic?.value || item.dataset.topic === newsTopic.value) && (!newsPublisher?.value || item.dataset.publisher === newsPublisher.value));
        const count = matching.length;
        newsPages(matching);
        const counter = document.querySelector('[data-news-count]'); if (counter) counter.textContent = count + ' headlines';
        const empty = document.querySelector('[data-news-empty]'); if (empty) empty.hidden = count > 0;
    }
    [newsSearch,newsTopic,newsPublisher].forEach(el => el?.addEventListener('input',filterNews));
    function logoFallback(img) {
        const fallback = document.createElement('span'); fallback.className = 'institution-logo logo-initial'; fallback.textContent = img.dataset.logoInitials || img.alt.slice(0,2); fallback.setAttribute('aria-label', img.alt + ' unavailable; initials shown'); fallback.title = 'Official identity image unavailable'; img.replaceWith(fallback);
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
            const response = await fetch('/tools/taxes/calculate',{method:'POST',credentials:'same-origin',headers:{'X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content,'Accept':'application/json','Content-Type':'application/json'},body:JSON.stringify(payload),signal:AbortSignal.timeout(15000)});
            if (response.status === 419) throw new Error('Your session expired. Reload the page and try again.');
            const result = await response.json();
            if (!response.ok) throw new Error(Object.values(result.errors || {}).flat().join(' ') || result.message || 'Calculation failed.');
            document.querySelectorAll('[data-tax]').forEach(el => { el.textContent = php(result.amounts[el.dataset.tax]); });
        } catch (failure) { error.textContent = failure.message; }
        finally { button.disabled = false; }
    }
    form?.addEventListener('submit',event => { event.preventDefault(); if (form.reportValidity()) calculate(); });
    calculate();
    const toggle = document.getElementById('auto-location');
    let enabled = false;
    try { enabled = localStorage.getItem('pesolens-location-off') === 'false'; } catch (_) {}
    if (toggle) toggle.checked = enabled;
    if (enabled && window.pesolensLocate) window.pesolensLocate(true);
    toggle?.addEventListener('change',() => {
        try { localStorage.setItem('pesolens-location-off',String(!toggle.checked)); } catch (_) {}
        if (toggle.checked) window.pesolensLocate?.(true);
        else { window.pesolensStopLocation?.(); const status = document.getElementById('location-status'); if (status) status.textContent = 'Location is off. Choose a region manually.'; }
    });
})();
