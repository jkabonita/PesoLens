# PesoLens

**Philippine public finance and everyday money.** I designed and built PesoLens as a source-linked dashboard for readers comparing public spending, regional wages, economic indicators, and everyday costs. It combines a Laravel web application with Python data collectors, calculators, an English and Filipino question interface, and an Android client. Local development uses SQLite; the hosted Render service stores records in Neon PostgreSQL.

PesoLens exists to make scattered public records easier to understand and verify. Its purpose is to help people connect national budget decisions with regional wages and everyday money questions, while keeping the date, scope, and original source visible beside the figures. It is intended for Philippine residents, workers, students, journalists, civic groups, and anyone who needs a clear starting point for exploring public financial information.

Read the [project overview](docs/PROJECT_OVERVIEW.md) for its purpose, intended readers, product principles, and data flow.

Live app: https://pesolens-neon-render.onrender.com · [Portfolio case study](https://jancee.vercel.app/projects/pesolens) · [Source repository](https://github.com/jkabonita/PesoLens#readme)

[![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)](https://laravel.com/)
[![Python](https://img.shields.io/badge/Python-3.13-3776AB?logo=python&logoColor=white)](https://www.python.org/)
[![PostgreSQL](https://img.shields.io/badge/PostgreSQL-Neon-4169E1?logo=postgresql&logoColor=white)](https://www.postgresql.org/)
[![SQLite](https://img.shields.io/badge/SQLite-local-003B57?logo=sqlite&logoColor=white)](https://www.sqlite.org/)
[![Kotlin](https://img.shields.io/badge/Kotlin-Android-7F52FF?logo=kotlin&logoColor=white)](https://kotlinlang.org/)
[![Docker](https://img.shields.io/badge/Docker-2496ED?logo=docker&logoColor=white)](https://www.docker.com/)
[![GitHub Actions](https://img.shields.io/badge/GitHub-Actions-2088FF?logo=githubactions&logoColor=white)](https://github.com/features/actions)
[![Render](https://img.shields.io/badge/Render-hosting-46E3B7?logo=render&logoColor=111827)](https://render.com/)

## Product screenshots

| Public-money dashboard | Budget comparison | Take-home pay calculator |
| --- | --- | --- |
| ![PesoLens dashboard with dated indicators, budget sectors, and economic trends](docs/screenshots/money-dashboard.webp) | ![PesoLens enacted budget and executive proposal comparison](docs/screenshots/budget-comparison.webp) | ![PesoLens take-home pay estimate with deductions](docs/screenshots/take-home-pay.webp) |

## Feature highlights

- Compare ten priority sectors across the enacted national budget and the following-year executive proposal with links to source publications.
- Explore monthly inflation, unemployment, international reserves, official exchange rates, fuel, crypto, and Philippine financial news.
- Compare minimum wages across all 18 regions, estimate payroll deductions, and check bank or e-wallet transfer fees.
- Ask a budget question in English or Filipino and inspect dated source cards for the retrieved figures.
- Review source freshness and the latest saved data when a publisher is temporarily unavailable.

## What PesoLens is for

Public budgets, wage orders, economic releases, tax rules, and bank fees are published by different institutions and often use different formats and reporting periods. That makes basic questions harder to answer: What changed between a proposal and an enacted budget? How does a regional wage compare with estimated take-home pay? Which period does an inflation figure describe, and where was it published?

PesoLens brings these records into one browsable reference. It labels budget stages separately, presents wage and payroll calculations with their assumptions, groups dated economic observations into trends, and links figures and answers to their source publications. When a publisher is unavailable, the app can continue showing the latest saved observation with its date and source status.

The project is a research and information tool. It does not claim complete coverage of every government dataset or financial product, does not treat a proposal as enacted spending, and does not invent missing values. Estimates depend on displayed inputs and documented assumptions. See [accuracy and limits](#accuracy-and-limits) and the [project overview](docs/PROJECT_OVERVIEW.md).

## Technology stack

| Layer | Technologies | Purpose |
| --- | --- | --- |
| Web application | PHP 8.3+, Laravel 13, Blade, JavaScript, CSS, SVG | Serves responsive pages, calculators, APIs, and source-linked answers. |
| Data ingestion | Python 3.13, HTTPX, Beautiful Soup, feedparser, lxml, pypdf, pdfplumber, Pydantic | Collects and validates dated reports, tables, PDFs, and publisher feeds. |
| Question assistance | SQL-based retrieval, optional Groq summaries, Crawl4AI and LlamaParse fallbacks | Matches saved records to questions, with bounded optional summaries and source recovery. |
| Storage | Neon PostgreSQL in production, SQLite locally | Keeps dated observations available to the hosted service and local setup. |
| Android client | Kotlin, Android WebView | Presents the shared dashboard with native navigation and permission controls. |
| Quality and delivery | PHPUnit, pytest, Playwright, Docker, GitHub Actions, Render | Checks application changes, refreshes selected public datasets, and hosts the application and worker. |

See [DEPLOYMENT.md](DEPLOYMENT.md) for hosted setup and verification.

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

## Overview and public questions

The overview compares DBM priority allocations with the enacted national total, with a separate executive proposal on /budgets. Economic trends use the latest 6, 12 or 36 saved monthly observations. Motion can be paused. PesoLens requests device location automatically. If permission is denied or unavailable, it uses a rate-limited IPWhois estimate. Choose a workplace region or turn off detection on `/location`.

Ask PesoLens accepts a JSON `question` field of 2–180 characters at `POST /tools/ask` with the website session and CSRF header. Try “Economic overview”, “Health vs education”, “Magkano ang pondo sa edukasyon?”, “NCR inflation April 2026”, “GCash fees” or “USD to PHP”. Laravel reads the latest matching published records on each request and returns up to four dated source cards. The overview brings together headline inflation, unemployment, GDP growth and the BSP USD reference rate. Regional inflation uses the same month one year earlier. Headlines are retrieved separately. Missing periods and actual disbursements are never inferred.

For optional summaries, set `GROQ_API_KEY` in `apps/laravel/.env` or in the hosting provider’s secret settings. Ask uses the existing Python environment and pinned HTTPX and Pydantic dependencies. On Linux or macOS, set `SAHOD_PYTHON` to the virtual environment’s Python executable. The defaults are `ASK_GROQ_ENABLED=true`, `ASK_GROQ_MODEL=qwen/qwen3.8-27b` and `ASK_GROQ_DAILY_CALLS=100` across the application per Manila calendar day. Set the limit to zero to stop new calls, or disable the feature to hide summaries entirely. The weekly extraction settings are independent.

Only the requested language, task and up to four public facts of 240 characters each are sent to Groq. Raw questions, links, documents, salary inputs and history stay out of the prompt. Each completion is capped at 128 tokens. The one-day cache is keyed by model, task, language and matched facts, so a changed value or period selects a new entry immediately. Simple English lookups, stale records, legal wage categories, headlines and missing matches skip generation. If the key, Python, Groq or validation is unavailable, the source cards still work. AI summaries can misinterpret a record. Verify important figures with the linked publication.

## Public website and private integration API

The public homepage introduces everyday tools, dated exchange-rate context and topic navigation without an account. Pages and CSV downloads are public. Interactive tools use the session and request-forgery protection on `POST /tools/ask`, `/tools/taxes/calculate`, `/tools/location/map`, `/tools/location/device` and `/tools/location/ip`. These remain anonymous public tools with input validation and per-IP limits. Browser requests are inspectable; CSRF is not user authentication.

All `/api/*` routes require `Authorization: Bearer <token>`. Set `PESOLENS_API_TOKEN` to a securely generated value of at least 32 characters in server secret settings only. An unset or short value disables API access. Missing, invalid and query-string credentials receive a generic 404. Never put this token in Blade, JavaScript, Vite variables, a mobile build or a URL. The Android WebView continues to use the public website session and needs no integration credential.

API and website limits share buckets for the same tool. HTML and tool responses are not stored in shared caches. Response middleware adds a Content Security Policy, frame restrictions, MIME protection and referrer/permission policies. These controls do not make published information private: figures, original source links and CSV exports are intentionally public.

## Pages

- /wages: 18 regions, dated wage categories, food/poverty needs and CPI estimates.
- /economy and /exchange: PSA/BSP indicators, policy rate, reserves and official reference FX.
- /budgets: distinct proposed/approved/signed stages, evidence and unavailable-stage labels.
- /banks: 105 BSP transfer disclosures, 457 BSP bank-directory entries, personal/corporate fees, wallet issuers and verified product terms.
- /fuel and /news: dated DOE changes, confirmed news adjustments and frequently checked publisher links and short feed descriptions.
- /crypto: five major digital assets, interactive 24-hour/seven-day USD graphs, exact observations, daily ranges, supply, market cap, volume, provider timestamps and Philippine crypto news.
- /taxes: TRAIN, employee/employer SSS, PhilHealth, Pag-IBIG and other deductions.
- /location and /sources show location preferences, workplace region and visible freshness.
- /about introduces the project and its developer, Jancee Kenn Abonita. The [Kotlin Android app](docs/ANDROID.md) includes the portrait and developer credit in its Sections menu.

All pages share the same desktop/mobile navigation and footer, including /wages. Banks have name/alias search, customer-type filters, 15-row fee pages and a 24-card directory. News has publisher/topic/search filters and 18-headline pages. Identity images are stored locally from official institution sites; site icons and unavailable-logo initials are labelled. No external logo requests happen on page loads. Trademarks remain their owners' property; no affiliation is implied.

## Automatic updates

Render deploys GitHub main after CI passes. A worker in the web service updates Neon and GitHub Actions verifies hosted progress. In Philippine time, crypto runs hourly at minute 45, headlines every three hours at minute 15, and economic, budget, bank, fuel and tax sources plus section links daily at 09:05. Official FX runs weekdays at 10:30. Regional wage checks run on Tuesdays at 08:00. Institution images ship with each release. After sleep, the worker catches up on the most recent check for each feed. Check /sources for actual retrieval times.

~~~powershell
php apps/laravel/artisan sahod:refresh
php apps/laravel/artisan pesolens:refresh
php apps/laravel/artisan pesolens:refresh --fx
php apps/laravel/artisan pesolens:refresh --news
php apps/laravel/artisan pesolens:refresh --crypto
php apps/laravel/artisan pesolens:refresh --daily
php apps/laravel/artisan pesolens:refresh --fuel
php apps/laravel/artisan pesolens:refresh --context
php apps/laravel/artisan pesolens:refresh-brandmarks
~~~

Source-specific persistent caches also limit manual reruns and failed-source retries. Page loads never trigger financial scraping or LLM calls. Submitting a question may request a Groq summary. Weekly extraction is hash-deduplicated and capped. Legal wage changes remain pending review.

Direct publisher requests run first. Crawl4AI Cloud recovers HTML listings and retries blocked or JavaScript-only bank/wage pages. Set the CRAWL4AI_API_KEY read key and CRAWL4AI_ENABLED=true in Render secret settings for the hosted worker and in GitHub Actions Secrets for scheduled refreshes. For local refreshes, set `CRAWL4AI_ENABLED=true` and the key in `apps/laravel/.env`. Existing parsers still validate every financial value. Feeds, APIs, PDFs and spreadsheets use their original retrieval. The hosted refresh and local defaults limit each process to 12 Crawl4AI calls and four LlamaParse submissions. Crawl4AI spaces requests at least 6.1 seconds apart and stops on credential, credit or account rate failures. Successful and failed money-source checks share the existing persistent cache. `Verify Crawl4AI cloud integration` checks the real key and a publisher parser without changing Neon or public snapshots. See [DEPLOYMENT.md](DEPLOYMENT.md) for limits and operation.

The Philippine news registry in services/ingestion/news_sources.json covers 36 national, regional and government sources. See [crawler operations](docs/CRAWLING.md) and the [dated source audit](docs/source-audit.json) for the complete coverage and tested endpoint status. Python reads publisher feeds and listings. Topic filters cover loans, investing and trading, crypto, banking and other money news. Headlines link directly to original reporting. Publisher health is visible; a successful connection can legitimately yield no matching stories.

## Accuracy and limits

Coverage is broad, not every public record, bank product, fee channel or perk. Senate/ABS-CBN/BusinessMirror/Panay News/Maya restrictions and the Pag-IBIG circular challenge are visible; missing rates are not guessed. The calculator labels its Pag-IBIG assumption and changed legal sources require review. Treasury auction yields are linked only. Some official sites restrict image retrieval; unavailable logos keep labelled initials. Browser permission decisions cannot be forced to re-prompt. Reference FX excludes retail spreads; older DOE reports are dated; forecasts are not implemented price changes.

[ARCHITECTURE.md](ARCHITECTURE.md) provides CLI/database/source contracts, privacy, schedules and the Android client. Public JSON/CSV exports and the original all-region XLSX are under outputs. GitHub runs bounded code checks for relevant changes and verifies Render deployments. Scheduled freshness checks wake Render and authenticate to its private status endpoint; the hosted worker updates Neon and retries temporary feed failures once after five minutes. Neon retains data across restarts.

The GitHub freshness monitor runs hourly and after daily, news, FX and weekly slots, while Docker verification and Android delivery are manual. It needs the same server API token as Render and never receives database credentials or publishes snapshots. See [deployment and CI](DEPLOYMENT.md) for workflow time limits, permissions and recovery.

## Local backups

For a local backup, use a separate bare repository on disk. If a remote named local-backup is already configured, confirm its path with `git remote get-url --push local-backup`. After each commit, run `git push local-backup HEAD` from the branch you want to save. Local pushes do not start GitHub Actions or deploy the site.

To save a separate copy of the current branch and its history, run the following from the project directory. Copy the bundle to another drive and restore into a new folder when needed. Local environment settings, private signing files, uncommitted edits and runtime databases need separate backups.

~~~powershell
git bundle create ../PesoLens.bundle HEAD (git symbolic-ref HEAD)
git bundle verify ../PesoLens.bundle
git clone ../PesoLens.bundle ../PesoLens-restored
~~~

## Verify

~~~powershell
.venv/Scripts/python.exe -m pytest services/ingestion -q
Set-Location apps/laravel
php artisan test
php vendor/bin/pint --test
~~~

With the local site running and Playwright Chromium available, run `.venv/Scripts/python.exe scripts/verify_location.py` from the repository root. It simulates permission approval, denial and throttling without contacting location providers.

From root, scripts/package_pesolens.py builds the credential-free archive and scripts/verify_pesolens_setup.py verifies a fresh SQLite setup without scraping.

Fifteen source pages supply links for ten sections. LlamaParse uses LLAMA_CLOUD_API_KEY to recover publisher and section links when direct and rendered pages fail. Source links never overwrite reviewed calculator rules. Crypto uses the documented Crypto Data Aggregator public API with CoinGecko fallback. Upstream proprietary code is not redistributed. See [crawler operations](docs/CRAWLING.md) for contracts, limits, licensing, source audits and recovery.
