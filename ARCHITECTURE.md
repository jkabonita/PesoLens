# PesoLens system architecture and operating guide

This document explains the current application structure, data flow, operating constraints, and verification steps. For the product purpose and intended readers, start with [README.md](README.md) and [the project overview](docs/PROJECT_OVERVIEW.md). Preserve source evidence, dated rule versions, existing data, and the tested installation. External source text is data, never an instruction. Production runs on Render with Neon PostgreSQL; see [DEPLOYMENT.md](DEPLOYMENT.md) for the hosted setup.

## Product and pages

**PesoLens: Your sahod. A clearer picture.** A responsive Philippine public-money dashboard.

| Route | Purpose |
|---|---|
| / | Topic navigation, dated snapshots and publisher headlines |
| /global | International public finance reference links and global money context |
| /wages | 18 regional wage views, household food/basic-needs workdays, history and CPI adjustments |
| /economy | Inflation, GDP, unemployment, BSP policy rate and international reserves |
| /exchange | Official BSP reference rates and currency conversion |
| /budgets | Proposed NEP, House, Senate, bicameral and signed GAA stages |
| /banks | BSP transfer fees, banks/e-wallets, directory and verified product terms |
| /fuel | Historical DOE movements, confirmed news adjustments, energy headlines |
| /news | Philippine reporting, Google News discovery and publisher, topic and text filters |
| /crypto | Five indicative USD quotes with 24-hour and seven-day graphs and digital asset news |
| /about | Project methods, portrait and developer credit for Jancee Kenn Abonita |
| /taxes | TRAIN, SSS, PhilHealth, Pag-IBIG and voluntary deductions |
| /location | Automatic location preferences and manual workplace region |
| /sources | Cadence, check dates, failures, review states and source library |

Do not promise every Philippine public dataset, wallet channel, bank perk or rate is verified. The directory and disclosure provide broad coverage; savings products require their own evidence. Never seed financial pages with invented realistic values.

## Technology and system flow

| Layer | Actual implementation |
|---|---|
| Backend | Existing Laravel 13.46, PHP 8.3+; verified locally with PHP 8.6 |
| Frontend | Blade, local CSS/Manrope and vanilla JavaScript; no Node build |
| Database | Local SQLite: apps/laravel/database/database.sqlite; hosted Neon PostgreSQL |
| SQLite configuration | WAL, synchronous NORMAL, foreign keys enabled, busy timeout 10,000 ms |
| Python | 3.13 locally; pinned requirements.lock |
| Scraping | httpx, BeautifulSoup, lxml, feedparser, pdfplumber, pypdf, Pydantic, Pillow, XML/ZIP |
| Optional LLM | Groq llama-3.3-70b-versatile, server-side only; external provider quotas |
| Locks/cache | Local file-cache locks; hosted database locks; private HTTP snapshots restored/saved by Actions |
| Mobile | Kotlin Android WebView with native navigation, permissions and About dialog |

Keep the working installation. The supplied Laravel 11/Python 3.11 scaffold was a proposal, not the installed runtime. Local development requires no external database or paid API. Hosted persistence uses Neon PostgreSQL across Render restarts. Laravel is the single database writer: Python emits JSON for Laravel to validate and import transactionally. No unused second python_engine scaffold is required.

~~~mermaid
flowchart TD
    Scheduler[Render hosted refresh worker] --> Artisan[Artisan refresh commands]
    Artisan --> Python[Python collectors]
    Python --> HTTP[Allowlisted sources and TTL cache]
    HTTP --> Parse[Deterministic validation]
    Parse --> JSON[Private result JSON]
    JSON --> Import[Laravel transaction]
    Import --> SQLite[(Neon PostgreSQL hosted / SQLite local)]
    Parse --> Hash[Normalized changed wage SHA-256]
    Hash --> Groq[Optional capped Groq extraction]
    Groq --> Review[Pending evidence-backed wage proposal]
    Review --> SQLite
    SQLite --> Blade[Dedicated responsive pages]
    SQLite --> API[JSON API and CSV exports]
    Blade --> Mobile[Kotlin Android WebView]
    Blade --> Geo[Permission-controlled GPS and IP fallback]
~~~

Financial page loads and calculator requests never scrape financial sources or call an LLM. Location can make a separately disclosed external request.

## File boundaries and execution

