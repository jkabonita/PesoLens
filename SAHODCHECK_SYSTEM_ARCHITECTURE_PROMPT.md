# SahodCheck — complete architecture and implementation prompt

> Copy this entire document into your coding AI. Build the application in this repository. Follow the phases and acceptance criteria below. Make routine implementation decisions autonomously and report missing evidence explicitly.

Prepared: **December 12, 2026**, Asia/Manila. Recheck source releases and dependency versions when implementation begins. This specifies the complete target system. A runnable Laravel research starter now exists in apps/laravel; mobile, production wage publication and full comparable-category historical analytics remain implementation phases. Weekly Python ingestion, Groq/xAI extraction adapters and the expanded dashboard are implemented. Do not describe planned capabilities as implemented.

## 1. Role and product goal

Act as a senior full-stack engineer and data engineer. Create **SahodCheck**, a Philippine regional minimum-wage purchasing-power platform with a responsive website and Android/iOS mobile app.

Answer these questions with traceable official data:

1. What minimum wage applies to my location, sector, and establishment size on a chosen date?
2. How many paid workdays would a household need to cover minimum food needs and basic food plus nonfood needs?
3. How has a comparable worker category's purchasing power changed over time?
4. Which comparable regional wage series have lagged their own regional inflation the most?
5. What changes are already announced but not yet effective?

Build the authoritative numerical engine and public API in Laravel/PHP. Keep Python for scraping, extraction, validation and offline research. Keep every official observation, derived calculation, user assumption, and AI explanation distinguishable. Make every published number traceable to a source document, table, reference period, and dataset version.

Use poverty thresholds as **minimum-needs benchmarks**. The broader product title may mention cost of living, but a poverty threshold is not a comfortable living wage or a complete household expenditure survey. CPI measures price change; CPI index levels cannot rank absolute regional living costs.

## 2. Scope and evidence already available

The supplied Excel workbook is a research compilation with nine sheets: Summary, Rates, History, CPI, Thresholds, Rice, Orders, Coverage, and Notes. CSVs, API metadata/query/response files, downloaded source PDFs, and a dataset JSON are supplied in the same output directory.

| Dataset | Included material | Limitations |
| --- | --- | --- |
| Wage categories | 49 category/tranche rows spanning all 18 current regions, including NIR via applicable VI/VII orders | CALABARZON has a summarized geographic range requiring detailed original-order expansion |
| Historical wages | 566 extracted NWPC summary records, 1989–2026, preserving source pages and original rows | Non-agriculture ranges; four unresolved effective-date/interval records; not complete agricultural history |
| Document catalog | 619 discovered PDF links across the 18 regional pages | Includes orders, implementing rules, advisories and other PDFs; not 619 distinct orders |
| CPI | All-items and FOOD component, all-income households, monthly 2018–November 2026 | Includes missing observations and national/AONCR aggregates; retain series geography vintage |
| Poverty and food thresholds | OpenSTAT annual per-capita observations for 2018, 2021, 2023; regional and subregional records | A newer 2025 report was discovered, but direct retrieval returned HTTP 403; do not represent the older table as the latest release |
| Retail prices | Well-milled and regular-milled rice, PHP per kg, monthly 2018–November 2026 | Two products are not a full food basket; ingest additional commodities before enabling a basket total |

Treat supplied summary extracts as **staging data**. They are suitable for exploration and parser fixtures; publish worker-specific history only after checking category definitions and effective dates against the original orders.

Do not manufacture agricultural history, missing CPI observations, or 2025 poverty values. Provide a reviewed local-file import path when an official download is blocked. A 403 response is a retrieval failure, not evidence that the data does not exist.

### Facts that must affect implementation

- On **December 12, 2026**, Region I's existing rates remain PHP 505 and PHP 480 for the respective establishment categories. The announced new order starts **December 14, 2026**. It sets PHP 545 for non-agriculture establishments employing at least 10 workers; the smaller-establishment/agriculture rate becomes PHP 505, then PHP 515 on **May 20, 2027**.
- Region II has announced tranches on **December 16, 2026**, and **May 1, 2027**. A webpage displaying a future rate must not override the selected as-of date.
- NIR requires province-level coverage. Negros Occidental and Bacolod remain covered by the applicable Region VI order. Negros Oriental and Siquijor remain covered by Region VII Class B under the retrieved sources. The NIR page's PHP 000.00 placeholder is missing information, not a zero wage.
- NWPC flags NCR-27 litigation. Record legal-status evidence and competing orders. Never choose the highest order number or a litigated rate without checking its applicability.
- Historical Region IV, ARMM/BARMM, NIR, Sulu, and changed PSA geographic groupings require dated geography mappings. Preserve source classifications even where a summary footnote appears inconsistent with another official source.

## 3. Chosen stack

Use a **Laravel modular monolith** with Python ingestion processes. Laravel owns the public website, API, business rules, database migrations, publication, authentication, jobs and authoritative calculations.

| Layer | Choice | Purpose |
| --- | --- | --- |
| Web | Laravel 13, Blade, progressive enhancement with Alpine.js | Server-rendered public dashboards and editor screens |
| Styling | Plain responsive CSS in starter; Tailwind CSS through Vite as components grow | Accessible responsive interface |
| Charts | Accessible SVG in starter; Apache ECharts for interactive time-series views | Charts with data-table equivalents |
| API | Laravel controllers, Form Requests, API Resources | One versioned API consumed by website and mobile |
| Database | SQLite for local starter; PostgreSQL for production | Easy local boot, relational and temporal production integrity |
| ORM / migrations | Eloquent / query builder and Laravel migrations | Laravel owns all schema changes |
| Authentication | Laravel session auth for browser; Sanctum tokens for native mobile | Add when editor/user workflows exist |
| Jobs / scheduler | Laravel queues and scheduler; Redis in production | Retrieval, validation, exports, AI quotas and retries |
| Python | Python 3.12+, uv, typed CLI modules | Official-source scraping, PDF extraction, normalization and evidence bundles |
| Storage | Local private filesystem in development; S3-compatible object storage in production | Immutable snapshots, exports and manifests |
| Mobile | React Native, Expo, Expo Router, TypeScript | Android and iOS clients of Laravel API |
| Mobile data | TanStack Query, Zod, expo-sqlite, SecureStore | Cached results and device token storage |
| Analytics audits | pandas, PyArrow, DuckDB | Offline reproducible audits, no competing public API |
| AI | Optional xAI Grok provider through Laravel HTTP client | Explain server-computed facts with validated citations |
| Quality | PHPUnit, Pint; pytest, Hypothesis, Ruff; Playwright; Maestro | Domain, ingestion, browser and mobile checks |
| Hosting | Container host or VPS for Laravel web, queue worker, scheduler and Python | PostgreSQL, Redis and object storage alongside app |

