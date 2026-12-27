(() => {
    'use strict';
    const region = document.getElementById('location-region') || document.getElementById('region');
    const status = document.getElementById('location-status');
    const link = document.getElementById('region-link');
    const resume = document.getElementById('resume-location');
    const clear = document.getElementById('clear-location');
    const wages = location.pathname === '/wages';
    const cacheKey = 'pesolens-location-result-v2';
    let lookup = 0;

    function preference(key) {
        try { return localStorage.getItem('pesolens-' + key); } catch (_) { return null; }
    }
    function remember(key, value) {
        try {
            if (value) localStorage.setItem('pesolens-' + key, value);
            else localStorage.removeItem('pesolens-' + key);
        } catch (_) { /* The current page still works without storage. */ }
    }
    function message(text) {
        if (status) status.textContent = text;
    }
    function showRegion(code, label = '') {
        if (code && !/^[A-Z-]{1,6}$/.test(code)) return false;
        if (region && code && ![...region.options].some(option => option.value === code)) return false;
        if (region && (code || !wages)) region.value = code || '';
        document.querySelectorAll('[data-location-pill]').forEach(pill => {
            pill.textContent = code ? label || 'Region · ' + code : 'Choose region';
        });
        if (link) link.href = '/wages' + (code ? '?region=' + encodeURIComponent(code) : '') + '#calculator';
        return true;
    }
    function loadWages(code) {
        if (!wages || !code || region?.value !== code || region.selectedOptions[0]?.defaultSelected) return;
        const url = new URL(location.href);
        url.searchParams.set('region', code);
        location.replace(url.href);
    }
    function pause(code) {
        ++lookup; // Ignore a pending permission prompt or response after a manual choice.
        if (resume) resume.hidden = false;
        if (clear) clear.hidden = !code;
        showRegion(code);
        message(code ? 'Using your saved workplace region. Automatic detection is paused.' : 'Location is off. You can choose a workplace region manually.');
    }
    region?.addEventListener('change', () => {
        const code = region.value;
        remember('region', code);
        remember('region-manual', code ? 'true' : null);
        if (!code) remember('location-off', 'true');
        pause(code);
    });
    clear?.addEventListener('click', () => {
        remember('location-off', 'true');
        remember('region', null);
        remember('region-manual', null);
        remember('location-mode', null);
        try {
            sessionStorage.removeItem(cacheKey);
            sessionStorage.removeItem('pesolens-location-result');
            sessionStorage.removeItem('pesolens-ip-location');
        } catch (_) {}
        pause(null);
    });
    resume?.addEventListener('click', () => {
        remember('location-off', null);
        remember('region-manual', null);
        resume.hidden = true;
        clear.hidden = false;
        locate();
    });
    window.addEventListener('storage', event => {
        if (event.newValue !== 'true') return;
        if (event.key === 'pesolens-location-off' || event.key === 'pesolens-region-manual') {
            pause(preference('region'));
        }
    });

    async function permissionState() {
        try { return (await navigator.permissions.query({ name: 'geolocation' })).state; }
        catch (_) { return 'unknown'; } // Some browsers only support getCurrentPosition.
    }
    async function devicePosition() {
        try {
            return await new Promise((resolve, reject) => navigator.geolocation.getCurrentPosition(resolve, reject,
                { enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 }));
        } catch (_) { return null; }
    }
    async function requestPlace(source, body) {
        const response = await fetch('/tools/location/' + source, {
            method: 'POST', credentials: 'same-origin', signal: AbortSignal.timeout(15000),
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(body),
        });
        if (response.status === 419) {
            const error = new Error('Your session expired. Reload this page to try again.');
            error.retryAfter = 0;
            throw error;
        }
        if (response.status === 429) {
            const error = new Error('Location lookup limit reached. Choose a region manually or try again later.');
            error.retryAfter = Number(response.headers.get('Retry-After')) || 300;
            throw error;
        }
        if (!response.ok) throw new Error('Location lookup is unavailable. Choose your workplace region manually.');
        return response.json();
    }
    function cachedResult(permission) {
        try {
            const saved = JSON.parse(sessionStorage.getItem(cacheKey));
            if (!saved || !(saved.until > Date.now()) || (!saved.place && !saved.error)) return null;
            if (permission === 'denied' && saved.source === 'device') return null;
            if (permission === 'granted' && saved.source === 'ip' && saved.permission !== 'granted') return null;
            return saved;
        } catch (_) { return null; }
    }
    function display({ place, source, error }) {
        if (error) return message(error);
        const provider = source === 'device' ? 'OpenStreetMap Nominatim' : 'IPWhois (approximate IP)';
        const name = [place.city, place.region_name].filter(Boolean).join(' · ');
        message([name, provider, place.message].filter(Boolean).join(' · '));
        if (!place.region || !showRegion(place.region, place.city || place.region_name)) return;
        remember('region', place.region);
        loadWages(place.region);
    }
    async function locate() {
        const id = ++lookup;
        const permission = await permissionState();
        if (id !== lookup) return;
        const saved = cachedResult(permission);
        if (saved) return display(saved);

        let position = null;
        if (permission !== 'denied' && navigator.geolocation) {
            message('Waiting for your browser’s location permission…');
            position = await devicePosition();
        }
        if (id !== lookup) return;
        const source = position ? 'device' : 'ip';
        const body = position ? {
            latitude: Math.round(position.coords.latitude * 100) / 100,
            longitude: Math.round(position.coords.longitude * 100) / 100,
        } : {};
        message(position ? 'Finding your region…' : 'Estimating your region from your IP address…');
        const result = { source, permission };
        try {
            result.place = await requestPlace(source, body);
            result.until = Date.now() + 3600000;
        } catch (error) {
            result.error = error.name === 'Error' ? error.message : 'Location lookup is unavailable. Choose your workplace region manually.';
            result.until = Date.now() + (error.retryAfter ?? 300) * 1000;
        }
        if (id !== lookup) return;
        try { sessionStorage.setItem(cacheKey, JSON.stringify(result)); } catch (_) {}
        display(result);
    }

    // A shared calculator URL always takes precedence over this browser's defaults.
    if (wages && new URLSearchParams(location.search).has('region')) {
        showRegion(region?.value);
        return;
    }
    const savedRegion = preference('region');
    if (preference('location-off') === 'true' || (savedRegion && preference('region-manual') === 'true')) {
        pause(savedRegion);
        loadWages(savedRegion);
    } else {
        // Keep the wage form aligned with its server-rendered figures until detection succeeds.
        if (!wages) showRegion(savedRegion);
        locate();
    }
})();
