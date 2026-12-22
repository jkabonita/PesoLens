(() => {
    'use strict';
    const data = JSON.parse(document.getElementById('money-data')?.textContent || '{"fx":[]}');
    const rates = Object.fromEntries(data.fx.map(row => [row.key, Number(row.value)]));
    rates.PHP = 1;
    const amount = document.getElementById('fx-amount'), from = document.getElementById('fx-from'), to = document.getElementById('fx-to');
    const money = value => new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', maximumFractionDigits: 2 }).format(value);
    function convert() {
        if (!amount || !from || !to) return;
        const output = document.getElementById('fx-output'), unit = document.getElementById('fx-unit');
        const value = Number(amount.value), ratio = rates[from.value] / rates[to.value];
        if (!amount.value || !Number.isFinite(value) || value < 0 || value > 1e9 || !Number.isFinite(ratio)) {
            output.textContent = 'Enter an amount from 0 to 1 billion'; unit.textContent = ''; return;
        }
        output.textContent = new Intl.NumberFormat('en-PH', { maximumFractionDigits: 2 }).format(value * ratio) + ' ' + to.value;
        unit.textContent = '1 ' + from.value + ' = ' + new Intl.NumberFormat('en-PH', { maximumFractionDigits: 6 }).format(ratio) + ' ' + to.value;
    }
    [amount, from, to].forEach(control => control?.addEventListener('input', convert));
    document.getElementById('fx-swap')?.addEventListener('click', () => { [from.value, to.value] = [to.value, from.value]; convert(); });
    convert();
    const count = document.getElementById('transfer-count');
    function transferEstimate() {
        if (!count) return;
        const value = Number(count.value);
        document.querySelectorAll('[data-bank-card]').forEach(card => {
            const fee = card.dataset.unlimited === 'true' ? 0 : Math.max(0, value - Number(card.dataset.allowance)) * Number(card.dataset.fee);
            card.querySelector('[data-transfer-estimate]').textContent = !count.value || !Number.isInteger(value) || value < 0 || value > 1000 ? 'Check input' : money(fee);
        });
    }
    count?.addEventListener('input', transferEstimate); transferEstimate();
    document.querySelectorAll('[data-bank-filter]').forEach(button => button.addEventListener('click', () => {
        document.querySelectorAll('[data-bank-filter]').forEach(item => { item.classList.toggle('active', item === button); item.setAttribute('aria-pressed', String(item === button)); });
        let shown = 0;
        document.querySelectorAll('[data-bank-card]').forEach(card => { card.hidden = button.dataset.bankFilter === 'free' && card.dataset.unlimited !== 'true'; if (!card.hidden) shown++; });
        document.getElementById('bank-empty').hidden = shown > 0;
    }));
    const region = document.getElementById('location-region') || document.getElementById('region');
    const status = document.getElementById('location-status');
    let locationEnabled = true;
    const link = document.getElementById('region-link');
    function chooseRegion(value, remember = true) {
        if (!value) return;
        if (region && ![...region.options].some(option => option.value === value)) return;
        if (!/^[A-Z-]{1,6}$/.test(value)) return;
        if (region) region.value = value;
        document.querySelectorAll('[data-location-pill]').forEach(pill => { pill.textContent = 'Region · ' + value; });
        if (link) link.href = '/wages?region=' + encodeURIComponent(value) + '#calculator';
        if (remember) { try { localStorage.setItem('pesolens-region', value); } catch (_) {} }
    }
    region?.addEventListener('change', () => { chooseRegion(region.value); try { localStorage.setItem('pesolens-region-manual', 'true'); } catch (_) {} if (status) status.textContent = 'Workplace region selected manually. Automatic location will not replace it.'; });
    try { if (!new URLSearchParams(location.search).has('region')) chooseRegion(localStorage.getItem('pesolens-region'), false); } catch (_) {}
    if (location.pathname === '/wages' && !location.search && region?.value && !region.selectedOptions[0].defaultSelected && [...region.options].some(option => option.defaultSelected)) {
        location.replace('/wages?region=' + encodeURIComponent(region.value) + location.hash);
    }
    async function post(url, body) {
        const response = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify(body), signal: AbortSignal.timeout(15000) });
        if (response.status === 419) throw new Error('Your session expired. Reload the page and try again.');
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || 'Location lookup failed.');
        return result;
    }
    function applyLocation(result, provider) {
        if (!locationEnabled) return;
        let manual = false;
        try { manual = localStorage.getItem('pesolens-region-manual') === 'true'; } catch (_) {}
        if (result.region && !manual) chooseRegion(result.region);
        if (!manual) document.querySelectorAll('[data-location-pill]').forEach(pill => { pill.textContent = result.region_name ? (result.city || result.region_name) : 'Choose region'; pill.title = (result.city || '') + ' · ' + (result.region_name || 'Region unavailable') + ' · ' + provider; });
        if (result.region && location.pathname === '/wages' && !new URLSearchParams(location.search).has('region')) {
            const next = new URL(location.href); next.searchParams.set('region', (manual && region?.value) || result.region); location.replace(next.href);
        }
        if (status) status.textContent = (result.city ? result.city + ' · ' : '') + (result.region_name ? result.region_name + '. ' : '') + (result.message || '') + ' Source: ' + provider + '.' + (manual ? ' Your manually selected workplace region is retained.' : '');
    }
    let locating = false;
    async function ipLocation() {
        if (!locationEnabled) return;
        if (status) status.textContent = 'Looking up approximate IP location with IPWhois…';
        try {
            const saved = JSON.parse(sessionStorage.getItem('pesolens-ip-location') || 'null');
            if (saved && Date.now() - saved.at < 3600000) { applyLocation(saved.place, 'IPWhois (cached approximate IP)'); return; }
        } catch (_) {}
        const response = await fetch('https://ipwho.is/?fields=success,country_code,region,city,message', { signal: AbortSignal.timeout(10000), referrerPolicy: 'no-referrer' });
        const place = await response.json();
        if (!locationEnabled) return;
        if (!response.ok || !place.success) throw new Error('Approximate IP location is unavailable. Select your region manually.');
        const result = await post('/tools/location/map', { country_code: place.country_code, region: place.region, province: place.region, city: place.city });
        try { sessionStorage.setItem('pesolens-ip-location', JSON.stringify({ at: Date.now(), place: result })); } catch (_) {}
        applyLocation(result, 'IPWhois (approximate IP)');
    }
    async function locate(useDevice) {
        if (locating) return; locating = true;
        locationEnabled = true;
        const buttons = [document.getElementById('detect-device'), document.getElementById('detect-ip')].filter(Boolean);
        buttons.forEach(button => { button.disabled = true; });
        try {
            if (useDevice && navigator.geolocation) {
                if (status) status.textContent = 'Your browser will ask for location permission. You can decline and use approximate IP location.';
                try {
                    const position = await new Promise((resolve, reject) => navigator.geolocation.getCurrentPosition(resolve, reject, { enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 }));
                    if (!locationEnabled) return;
                    const result = await post('/tools/location/device', { latitude: Math.round(position.coords.latitude * 100) / 100, longitude: Math.round(position.coords.longitude * 100) / 100 });
                    applyLocation(result, 'OpenStreetMap Nominatim');
                } catch (error) {
                    if (error.code === 1 || error.code === 2 || error.code === 3) await ipLocation();
                    else await ipLocation();
                }
            } else await ipLocation();
        } catch (error) { if (locationEnabled) { if (status) status.textContent = (error.name === 'TimeoutError' ? 'Location lookup timed out.' : error.message) + ' You can choose a region manually.'; document.querySelectorAll('[data-location-pill]').forEach(pill => { pill.textContent = 'Choose region'; }); } }
        finally { locating = false; buttons.forEach(button => { button.disabled = false; }); }
    }
    function rememberMode(mode) { try { localStorage.setItem('pesolens-location-mode', mode); } catch (_) {} }
    document.getElementById('detect-device')?.addEventListener('click', () => { rememberMode('device'); locate(true); });
    document.getElementById('detect-ip')?.addEventListener('click', () => { rememberMode('ip'); locate(false); });
    window.pesolensLocate = locate;
    window.pesolensStopLocation = () => { locationEnabled = false; document.querySelectorAll('[data-location-pill]').forEach(pill => { pill.textContent = 'Choose region'; }); };
    document.getElementById('clear-location')?.addEventListener('click', () => {
        try { localStorage.removeItem('pesolens-region'); localStorage.removeItem('pesolens-location-mode'); } catch (_) {}
        try { localStorage.removeItem('pesolens-region-manual'); } catch (_) {}
        try { localStorage.setItem('pesolens-location-off', 'true'); } catch (_) {}
        try { sessionStorage.removeItem('pesolens-ip-location'); } catch (_) {}
        if (region && region.id === 'location-region') region.value = '';
        if (link) link.href = '/wages#calculator';
        if (status) status.textContent = 'Saved region removed. Location is off.';
        window.pesolensStopLocation();
        const autoToggle = document.getElementById('auto-location'); if (autoToggle) autoToggle.checked = false;
    });
})();