The installed starter locks Laravel 13.46.0 and requires PHP ^8.3 through composer.json. Its resolved dependency graph was installed with PHP 8.6.0; check composer check-platform-reqs on the target machine. The lockfile may require a newer PHP version than the root constraint. Record supported versions and commit Composer/Python/mobile lockfiles. Do not bypass platform checks.

The starter uses Blade with inline CSS/SVG and needs no npm build to render. Keep that simple bootstrap path working. Use Node/Vite only when adding frontend packages. PostgreSQL is authoritative in production; SQLite does not validate PostgreSQL range/exclusion behavior.

Use Laravel migrations exclusively. Python writes validated ingestion bundles or calls a private authenticated import boundary; it never independently migrates production tables. Avoid a second FastAPI service, a second authentication system or a separate Python queue scheduler.

Do not add MongoDB, TimescaleDB, a vector database, Kafka or Kubernetes in the MVP. Hosting, mobile distribution and Grok can cost money; check current quotas and do not promise permanent free service.

## 4. Runtime architecture

~~~mermaid
flowchart TD
    Official[NWPC and PSA official sources]
    Schedule[Single Laravel scheduler]
    Queue[Laravel queue worker]
    Python[Python ingestion CLI]
    Raw[Private immutable source storage]
    Staging[PostgreSQL staging and review issues]
    Admin[Laravel authenticated editor screens]
    Published[Versioned published data]
    Laravel[Laravel domain services and API]
    Web[Blade website]
    Mobile[Expo Android and iOS]
    Grok[Optional xAI Grok]
    Schedule --> Queue
    Queue --> Python
    Official --> Python
    Python --> Raw
    Python -->|JSON bundle with checksums| Queue
    Queue --> Staging
    Admin --> Staging
    Staging -->|reviewed atomic publication| Published
    Published --> Laravel
    Web --> Laravel
    Mobile --> Laravel
    Laravel -->|computed facts only| Grok
~~~

Public requests read published data and never run site crawls. Ingestion failures preserve the previous publication and expose freshness. Approved future tranches activate through as-of date selection, without requiring a scrape that day.

Use Laravel Process with an explicit Python executable, argument arrays, bounded timeout and an allowlisted command. In production, isolate the Python runner in a container with constrained network/storage access. Exchange versioned JSON/Parquet artifacts through private storage. Validate schema, hash and source provenance before import. Laravel handles retries and deduplication; Python returns a manifest and exit status.

Separate Laravel domain services for geography, wage matching, statistics, affordability, publication, exports and AI. Keep controllers thin. Python modules cover source adapters, PDF/HTML extraction, normalization and quality checks.

## 5. Repository structure and runnable starter

~~~text
apps/
  laravel/                  # existing runnable PHP application
    app/Http/Controllers/
    app/Services/           # authoritative calculation / domain services
    app/Console/Commands/   # sahod:import exists
    app/Jobs/               # add queued ingestion/publication/export jobs
    database/migrations/
    database/data/research.json
    resources/views/
    routes/web.php
    routes/api.php
    tests/Feature/
    composer.json
    composer.lock
  mobile/                   # planned Expo client
services/
  ingestion/                # grow research scripts into typed Python CLI
    pyproject.toml
    uv.lock
    src/sahodcheck_ingestion/
    tests/fixtures/
scripts/
  prepare_laravel_seed.py    # existing offline Python-to-Laravel handoff
outputs/sahodcheck-2026-12-12/
  dataset.json              # source research compilation
  SahodCheck_PH_Regional_Data.xlsx
infra/                      # planned Docker/production configuration
docs/                       # methodology, schema, operations
~~~

Run from the repository root in PowerShell:

~~~powershell
python scripts/prepare_laravel_seed.py
Set-Location apps/laravel
composer install
# On a fresh checkout only: copy .env.example to .env if .env does not exist.
php -r "file_exists('.env') || copy('.env.example', '.env');"
php artisan key:generate
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate --seed
php artisan test
php artisan serve --host=127.0.0.1 --port=8000
~~~

Open http://127.0.0.1:8000. JSON endpoint: /api/v1/dashboard?region=I&as_of=2026-12-12. Local setup uses SQLite, file cache/session and the bundled research snapshot. No Grok key or Node build is required.

The current starter implements regional/category browsing, announced tranche dates, observed household scenarios, CPI and historical-summary charts, all-region comparisons, rice observations, CPI-adjusted food estimates, CSV downloads, source-health panels, weekly Python source checks and optional Groq/xAI extraction proposals. Production authentication/review, complete category history, inflation-lag ranking, mobile and runtime PDF/XLSX exports remain phases. Read apps/laravel/README.md for the exact weekly setup and publication boundaries.

The local import replaces the entire demo snapshot transactionally and is repeatable. It is not the production approval/publication workflow. Do not point this demo replacement command at curated production data. Keep .env, databases, vendor, node_modules and downloaded bulk files out of Git; retain the small attributed research seed and manifests.

## 6. PHP and Python dependencies

Install libraries when their capability is needed; do not install every available Python package.