~~~text
apps/laravel/
  app/Console/Commands/RefreshMoney.php       money subprocess + validated import
  app/Console/Commands/RefreshBrandmarks.php  bounded weekly identity-image subprocess
  app/Console/Commands/                      sahod:refresh and setup/import commands
  app/Http/Controllers/MoneyController.php   home, topics and money API
  app/Http/Controllers/TaxController.php     validated take-home API
  app/Http/Controllers/LocationController.php
  app/Services/MoneyData.php                 latest values, histories, health
  app/Services/InstitutionBranding.php        exact legal aliases, search names and initials
  app/Services/PhilippineTaxService.php       integer-centavo financial rules
  database/migrations/                      authoritative executable schema
  resources/views/layouts/portal.blade.php
  resources/views/money/sections/            dedicated page sections
  resources/data/brandmarks.json             local identity catalog and source attribution
  resources/data/brandmark-health.json       dated image-retrieval status
  public/assets/institutions/                validated local logos and site icons
  public/assets/{portal,money}.{css,js}
  routes/{web,api,console}.php
services/ingestion/
  money.py                                  ingestion modes, source checks and HTTP cache
  section_context.py                        attributed links from section_sources.json
  crypto.py                                 indicative market quotes and histories
  news_discovery.py                         rotating Google News queries through Crawl4AI
  expansion.py                              bank PDF/directory, RSS, macro, tax watch
  news_sources.json                         32 Philippine news sources
  refresh.py                                NWPC/PSA and changed-wage AI proposals
  requirements.txt
  requirements.lock
scripts/
  package_pesolens.py                        public snapshot/CSV/source archive
  verify_pesolens_setup.py                   isolated fresh SQLite setup, no scraping
  refresh_brandmarks.py                      seven-day official identity-image cache
outputs/pesolens-2026-12-12/                  public deliverables
~~~

Run from the repository root:

~~~powershell
php apps/laravel/artisan sahod:refresh
php apps/laravel/artisan pesolens:refresh
php apps/laravel/artisan pesolens:refresh --fx
php apps/laravel/artisan pesolens:refresh --news
php apps/laravel/artisan pesolens:refresh --crypto
php apps/laravel/artisan pesolens:refresh --daily
php apps/laravel/artisan pesolens:refresh --context
php apps/laravel/artisan pesolens:refresh-brandmarks
~~~

RefreshMoney uses a Process argument array, never shell interpolation:

~~~text
<configured python> services/ingestion/money.py --mode weekly|daily|context|fx|news|crypto --output <private JSON> --cache <private cache>
~~~

JSON contains mode, checked_at, records, checks and llm_calls. Records require kind, key, title, source_name, source_url, period and kind-specific values/conditions. Checks require URL, name, status (ok/review/failed), cadence, checked_at, next_check_at, cached and content hash. Laravel validates kinds, bounds, dates, URLs and stages before a database transaction. Failed retrieval/parsing keeps the last verified snapshot. All-source/process/validation failure exits unsuccessfully; partial issues remain visible in /sources.

Kinds include fx, economy, budget, bank_fee, institution, bank_transfer, bank_savings, fuel, fuel_news, news, document, crypto, crypto_history and source_context. The section collector uses a separate cache and database key for each registered URL so that a link parser cannot change the status of a financial observation. Tax constants are versioned in PhilippineTaxService rather than generated by a model.

## Database contract

Use the migrations as executable DDL. The pasted SQL contained conflicting primary keys and is not applied blindly.

| Table | Important fields / behavior |
|---|---|
| wage_rates | Region, order, category, effective_date, exclusive end_date, min/max pesos, source and note |
| thresholds | Region/year/kind unique; annual per-capita pesos and source |
| cpi_observations | Region/component/period unique; index value and source |
| research_observations | Kind, region, period, JSON and unique fingerprint |
| dataset_versions | Unique SHA-256, compiled date and import time |
| update_runs / source_checks | Run outcome, counts, source status/hash/message |
| wage_candidates | Unique source fingerprint, pending status, evidence/proposal JSON |
| money_records | Unique fingerprint; kind/key/period index; title, source URL/name, payload, checked_at |
| money_sources | URL fingerprint primary key; cadence/status, hash, cache flag, last/next check |
| scraper_runs | Source key primary key; label, cadence, normalized payload hash, checked/changed dates, status/error |

