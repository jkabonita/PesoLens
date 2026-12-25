<section class="location-section">
    <div>
        <span class="eyebrow">CLOSER TO HOME</span>
        <h1 class="page-title">Your region.<br><em>Your starting point.</em></h1>
        <p>PesoLens asks your browser for your location automatically. If you decline or your device can’t provide a location, we send your public IP address to IPWhois to estimate your region.</p>
        <p class="location-consent">VPNs and mobile networks can make this estimate inaccurate. If you work in a different region, select it here to save it on this device.</p>
    </div>
    <div class="location-box">
        <label for="location-region">Confirm your workplace region</label>
        <select id="location-region" aria-describedby="location-status">
            <option value="">Select your region</option>
            @foreach($regionNames as $code => $label)
                <option value="{{ $code }}">{{ $label }} ({{ $code }})</option>
            @endforeach
        </select>
        <p id="location-status" role="status">Checking location permission…</p>
        <a class="button primary" id="region-link" href="/wages#calculator">Open regional wage calculator ↗</a>
        <button type="button" class="text-link" id="resume-location" hidden>Detect my region automatically</button>
        <button type="button" class="text-link" id="clear-location">Forget my region &amp; turn off</button>
        <p class="small-print">You can change location permission in your browser’s site settings. IP estimates are reused for up to an hour.</p>
        <small>We round device coordinates to two decimal places before sending them to OpenStreetMap Nominatim. Location lookups save no precise coordinates or raw IP addresses. Map data © OpenStreetMap contributors.</small>
    </div>
</section>