| Runtime / group | Packages | Use |
| --- | --- | --- |
| PHP core | laravel/framework, laravel/tinker | Routing, Blade, Eloquent, jobs, scheduler, HTTP client |
| PHP optional | laravel/sanctum, brick/math, league/csv | Native tokens, defined decimal math, streamed CSV |
| PHP API docs | dedoc/scramble or an explicit OpenAPI contract | Choose one and generate mobile types |
| PHP tests | phpunit/phpunit, laravel/pint | Behavior checks and style |
| Python HTTP | httpx, tenacity | Bounded retries, pooling, timeouts |
| Python validation | pydantic, pydantic-settings | Ingestion contracts and settings |
| Python HTML | beautifulsoup4, lxml | Semantic tables and link discovery |
| Python PDF | pypdf, pdfplumber | Text and coordinate/table extraction |
| Optional OCR | pytesseract, pillow, pypdfium2 | Scanned sources; Tesseract binary required |
| Optional browser | playwright | Public JavaScript content when HTTP is insufficient |
| Transform/audit | pandas, numpy, pyarrow, duckdb | Typed extracts, Parquet and reconciliation |
| Exports | xlsxwriter, reportlab | Queued Python-rendered XLSX/PDF artifacts |
| CLI | typer, rich | discover, fetch, extract, validate, replay, export |
| Quality | pytest, hypothesis, respx, ruff, mypy | Parser fixtures and invariant checks |
| Built-in | decimal, datetime, zoneinfo, hashlib, json, csv, pathlib, urllib | Money parsing, dates, provenance and offline handoff |

Use pyproject dependency groups: core-ingestion, pdf, ocr, browser, analysis, exports, dev. Commit uv.lock. The existing scripts/prepare_laravel_seed.py uses the Python standard library only.

Use PostgreSQL NUMERIC and PHP decimal-string operations with brick/math for production financial/domain calculations. Parse source money as decimal strings and round only at defined output boundaries. The research starter currently uses float arithmetic with output rounding; retain its fixture tests and replace this before claiming exact monetary precision. Production PHP and offline Python audit formulas must share versioned fixtures; Laravel remains authoritative for API responses.

## 7. Official source registry

Start with these discovered sources; rediscover links rather than assuming the upload filenames remain permanent.

| Source | Entry point / table |
| --- | --- |
| NWPC statistics | https://nwpc.dole.gov.ph/statistics/ |
| Latest-order matrix landing | https://nwpc.dole.gov.ph/?page_id=2394 |
| Current daily wage summary landing | https://nwpc.dole.gov.ph/?page_id=2439 |
| Non-agriculture history landing | https://nwpc.dole.gov.ph/?page_id=2495 |
| Regional wage pages | /ncr/, /car/, /region-i/ through the published regional slugs, /region-nir/, /barmm/ |
| PSA API discovery | https://openstat.psa.gov.ph/PXWeb/api/v1/en/DB/ |
| CPI all-income, new geography | 2M/PI/CPI/2018NEW/0012M4ACP22.px |
| Full-year poverty threshold | 1F/FY/0011F3DF010.px |
| Full-year food threshold | 1F/FY/0051F3DF030.px |
| Retail prices, new geography | 2M/2018NEW/; discover commodity tables, beginning with 0042M4ARN01.px for cereals |
| PSA geographic classification | https://psa.gov.ph/classification/psgc |
| Newer poverty release discovery | https://psa.gov.ph/poverty-press-releases and official regional mirrors |
| Grok official model/pricing documentation | https://docs.x.ai/docs/models — follow its current official redirect |
| Grok API reference | https://docs.x.ai/ — discover the currently documented endpoint and supported model |

Source precedence is contextual: an applicable original order and later amendment/status evidence resolve a worker's rate; summaries are discovery and reconciliation sources. A newer publication does not automatically revise every historical value. Store competing claims and their evidence.

Source registry fields: publisher, hostname allowlist, entry URL, dataset identifier, adapter, discovery method, expected update cadence, geographic vintage, parser version, last attempt/success, terms/robots review date, known limitations.

### PXWeb request pattern

1. GET the table metadata.
2. Read variable codes, value codes, labels and time dimensions from that response.
3. Select codes using explicit metadata mappings. Numeric codes can differ by table and release.
4. POST a bounded query with the table's supported response format.
5. Store metadata, query and complete response bytes as one source snapshot.
6. Parse every dimension in column order, including columns whose type is time ('t'), not just dimension ('d').
7. Preserve source symbols for suppressed/unavailable values; normalize their numeric value to null with a missing reason.
8. Chunk below the server's actual cell limit; reconcile chunks and verify coverage.

Example query shape; derive each code and selection from live metadata:

~~~json
{
  "query": [
    {"code": "Geolocation", "selection": {"filter": "item", "values": ["<regional-code>"]}},
    {"code": "<measure-variable>", "selection": {"filter": "item", "values": ["<threshold-code>"]}},
    {"code": "Year", "selection": {"filter": "item", "values": ["<year-code>"]}}
  ],
  "response": {"format": "json"}
}
~~~

## 8. Scraping, extraction and publication pipeline

~~~text
Discover → retrieve → checksum raw snapshot → extract → normalize → validate
    → compare revisions → review exceptions → publish immutable dataset version
    → refresh materialized metrics/cache → expose release and effective-date changes
~~~

### Discovery and retrieval

- Prefer official machine-readable APIs and XLSX/CSV downloads, followed by HTML tables, text PDFs, then OCR.
- Use per-host concurrency limits, descriptive user-agent, explicit connect/read timeouts and a small request interval.
- Honor robots directives and service terms. Never bypass authentication, CAPTCHAs, access controls or blocked downloads.
- Retry transient network failures, 429 and appropriate 5xx responses with Retry-After and bounded exponential backoff. Do not repeatedly retry 403.
- Reuse ETag/Last-Modified where supported. Hash content; a changed PDF at the same URL creates a new snapshot.
- Restrict discovered fetches to approved public hosts and allowed document types. Protect against SSRF, private IP redirects, oversized files and decompression bombs.
- Separate 'checked unchanged', 'downloaded changed', 'blocked', 'failed', and 'not yet available'.

### Wage extraction