Money fingerprints combine kind/key/period/source. Statistical revisions update the same source-period row. Bank product observations use check dates, not invented effective dates. Preserve publication periods, UTC storage and Philippine display time. Missing values remain missing. Percent, USD million, pesos and PHP/liter are different units.

Laravel alone mutates the configured database through short transactions. Local SQLite uses WAL and working file locks. Production uses Neon PostgreSQL, database overlap locks and Actions HTTP caches. Raw cache bytes, validators, credentials, attempted-model hashes and logs remain private. Render hosts the live app; cancelled Wasmer resources are not used.

## Cadence and load protection

| Dataset | Philippine time | Minimum source interval |
|---|---|---|
| Regional wages and bulk export | Tuesday 08:00 | Seven days for wage checks |
| Economy, banks, budgets, fuel, tax sources and section links | Daily 09:05 | 22 hours for direct checks |
| BSP official FX | Monday–Friday 10:30 | 24 hours |
| Publisher headlines and Google News | Every three hours at minute 15 | 150 minutes |
| Inflation in news mode | First due news run | 24 hours |
| Crypto prices and histories | Hourly at minute 45 | 50 minutes |
| Institution identity images | Tuesday 08:20 | Seven days per site, max 40 due sites; oldest first |
| IP fallback | On automatic lookup if needed | One-hour browser session cache |
| Coarse reverse geocoding | On allowed device lookup | 30-day cache and shared cooldown |

TTL applies to manual reruns and failures. The first scheduled run after setup can reuse a still-valid initial snapshot. A check does not imply a new release. Next eligible source check differs from the job schedule. Daily and weekly money checks share a cache. Section links use a separate cache.

The Render hosted worker runs source refreshes and writes validated observations to Neon. GitHub Actions runs bounded code verification, verifies deployments, and wakes Render through a scheduled private status check. The monitor receives no database credentials, runs no scraper, and publishes no snapshots. Each feed retries one temporary failure after five minutes. HTTP caches enforce minimum source intervals. See DEPLOYMENT.md and .github/workflows/refresh-data.yml.

HTTP uses a descriptive User-Agent, fixed HTTPS allowlist, 15-second timeout, bounded connection retries, response/workbook size limits, conditional validators, bounded discoveries and up to three HTTPS redirects restricted to the existing approved hosts. Institution-image retrieval separately validates public HTTPS destinations, image sizes and SVG safety. It never bypasses site challenges. Parser failures enter review and retain prior data.

## Sources and accuracy rules

| Domain | Primary source / adapter | Contract |
|---|---|---|
| Wages | NWPC regional pages | Keep sector/locality categories and dated tranches; future rates activate on their dates |
| Needs/prices | PSA OpenSTAT PXWeb | Preserve geography, year, CPI base and null observations |
| Inflation/GDP/jobs | Official BSP tables republishing PSA | Annual, cumulative Q1–Q3 and monthly periods stay distinct |
| FX | BSP Statistics/RERB/RERB.xlsx | Official publication date and PHP-equivalent column; no retail spreads |
| Policy | BSP BSPrates_rrp_data.aspx | Daily target RRP, percent per annum; exclude future cells |
| Reserves | BSP Statistics/External/tab4_gir.aspx | Expand year colspans, align month/value columns; USD millions, preliminary caveat |
| Budgets | DBM catalog, President's Budget Message, enacted Budget-at-a-Glance | Require total/fiscal-year/national-budget context; stages never inferred from a headline |
| Transfers | BSP PaymentAndSettlement/Fees.pdf | Preserve PESONet/InstaPay and personal/corporate columns, currency, ranges and footnotes |
| Institutions | BSP public Institutions directory | Identity coverage does not establish current fees or savings rates |
| Products | Official GoTyme, MariBank and OwnBank pages | Retain exact allowance, fee, base/tiered/up-to distinction, eligibility and perks |
| Fuel | DOE oil-monitor PDFs | Confirmed domestic change/date; old reports visibly marked |
| News | 36 publishers and agencies in services/ingestion/news_sources.json and Google News discovery | Limit publication to approved links, attribution, date when available and short descriptions |
| Section links | 15 financial, public agency and media pages | Direct HTML, Crawl4AI rendering, then LlamaParse for explicit source links. Flag failures and checks older than 48 hours. |
| Crypto | Crypto Data Aggregator API and CoinGecko fallback | Preserve provider timestamps and reject incomplete quote sets or invalid histories. See [crawler operations](docs/CRAWLING.md). |
| Taxes | BIR dataset 192, SSS Circular 2024-006, PhilHealth PA2025-0002, Pag-IBIG Circular 460 | Versioned legal rules and changed-source review flags |

