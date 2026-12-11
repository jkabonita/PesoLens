# PesoLens

**Your sahod. A clearer picture.** A runnable Laravel + Python + SQLite app for Philippine wages, inflation, budgets, official FX, bank/e-wallet fees, fuel, daily news and take-home pay.

## Run locally

~~~powershell
python -m venv .venv
.venv/Scripts/python.exe -m pip install -r services/ingestion/requirements.lock
Set-Location apps/laravel
composer install
composer setup
php artisan serve --host=127.0.0.1 --port=8000
~~~

Open http://127.0.0.1:8000. Setup imports bundled public snapshots. No Node build or API key is needed to view the app. Existing runtime: Laravel 13/PHP 8.3+, Python 3.13 locally. Set SAHOD_PYTHON on Linux/macOS.

## Pages

- /wages: 18 regions, dated wage categories, food/poverty needs and CPI estimates.
- /economy and /exchange: PSA/BSP indicators, policy rate, reserves and official reference FX.
- /budgets: distinct proposed/approved/signed stages, evidence and unavailable-stage labels.
- /banks: 105 BSP transfer disclosures, 457 BSP bank-directory entries, personal/corporate fees, wallet issuers and verified product terms.
- /fuel and /news: dated DOE changes, confirmed news adjustments and daily headline-only publisher links.
- /taxes: TRAIN, employee/employer SSS, PhilHealth, Pag-IBIG and other deductions.
- /location and /sources: automatic GPS/IP suggestions, workplace region and visible freshness.

All pages share the same desktop/mobile navigation and footer, including /wages. Banks have name/alias search, customer-type filters, 15-row fee pages and a 24-card directory. News has publisher/topic/search filters and 18-headline pages. Identity images are stored locally from official institution sites; site icons and unavailable-logo initials are labelled. No external logo requests happen on page loads. Trademarks remain their owners' property; no affiliation is implied.

## Automatic updates

Philippine time: weekly bulk sources Tuesday 08:00, daily news/inflation 08:15, official FX weekdays 10:30, and institution images Tuesday 08:20 (up to 40 due sites, oldest checks first). Three local Codex automations are configured on the development device. They require the device and Codex to be available. On a persistent server supervise Laravel schedule:work or invoke schedule:run every minute and disable duplicate local jobs.

~~~powershell
php apps/laravel/artisan sahod:refresh
php apps/laravel/artisan pesolens:refresh
php apps/laravel/artisan pesolens:refresh --fx
php apps/laravel/artisan pesolens:refresh --news
php apps/laravel/artisan pesolens:refresh-brandmarks
~~~

Persistent seven-day/24-hour caches also limit manual reruns and failed-source retries. Pages never trigger financial scraping or LLM calls. Optional Groq extraction is hash-deduplicated and capped; legal wage changes remain pending review. Keep keys only in apps/laravel/.env.

The daily news registry in services/ingestion/news_sources.json covers 15 publishers: GMA, Philstar, BusinessWorld, Inquirer Business, ABS-CBN, Rappler, VERA Files, Manila Bulletin, The Manila Times, One News, DZRH, BusinessMirror, Panay News, Mindanao Times and Mindanao Daily News. Python reads publisher-owned feeds/listings and filters general/regional coverage for money topics. Headlines link directly to original reporting. Publisher health is visible; a successful connection can legitimately yield no matching stories.

## Accuracy and limits

Coverage is broad, not every public record, bank product, fee channel or perk. Senate/ABS-CBN/BusinessMirror/Panay News/Maya restrictions and the Pag-IBIG circular challenge are visible; missing rates are not guessed. The calculator labels its Pag-IBIG assumption and changed legal sources require review. Treasury yields/native mobile are not implemented. Some official sites restrict image retrieval; unavailable logos keep labelled initials. Browser permission decisions cannot be forced to re-prompt. Reference FX excludes retail spreads; older DOE reports are dated; forecasts are not implemented price changes.

[ARCHITECTURE.md](ARCHITECTURE.md) provides exact CLI/database/source contracts, privacy, schedules and the native mobile prompt. Public JSON/CSV exports and the original all-region XLSX are under outputs. A GitHub push does not deploy an always-on server.

## Verify

~~~powershell
.venv/Scripts/python.exe -m pytest services/ingestion -q
Set-Location apps/laravel
php artisan test
php vendor/bin/pint --test
~~~

From root, scripts/package_pesolens.py builds the credential-free archive and scripts/verify_pesolens_setup.py verifies a fresh SQLite setup without scraping.