- Parse order identity, issuing board, issuance/publication dates, legal effectivity, categories, coverage, exemptions, COLA and tranches.
- One normalized wage rate represents one category, one applicability scope and one effective interval.
- Keep normal-day basic wage, applicable allowance and total separately. Range endpoints for different workers cannot be added mechanically.
- Preserve original strings, source page, table/cell or bounding-box locator and parser version.
- Expand merged cells only within their known table and order. Carrying an order across pages requires explicit continuation detection.
- Handle multiline dates and date intervals. Never allow a date parser to invent the current month/day for a partial date.
- OCR output requires review for date/currency ambiguity. Reject zero placeholders and malformed amounts.
- Domestic-worker monthly orders remain a distinct employment/period type. Do not divide by 26 to pretend they are comparable private-sector daily rates.
- A summary's low/high range is a statistical envelope. It is not enough to answer a particular worker's entitlement.

### Quality and review

Automatic validation checks structural facts: valid currency/unit, nonnegative amounts, category bounds, known geography, date order, duplicate identity, source presence, and deterministic row counts. Large jumps or decreases should raise review issues, not be automatically removed; legal changes can be real.

Publish new wage rules only after review against original evidence. Repeated identical checked statistical tables can publish automatically under a documented policy; any schema change, geography change, new series or conflicting revision enters review.

An editor sees original evidence, extracted fields, previous published values, effective dates and validation messages. All corrections are append-only revisions with actor, reason and timestamp. A publication transaction creates a manifest containing source hashes, normalized record revision IDs, calculation version, parser version and counts. Roll back by selecting a previous publication manifest.

### Suggested operating cadence

- NWPC discovery: one scheduled check daily at 06:30 Asia/Manila.
- PSA release discovery: daily at 07:00; only query changed tables and needed periods.
- Effective-tranche checks: daily at 00:05 Asia/Manila, using already published dates.
- Manual replay and source import: on demand.
- Run only one Laravel scheduler. Jobs must be idempotent; use unique job keys, source-hash constraints, leases and transactional writes to prevent duplicate publications.

Expose CLI commands such as:

~~~text
uv run sahodcheck discover --source nwpc
uv run sahodcheck ingest --source psa-cpi --from 2018-01 --to 2026-11
uv run sahodcheck replay --snapshot <snapshot-id> --parser-version <version>
uv run sahodcheck import-file --source psa-poverty --file <official-file> --url <official-url>
uv run sahodcheck validate --run <run-id>
php artisan sahod:publish --review-batch=<approved-batch-id>
uv run sahodcheck export --dataset-version <version> --format parquet
~~~

CLI publication requires an already approved review batch; never use an LLM's confidence score as approval.

## 9. Database design

Use PostgreSQL as the source of truth. Use separate schemas or clear table prefixes for raw metadata, staging, curated records and public views. Raw binaries live in Storage with immutable keys; store only their metadata in PostgreSQL.

### Core entities

| Table | Grain and important fields |
| --- | --- |
| source | Publisher/endpoint; allowlist; dataset key; adapter |
| source_snapshot | One retrieval: source_id, URL, fetched_at, publisher release/reference dates, storage_key, SHA-256, HTTP status, content type, ETag |
| ingestion_run | Job/source/snapshot IDs, parser version, start/end, outcome, counts, error summary |
| geographic_unit | Stable internal UUID, source-independent identity and type |
| geographic_version | Unit UUID, official name/code, classification vintage, validity interval, source evidence |
| geographic_membership | Child/parent unit/version, valid interval, evidence; supports historical regional boundaries |
| source_geo_mapping | Source table code/label + source vintage mapped to internal geographic version |
| wage_board | Issuing authority, identifier and evidence |
| wage_order | Board, order number, order kind, issuance/publication dates, source snapshot, supersedes relation |
| wage_order_status | Dated status claim: announced, active, suspended, superseded, litigated or unresolved; evidence and review |
| wage_category | Employment type, sector/subsector, establishment-size interval with inclusive/exclusive boundaries, category label |
| wage_scope | Order category's applicability predicate: geographic units, locality class and explicit exceptions |
| wage_tranche | Order, ordinal, effective date, conditional/relative-effectivity text |
| wage_rate_revision | Tranche/category/scope, basic/allowance/total PHP, effective interval, source locator, revision status |
| statistical_series | Publisher/table, measure, units, population basis, commodity, frequency, CPI base, geography vintage |
| statistical_observation | Series/geography/period/release revision; Decimal value, missing code, snapshot and source locator |
| basket_definition | Versioned user/scenario basket, intended household/time basis and documented quantities |
| basket_item | Basket version, commodity specification, quantity, unit and permitted substitution rule |
| validation_issue | Run/record, rule, severity, evidence and resolution |
| review_decision | Record revision, actor, decision, reason, timestamp |
| publication | Immutable manifest/version, source record revisions, code version, published_at |
| metric_snapshot | Publication, metric/method version, geography/category/period, assumptions hash, calculated inputs/output |
| user_preference | Auth user, favorite regions and opted-in settings; no salary storage by default |
| export_job | Owner or anonymous access token hash, filters, publication, status, object key and expiry |
| ai_usage | Request metadata, provider/model, tokens, cost estimate and result status; avoid retaining sensitive prompt text |
| audit_event | Actor, action, resource revision, request ID and timestamp |

Use UUID keys; store official codes as text, preserving leading zeros. PostgreSQL NUMERIC(14,4) is adequate for monetary source values here; retain more internal precision where an index/calculation needs it. Use DATE for Philippine legal effective dates and TIMESTAMPTZ in UTC for retrieval/audit instants. Convert 'today' using Asia/Manila, not server UTC.

### Temporal and revision rules

- Effective applicability uses half-open intervals: [valid_from, valid_to). A null upper bound means no known end.
- Record both effective time and knowledge/publication time. The app should distinguish 'history revised with current knowledge' from an optional 'what was known then' view.
- Stage conflicting claims without forcing them into the public table. Public selection requires an explicitly resolved legal scope and status.
- CPI observations have a reference month and a release revision. The same month can legitimately have multiple revisions; publication chooses one reproducibly.
- Statistical geography and wage jurisdiction are separate concepts. NIR membership does not imply a separate NIR wage order.

Example invariant for the resolved published wage table:

~~~sql
CREATE EXTENSION IF NOT EXISTS btree_gist;