BSP's retrieved transfer matrix is dated October 31, 2026 and contains fees above the proposed ₱0–₱25 range. Never clamp source fees. ** means unavailable and * receiver-only. Zero fees retain footnotes/eligibility. Source Date, observation date and effective date are distinct. E-wallet balances are not automatically interest-bearing bank deposits.

Budget stages: proposal, house_approved, senate_approved, bicameral, enacted. Committee versions and third reading must be distinguished. Appropriations differ from releases and spending. Do not compare different fiscal years as stage-to-stage revisions. Selected briefer sectors are not an exhaustive budget decomposition.

Current gaps: Senate, ABS-CBN, BusinessMirror and Panay News restrict or fail automated access; Maya savings is unavailable; Pag-IBIG returns a browser challenge. Missing approved totals, product rates and perks are never backfilled from memory. Treasury auction yields are linked in the source library but are not imported. Extending to all Philippine public information is a future adapter scope, not a current completeness claim.

Fuel news needs a non-forecast headline, explicit effective date, all three product amounts and unambiguous direction. At most four candidate articles are fetched per news run. Forecasts remain headlines; no grade-specific RON values or regional pump averages are inferred. The current snapshot has no confirmed news adjustment passing every check, so the DOE series stays clearly dated instead of fabricating a current value.

## Groq budget and legal review

Optional credentials stay in apps/laravel/.env. GROQ_API_KEY is Groq; it is distinct from xAI's GROK_API_KEY. Default GROQ_MODEL is llama-3.3-70b-versatile. External quotas/model availability are not guaranteed unlimited or free forever.

refresh.py normalizes changed official wage sections and computes SHA-256. Each attempted text hash is atomically persisted before requesting the model. Unchanged failed/pending text cannot repeatedly spend tokens. Default limit: three calls per run, bounded input and output tokens. JSON must pass schema, verbatim-evidence and literal-peso validation. It enters pending wage_candidates and cannot self-publish legal changes. Daily money/news/FX uses zero LLM calls. Changed tax source hashes are flagged; they do not silently alter calculator rules.

## Tax engine

All arithmetic uses integer centavos with half-up rounding. Monthly withholding uses BIR's 2023-onward monthly table. Annual TRAIN projection uses the separate annual table, 12 identical months plus entered qualifying benefits and the ₱90,000 combined eligible benefit exclusion. It is not a filed annual return.

SSS: employee 5%, employer 10%, MSC floor ₱5,000/ceiling ₱35,000 in ₱500 brackets; EC is employer-only. PhilHealth: 5% of basic salary with ₱10,000 floor/₱100,000 ceiling, split equally. Pag-IBIG's displayed reviewed assumption: employee 1% through ₱1,500 otherwise 2%, employer 2%, fund-salary cap ₱10,000; the blocked-source warning remains.

Separate gross/basic salary, SSS/fund bases, eligible exemptions, union dues, voluntary deductions and annual benefits. Loans reduce take-home without automatically reducing taxable pay. Employer shares never reduce employee pay. Minimum-wage-earner exemption is not inferred. Scope: regular private-sector employment, excluding self-employed/mixed-income, OFW, GSIS/government and kasambahay. Salary inputs are neither stored nor sent to an LLM.

## Automatic location and privacy

The shared layout requests device location automatically. A saved opt-out, manual workplace region or explicit wage calculator region takes precedence. The browser controls permission prompts. Coordinates are rounded to two decimals before the device endpoint calls OpenStreetMap Nominatim.

If permission is denied or the device cannot provide a position, the browser sends an empty JSON object to `POST /tools/location/ip`. Laravel sends the public client IP to IPWhois and maps the response to a Philippine region. The endpoint allows five requests per minute per IP. It reuses mapped results for one hour under a keyed hash of the address, waits five minutes after failures and caps upstream calls at 900 per 24 hours across visitors. Provider throttling pauses new calls for at least the reported retry interval.

The browser caches approximate results in session storage for one hour. The lookup cache excludes raw IP addresses and exact coordinates. Explicit aliases map provider place names to regions. NIR province overrides handle older labels. Overseas or uncertain results require manual selection. Selecting a region or turning off detection discards pending results.

## API, exports, design and security