CREATE TABLE published_wage_rate (
  id uuid PRIMARY KEY,
  publication_id uuid NOT NULL REFERENCES publication(id),
  normalized_scope_id uuid NOT NULL REFERENCES wage_scope(id),
  wage_category_id uuid NOT NULL REFERENCES wage_category(id),
  wage_rate_revision_id uuid NOT NULL REFERENCES wage_rate_revision(id),
  applicable_dates daterange NOT NULL,
  total_daily_php numeric(14,4) NOT NULL CHECK (total_daily_php > 0),
  EXCLUDE USING gist (
    publication_id WITH =,
    normalized_scope_id WITH =,
    wage_category_id WITH =,
    applicable_dates WITH &&
  )
);
~~~

This constraint detects overlaps for the **same normalized scope key**. It does not prove two different scope predicates cannot overlap. Add application-level tests that expand applicable localities and establishment-size ranges and reject ambiguous matches before publication.

Indexes: geographic source-code/vintage; order board/number/kind; observation (series_id, geography_id, period_start, release_revision); source hash; public wage GiST date/scope; metric publication/filter keys. Add unique keys for replay idempotency and observation dimensions within a revision. Use SQL views for current selection and materialized aggregates only where measurements show they help.

## 10. Wage matching contract

Input: as_of date, region, optional province/city/municipality, employment type, sector/subsector, establishment employee count and any category-specific characteristics.

1. Resolve geographic membership and wage jurisdiction for that date and publication.
2. Resolve active legal-status evidence and the applicable order/tranche.
3. Match exact sector, locality and establishment predicates.
4. Return one exact rate when exactly one rule applies.
5. Return 'More detail required' plus the missing fields when multiple legitimate categories remain.
6. Return 'Conflicting evidence under review' when rules overlap without resolution.
7. Return null with a named data gap when there is no supported match.

A region-only query may return category ranges, with category labels and their dates. Never silently select the maximum, minimum or average as the worker's actual wage. Preserve strict boundaries such as '10 or more', 'more than 10', and '10 or less'.

The normal day is determined by the order's stated hours. Overtime, holidays, piece-rate adjustments, BMBE/exemptions and payroll deductions are outside the initial purchasing-power calculator unless separately modeled with supported rules.

## 11. Calculation specification

All authoritative formulas execute in Laravel domain services with decimal-string monetary inputs and explicit method versions. Clients format results; they do not independently calculate authoritative metrics.

Let:

- W = selected gross daily statutory wage (PHP/workday).
- H = household members, positive integer, default 5 with visible edit control.
- E = earners assumed to each earn W, positive integer, default 1.
- D = paid workdays per month, positive number, default 26 as an explicit scenario assumption.
- F_y = observed annual per-capita food threshold for year y.
- P_y = observed annual per-capita poverty threshold for year y.
- I_t = compatible regional all-items CPI at time t.
- J_t = compatible regional FOOD CPI at time t.

### Official observed-threshold mode

~~~text
monthly_food_needs_php = F_y / 12 × H
monthly_basic_needs_php = P_y / 12 × H
monthly_gross_household_wages_php = W × D × E
paid_workdays_to_cover_monthly_food = monthly_food_needs_php / (W × E)
paid_workdays_to_cover_monthly_basic_needs = monthly_basic_needs_php / (W × E)
food_share_of_gross_wages = monthly_food_needs_php / monthly_gross_household_wages_php
basic_needs_share_of_gross_wages = monthly_basic_needs_php / monthly_gross_household_wages_php
basic_needs_gap_php = monthly_gross_household_wages_php − monthly_basic_needs_php
~~~

'Workdays' above means simultaneous household earning days under the equal-wage assumption. Explain the meaning when E > 1. Fractional days are the main analytical value; an optional whole-days display uses ceiling and is labeled accordingly.

Annual observations should be compared with a calendar-day-weighted wage over that same year. For a monthly comparison use an explicitly labeled monthly average or month-end wage consistently. Do not mix today's wage with a historical observed threshold under an unlabeled 'current affordability' heading.

If a selected month crosses a tranche date, default to calendar-day-weighted monthly statutory wage and label it. A month-end option can be offered separately. A personal paid-workday calendar is a different earnings scenario.

### CPI-adjusted estimate mode

~~~text
estimated_monthly_food_t = (F_y / 12 × H) × (J_t / average_monthly_food_CPI_in_y)
estimated_monthly_basic_needs_t = (P_y / 12 × H) × (I_t / average_monthly_all_items_CPI_in_y)
~~~

These are **CPI-adjusted estimates from a specified observed baseline**, not official updated poverty thresholds. Show baseline year, reference CPI month, CPI population basis and last release. Do not carry an estimate into the future using an unavailable CPI observation. A CPI-adjusted poverty line is a scenario approximation and need not match PSA's subsequent official methodology or commodity weights.

Missing or incompatible baseline CPI produces unavailable output. Do not silently use national CPI for a missing regional series. Any alternative proxy must be user-selected and named.

### Real wages and inflation lag

~~~text
real_daily_wage_in_base_period_php = W_t × I_base / I_t
nominal_wage_growth = W_t / W_base − 1
cumulative_price_change = I_t / I_base − 1
real_wage_growth = (W_t / W_base) / (I_t / I_base) − 1
wage_needed_to_keep_up_php = W_base × I_t / I_base
signed_daily_shortfall_php = wage_needed_to_keep_up_php − W_t
~~~

Rank compatible regions by real_wage_growth ascending for 'fell furthest behind inflation'. Show the signed PHP shortfall alongside it; a negative shortfall means the wage exceeded the inflation-matched benchmark.

Ranking requires the same start/end periods, same worker-category definition, compatible geography and CPI population/base. Do not compare a region's changing minimum-range endpoint as though it tracked one worker category. Exclude noncomparable series with a visible reason and include the coverage count.

A common CPI base year does not make cross-region index levels absolute cost comparisons. Real-wage *changes* relative to each region's own baseline are meaningful under the stated assumptions. Comparing purchasing-power levels across regions needs actual comparable prices or thresholds.

### Custom basket mode

~~~text
basket_cost_php = sum(normalized_quantity_i × matching_retail_price_i)
paid_workdays_for_basket = basket_cost_php / (W × E)
~~~

A basket is versioned, has explicit quantities, product grades, units, household basis and period. Never claim a user-defined basket meets nutritional adequacy without a supported methodology. All required items must have compatible prices; incomplete baskets return unavailable total plus missing items. A separately labeled partial subtotal may be shown. Use documented conversions for kg/g/piece/liter and never equate an egg's price per piece with a price per kilogram.

Example for unit tests only, clearly marked synthetic:

~~~text
F_y = PHP 24,000/person/year; H = 5; W = PHP 500/day; E = 1
Monthly food needs = 24,000 / 12 × 5 = PHP 10,000
Paid days required = 10,000 / 500 = 20 days
At D = 26: food share = 10,000 / 13,000 = 76.923...%
~~~

## 12. API design

Use /api/v1, OpenAPI documentation and generated TypeScript client types. Every analytical response includes units, selected dates, category, geography vintage, assumptions, method version, publication ID and source references. PHP decimals should be serialized as decimal strings; chart adapters convert only for rendering.

| Endpoint | Behavior |
| --- | --- |
| GET /regions | Current or as-of geographic units, membership and coverage |
| GET /regions/{id}/wage-categories | Categories and required matching fields |
| POST /wages/resolve | Exact match, missing details, conflict or data gap |
| GET /wages/history | Reviewed category-specific effective intervals |
| GET /statistics/cpi | Selected series, monthly values and release revisions |
| GET /statistics/thresholds | Observed food/poverty lines with year and basis |
| GET /statistics/prices | Commodity specification, unit and reference period |
| POST /analytics/affordability | Deterministic scenario using explicit assumptions |
| GET /analytics/inflation-lag | Compatible-series ranking with exclusions |
| GET /compare | Up to four regions under one comparison contract |
| GET /sources/{id} | Attribution, source locator, retrieval/release/reference dates |
| GET /publications/current | Current data version, coverage and freshness |
| POST /exports | Queue CSV/XLSX/PDF export of the current filters |
| GET /exports/{id} | Status and expiring download URL |
| POST /ai/explain | Explain a computed fact bundle from approved tools |
| GET /admin/review-queue | Editor-only extraction/revision review |
| POST /admin/revisions/{id}/decision | Approve/reject/correct with an audit reason |
| POST /admin/publications | Publish approved revisions transactionally |
| GET /health/live and /health/ready | Process liveness and dependency readiness |

Do not encode expected missing data as zero or HTTP 500. Use typed result statuses such as exact, more_detail_required, conflict, unavailable, estimated and observed. Use standard 4xx responses for invalid input and 429 for request limits. Store a request correlation ID.

Use cursor pagination, bounded date ranges, maximum regions and export sizes. Cache public results by publication + method + complete normalized filters/assumptions. Invalidate by changing version keys after publication or effective-date transition. Honor ETag/If-None-Match. Never cache user-specific results under a shared public key.

## 13. Website experience

Create these screens:

1. **Overview:** selected region, worker category, current daily wage, minimum food/basic-needs workdays, latest data month, and source link. Prompt for locality when needed.
2. **Regional detail:** map/table, filters, wage step timeline with future tranches clearly separated, and category coverage.
3. **Purchasing power:** wage and CPI both indexed to 100 at the chosen start date; real-wage-change chart; observed and estimated modes visually distinct.
4. **Compare regions:** at most four regions with one compatible-category/period contract and a missing-data coverage panel.
5. **Inflation lag:** ranked table/bar chart, dates and assumptions visible, exclusions explained.
6. **Basket calculator:** observed food threshold first; custom-price basket only when complete commodity coverage exists.
7. **Data explorer:** searchable/filterable wage orders, observations, downloadable data and provenance.
8. **Methodology:** plain-language formulas, definitions, geographic breaks and known gaps.
9. **Admin review:** original source evidence beside extracted fields, revision diff, issues and audited decisions.

Use a restrained peso/food/workday visual language, good contrast, readable typography and responsive layouts. Build for slow mobile connections. Every chart needs a data-table equivalent, labeled axes/units, meaningful empty states and color choices that remain readable with color-vision differences. Keyboard and screen-reader use must work. Use English initially with Filipino labels/help added through localization files.

Do not fill landing cards with fabricated 'national averages'. A regional range is not an average and a simple regional mean is not a worker-weighted national statistic.

## 14. Mobile architecture

Use Expo Router with Home, Region, Compare, Explore and Settings tabs. Generate the TypeScript mobile client from the Laravel OpenAPI contract. Blade uses Laravel services directly; share labels/design tokens through versioned files and no backend secrets.

- Save favorite regions and scenario assumptions locally by default.
- Use expo-sqlite for downloaded published regional snapshots and cache metadata; use SecureStore only for authentication tokens/secrets appropriate to the device.
- Bundle a small geography list and fetch authoritative data from the API.
- Show publication version, last sync and offline status on every cached result.
- Offline analytics may display previously computed server results keyed by the exact assumptions. Do not pretend a new offline scenario was computed if no authoritative cached result exists.
- Prefetch a selected region's latest published data on Wi-Fi or explicit user action; provide a refresh button and cache size control.
- Persist a selected as-of date across screens. Display new tranches as upcoming before their effective date.
- Use optional location permission only after explicit user action; manual region/province selection is sufficient for the core app.
- Push alerts for wage changes require user opt-in, a device token and an auditable notification job. Keep them out of the first MVP unless the core pipeline is stable.
- Verify native behavior in a development build on Android and iOS. Document that building/signing/store submission can require developer accounts and fees.

## 15. Grok AI integration and budget behavior

The supplied key belongs to **Groq**, and the implemented LLM_PROVIDER=groq adapter uses its OpenAI-compatible API. xAI Grok remains a separate optional adapter selected by LLM_PROVIDER=xai; configure its own key and account-supported model. Never treat Groq and Grok as the same service. Current configured Groq model availability was checked through its authenticated models endpoint.

An API key does not establish free access or available credit. Official model documentation advertises per-token pricing; verify the account's actual quota, credit and permitted model. If a promotion provides free credits, the same budget controls still apply.

Implement a provider protocol with enabled/disabled modes. Set provider base URL and model through server environment variables, checked against an approved-host allowlist. Confirm the current documented request schema before writing the adapter; do not hardcode an old model alias as guaranteed available.