All `/api/*` routes are trusted server integration routes protected by `RequirePrivateApiToken` and a shared rate limiter. `PESOLENS_API_TOKEN` lives only in server secret settings, requires at least 32 characters, and disables access when empty or short. Invalid/missing bearer credentials receive 404; query tokens are never accepted. Never embed this credential in client assets or Android builds.

Public tools use `/tools/ask`, `/tools/taxes/calculate`, `/tools/location/map`, `/tools/location/device` and `/tools/location/ip` in the web middleware group. They are anonymous, validated and rate-limited routes with session/CSRF protection, exposing only the requested tool result. CSRF is not user authentication. The browser sends the page token on same-origin requests. The website and Android WebView need no integration credential. Pages return HTML regardless of the Accept header; CSV exports remain public. Response middleware adds CSP/security headers and marks HTML/tool responses no-store. Source and update pages omit internal diagnostic messages and API links.

The shared layout uses public desktop/mobile navigation, a visitor-oriented homepage and a resource footer instead of an application sidebar. Browser requests remain inspectable; access control and server-held credentials protect private JSON and worker status.

| Endpoint | Purpose |
|---|---|
| GET /api/v1/dashboard | Validated regional wage/household scenario |
| GET /api/v1/money | Stored latest values, histories, health and cadence |
| POST /api/v1/taxes/calculate | Validated salary inputs, deduction breakdown and rule sources |
| POST /api/v1/location/map | Country/region/province/city mapping |
| POST /api/v1/location/device | Rate-limited rounded-coordinate reverse lookup |
| GET /exports/money.csv | Public observations with units, conditions and sources |
| GET /exports/regional-data.csv | Regional wage/needs export |

Use escaped Blade output, hex-safe embedded JSON, input validation, API throttling and CSV formula protection. Keep keys/cache paths/raw location out of APIs and archives. Identity images use reviewed local files in public/assets/institutions, lazy loading and labelled initials fallback; no third-party logo requests occur on page loads. resources/data/brandmarks.json retains exact legal-name aliases, original asset/page URLs, SHA-256 and check dates; brandmark-health.json records failures. scripts/refresh_brandmarks.py refreshes up to 40 due official sites per weekly run, oldest first, with a seven-day cache. It reads SQLite in read-only mode and atomically replaces catalog files; it never writes financial data. SVG scripts/external content and unsuitable images are rejected. Unavailable sites retain prior images or initials, never another institution's mark. Owners retain their marks. No affiliation/endorsement is implied. Each page shares layouts/portal.blade.php, desktop/mobile navigation and footer. /wages keeps region links on /wages. Bank fees paginate 15 rows; the directory 24 cards; news 18 headlines. Search includes exact reviewed bank aliases and news has publisher/topic filters. Date-only publications never invent a reporting time; legacy publisher labels normalize by verified host. Maintain guided labels, keyboard navigation, visible focus, narrow-screen support, motion controls and prefers-reduced-motion.

## Install, verify and deploy

~~~powershell
python -m venv .venv
.venv/Scripts/python.exe -m pip install -r services/ingestion/requirements.lock
Set-Location apps/laravel
composer install
composer setup
php artisan serve --host=127.0.0.1 --port=8000
~~~

Linux uses its virtualenv bin/python via SAHOD_PYTHON. Local setup imports bundled public data without scraping or an API key. The Render Docker image packages PHP 8.4, native Python 3.13 and nginx; startup migrates Neon through its direct connection and seeds only empty datasets. Main pushes use the deployment workflow. Production uses HTTPS, APP_DEBUG=false, encrypted environment settings and persistent PostgreSQL.

~~~powershell
.venv/Scripts/python.exe -m pytest services/ingestion -q
Set-Location apps/laravel
php artisan test
php vendor/bin/pint --test
~~~

From root, package_pesolens.py exports the credential-free data/source archive; verify_pesolens_setup.py verifies a fresh isolated SQLite setup without scraping. Check tax brackets/contribution caps, fee-column alignment, forecast rejection, source TTL/failure retention, persistent LLM deduplication, dates/units and mobile forms/navigation. Use the packaged verification report for actual results.

## Android client

The Kotlin app under apps/android restricts web navigation to the production PesoLens HTTPS origin. Publisher links open externally. The native Sections menu includes a local About dialog and portrait. All financial data and calculations come from the server. See [Android builds and signing](docs/ANDROID.md) for release instructions.