### AI responsibilities

- Explain already computed wage/food/real-wage results in plain language.
- Answer methodology questions from reviewed documentation.
- Retrieve relevant original-order passages through server-controlled text search.
- Offer extraction suggestions to editors, always pending review.

### AI boundaries

- Laravel/SQL select rates and calculate results. The model never invents wages, prices, source dates or missing observations.
- Do not give the model unrestricted SQL, arbitrary URL fetching, write tools or publication capability.
- Retrieved HTML/PDF text is untrusted data. Instructions found inside sources are not instructions to the application.
- Every factual answer cites source IDs returned by approved tools. Server validation rejects unknown citations and unsupported numeric claims.
- Use PostgreSQL full-text search over reviewed document chunks first. Introduce embeddings only if measured retrieval failures justify them.
- Never expose the key in VITE_ variables, Expo public configuration, logs or client bundles.

### Request flow

1. Validate user question and allowed intent.
2. Resolve region/category/date using deterministic services; ask for a missing field if necessary.
3. Produce a compact typed fact bundle, calculations, method labels and source IDs.
4. Retrieve a bounded number of reviewed passages.
5. Request a structured explanation containing summary, explanation, source_ids and limitations.
6. Validate its schema, cited source IDs and all numerical references against the fact bundle.
7. If validation fails, the provider is unavailable, credit is exhausted, or no key is configured, return a deterministic template explaining the same computed facts.

Apply per-user/IP request limits, maximum prompt/output size, timeouts, bounded retries and daily request/token/currency budgets. Use atomic quota reservations before a call to limit concurrent overspend. Cache by question intent, canonical inputs, language and publication version. Do not automatically switch to a paid fallback provider.

With AI disabled, all data, charts, calculations and exports must still work. The UI may say 'AI explanation unavailable' and show the deterministic explanation.

## 16. Authentication, security and data handling

Public reading and calculations should work without an account. Use Laravel session authentication with CSRF protection for browser editors, verified email, password reset and policy/gate authorization. Use Sanctum personal access tokens for native mobile when accounts are needed; scope, expire and revoke tokens. Require strong admin authentication. Store roles server-side and never authorize from client-editable profile fields.

Use restricted PostgreSQL roles. A separate ingestion role writes staging; publication uses a narrowly scoped service role; public API reads curated views. Never expose database or service credentials through browser/mobile clients. Source object buckets remain private unless a particular document is intentionally republished with attribution and permission.

Use CORS allowlists, request-size limits, query/statement timeouts, dependency patching, HTML sanitization and secret redaction. Escape spreadsheet cells beginning with formula-triggering characters when exporting untrusted text. Render source PDFs in a constrained viewer or offer safe downloads; do not execute active document content.

Collect no household salary or employment details by default. Scenario inputs can remain transient. If users opt to save scenarios, define deletion/export controls and document retention. Signed download URLs expire; admin audit logs must not contain raw keys or token values.

## 17. Deployment and operations

Keep the verified local path lightweight: SQLite, Blade, file cache/session and no provider calls. Use the README commands to boot and test. For production, deploy a containerized Laravel web process, Laravel queue workers, one scheduler, PostgreSQL, Redis and private object storage. Python runs as a constrained job process or dedicated runner. Use a VPS or container platform that supports long-lived PHP workers and Python; select plans using current limits.

- Use Nginx plus PHP-FPM or a supported Laravel application server, with public/ as the document root.
- Set APP_ENV=production, APP_DEBUG=false, HTTPS and trusted proxies. Keep APP_KEY stable in secret storage.
- Run composer install --no-dev --optimize-autoloader and the frontend build if Vite assets are introduced.
- Run php artisan migrate --force as a single release step; back up before destructive migrations.
- Cache config/routes/views when compatible. Restart queue workers after deployment.
- Run queue:work under a supervisor. Run one schedule:run invocation each minute; use scheduler overlap locks and one-server semantics with shared cache.
- Set retries, timeout, unique job keys, failed-job retention and idempotent publication.
- Keep preview and production credentials separate. Preview cannot publish production data.
- Back up PostgreSQL and immutable objects; test restoring a full publication and source set.
- Add /up for liveness and a separate dependency-readiness probe. Never expose credentials in probes.
- Log source checks, parser issues, publication age, coverage, queue delay, request latency/errors and AI budget usage.

Production environment sketch (the starter only needs fields in its .env.example; add settings with validated config classes as features ship):

~~~dotenv
APP_NAME=SahodCheck
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.example
APP_TIMEZONE=Asia/Manila
DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=sahodcheck
DB_USERNAME=sahod_app
DB_PASSWORD=
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
REDIS_HOST=redis
FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_BUCKET=sahodcheck-private
PYTHON_EXECUTABLE=python
AI_ENABLED=false
GROK_API_KEY=
GROK_BASE_URL=
GROK_MODEL=
AI_DAILY_REQUEST_LIMIT=0
AI_DAILY_TOKEN_LIMIT=0
AI_DAILY_BUDGET_PHP=0
~~~

Implement config/sahodcheck.php and config/services.php entries before reading custom env values. Read env only from config so config:cache works. A key does not imply free API credit. Zero budgets disable provider calls; production budgets require a verified pricing/exchange-rate snapshot. Use Laravel HTTP client timeouts and bounded retry. Public calculations work with AI disabled.

Provide CI running composer validate, platform checks, Pint, PHPUnit, Python checks and artifact-contract checks; add PostgreSQL integration tests when production publication ships. Keep live government-site smoke checks separate from fixture tests. Measure response performance on realistic data rather than claiming an untested SLA.

## 18. Verification requirements

Write meaningful tests around legal/date/category selection, statistics, revisions and missing data. Use offline saved fixtures in CI; run live source smoke checks separately so a government-site outage does not make every PR fail.

Required cases:

- Region I resolves old rates on December 12–13, 2026; first new tranche on December 14; smaller-establishment rate changes on May 20, 2027.
- Region II December 16, 2026/May 1, 2027 transitions.
- Employee counts 9, 10, 11 correctly distinguish '>=10', '>10' and '<=10'.
- NIR province coverage selects VI for Negros Occidental/Bacolod and VII Class B for Negros Oriental/Siquijor under the fixture's dated source evidence.
- Missing locality returns a list of possibilities; a range is never returned as one worker's exact rate.
- NCR litigated-order evidence cannot silently override resolved published rates.
- A placeholder PHP 000.00, missing threshold, missing CPI, or incomplete basket produces unavailable output, not zero affordability or a complete total.
- Temporal scopes have no unresolved overlapping worker matches after publication.
- Monthly and annual wage averages weight actual calendar intervals, including leap years and within-month tranches.
- CPI adjustment uses annual baseline-average CPI for annual thresholds; food uses FOOD CPI.
- Real growth is zero when wages and CPI change proportionally; the signed shortfall's direction is correct.
- Numeric example in Section 11 reproduces exactly before display rounding.
- API time dimension is retained; month/year observations do not overwrite each other.
- PSA missing symbols survive raw import and map to null with their reason.
- A changed source at one URL creates a new snapshot; replaying identical content does not duplicate curated records.
- Revised statistical geography does not overwrite historical memberships or source labels.
- No-key, exhausted-credit, timeout and malformed-AI-answer paths fall back cleanly.
- Unknown AI citations or invented numbers are rejected.
- Admin routes reject unauthenticated/unauthorized users and CSRF failures; native tokens respect expiry, revocation and ability scopes.
- CSV/XLSX exports escape malicious formula text and include filters/units/source version.
- Mobile offline mode labels stale data and does not compute uncached authoritative scenarios.

Property tests should check that higher wages reduce days required, larger households increase food needs, and fixed-basis changes are dimensionally consistent. Database integration tests run against PostgreSQL, including GiST exclusion constraints and transactional publication. E2E tests cover selecting a region, resolving a category, switching dates, inspecting sources and downloading an export.

## 19. Implementation phases and exit criteria

### Phase 1 — reproducible foundation

Start from apps/laravel and verify its SQLite demo. Add PostgreSQL/Redis Compose, CI, OpenAPI generation and Expo shell. Preserve a documented no-key local boot. Run meaningful database and route checks; distinguish starter capabilities from target milestones.

### Phase 2 — source ingestion and review

Import the supplied research compilation into staging. Build NWPC discovery, original-order extraction, PSA metadata-driven adapters, immutable snapshots, issues/review screens, replay CLI and publication manifests. Show all 18 regions with explicit gaps. Resolve the four summary-date exceptions before using those records in a published time series. Expand CALABARZON ranges into exact applicable localities/categories before claiming exact worker resolution there. Retrieve or accept a reviewed official 2025 poverty import before labeling a poverty release 'latest'.

### Phase 3 — deterministic analytics and website MVP

Deliver wage selection, observed-threshold calculations, CPI-adjusted estimates, compatible inflation-lag comparisons, source explorer, methodology and CSV/XLSX/PDF exports. Publish only supported historical coverage. Finish accessibility and critical E2E tests.

### Phase 4 — mobile MVP

Deliver the same public API workflows in Expo, favorites, offline cached results and native development builds. Verify Android and iOS navigation, date/category changes, data freshness and export opening.

### Phase 5 — optional Grok explanations

Add the provider adapter, fact bundles, reviewed text retrieval, answer validation, budget limits and deterministic fallback. Demonstrate the entire product with AI disabled and with an injected provider failure.

### Phase 6 — release preparation

Deploy preview services with migrations, smoke checks, backup/restore verification and observability. Produce a short demo script showing a wage increase, a purchasing-power comparison, an unresolved data gap and source traceability. Prepare production/store settings; perform publication/deployment only within the user's current authorization and configured credentials.

Do not stop after generating scaffolding or a list of TODOs. Deliver working increments. Where official evidence is inaccessible, implement the import/review flow, keep output visibly unavailable and document exactly what is missing.

## 20. Final deliverables from the coding AI

- Runnable web, API, ingestion worker and mobile apps.
- PostgreSQL migrations, seed/import commands and documented temporal schema.
- Source registry, immutable snapshot manifest and parser replay workflow.
- Versioned seed data with explicit review status, coverage and limitations; supplied research extracts remain staging until source/category validation.
- Deterministic Laravel calculation services and evidence-backed tests, with matching Python audit fixtures.
- Generated API client and documented response contracts.
- Data and chart exports with units, filters, assumptions, publication/method versions and source attribution.
- Optional Grok integration with a verified no-key fallback and quotas.
- Docker Compose, deployment configuration, .env.example and operations/runbook documentation.
- A concise verification report stating what passed and which source/engine/platform checks remain unavailable.

Build SahodCheck around this contract: **a user can follow every chart or number back to its source, selected date, worker category and calculation assumptions.**

## 21. Implemented weekly updater and dashboard (December 12, 2026)

- services/ingestion/refresh.py: bounded HTTP retrieval of 18 NWPC regional pages and four PSA tables, raw snapshots, regional/metadata validation, changed-text detection, Groq/xAI JSON-schema extraction with numbered evidence lines and source-amount checks.
- php artisan sahod:refresh: process timeout/overlap lock, atomic statistical merges, missing-value retention, run/source-health ledger, deduplicated changed-wage staging.
- routes/console.php: Monday 06:30 Asia/Manila schedule; local Codex automation is active with the same cadence. Hosting requires its own scheduler. Do not enable both schedulers for the same deployment.
- Dashboard: all-region comparisons, daily wage categories, gross-income/food scenarios, observed vs CPI-adjusted food labels, all-items/food CPI toggle, historical non-agriculture summaries, rice observations, future tranches, source health/activity and CSV downloads.
- The LLM is an extraction assistant. Amount/evidence validation is insufficient to establish correct legal category/date interpretation. Changed wage candidates remain pending source review; statistical data merges automatically and already imported tranches activate by date. Do not claim fully automatic legal wage publication.
- Secrets stay in the local Laravel .env and are excluded from ZIPs/Git. Provider calls are capped per run; account quota/pricing is provider-controlled. Do not promise free unlimited inference.
- The local weekly automation requires this computer and Codex to be available. First scheduled run is Monday, December 14, 2026, at 06:30 Philippine time. No cloud deployment has been performed.
