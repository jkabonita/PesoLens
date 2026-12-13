# PesoLens verification — December 12, 2026

The Laravel app runs locally at http://127.0.0.1:8000. No public deployment or native mobile build is claimed. The GitHub repository contains the runnable source and public data snapshots.

## Executed checks

- Laravel: 35 tests passed, 201 assertions. Shared navigation, legal institution aliases, precise publication dates and legacy publisher mapping are included.
- Python: 25 tests passed, including source TTL/failure caching, fee columns/currencies/footnotes, forecast rejection, no article fetch for forecasts, policy/reserve alignment, canonical link deduplication, general-news filtering, listing metadata/dates, approved redirects and persistent normalized LLM deduplication.
- Pint: passed. JavaScript syntax checks: portal.js and money.js passed.
- All 16 page/API/export/liveness checks returned HTTP 200. All 11 pages contain an h1, one main/footer and identical primary navigation. Details: http-verification.json.
- SQLite journal mode: WAL. PRAGMA integrity_check: ok.
- Fresh isolated SQLite setup: passed without financial scraping. Loaded 49 wage rows, 108 thresholds, 3,852 CPI rows, 4,387 research observations, 1,182 money records and 75 sources.
- Browser checks: shared desktop and 390px mobile navigation, BPI/BanKo and Metrobank alias search, fee/directory pagination, personal/corporate fee switching, combined news publisher/topic filters and headline pagination. Earlier checks cover tax forms, currency conversion/swap and wage forms. The default ₱30,000 monthly scenario returns ₱26,542.45 take-home.
- Identity catalog: 73 local bank, institution and publisher images; all file hashes and image/SVG validation passed. White wordmarks receive contrasting backgrounds. These are not 73 bank logos or exhaustive directory coverage. Unavailable marks show labelled initials. Page loads make no remote logo requests.
- GPS mapping, rounded coordinates, provider failure, overseas fallback and NIR are covered by mocked Laravel tests. The browser controls actual permission; no forced re-prompt is claimed.
- ZIP integrity and credential/exclusion checks pass in package_pesolens.py. The archive excludes .env, SQLite, vendor, private response caches and logs.

## Snapshot coverage

| Latest view | Count |
|---|---:|
| Official FX currencies | 31 |
| Economic indicators | 5 |
| Budget observations | 12 |
| BSP transfer disclosures | 105 |
| BSP bank-directory entries | 457 |
| Direct transfer policies | 2 |
| Direct savings products | 3 |
| DOE fuel products | 3 |
| Confirmed news fuel observations | 0 |
| Unique displayed news headlines | 153 |
| Configured publisher connections | 15 |
| Budget document links | 12 |
| Source health entries | 75 |
| Local identity images | 73 |

Counts do not establish exhaustive product coverage. The loaded FX bulletin is dated December 11, 2026. BSP's fee disclosure is dated October 31, 2026. The latest loaded DOE report is November 24, 2026 and is visibly marked older. No news fuel announcement passing every date/amount/direction check was available; forecasts remain headlines.

## Source and rule limits

The expanded news refresh processed 172 records; ABS-CBN, BusinessMirror and Panay News were unavailable. Connections may return no relevant money headlines even when healthy. Senate and Maya retrieval also encounter restrictions. Some fuel articles are blocked or require parser review; these do not replace confirmed adjustments. Pag-IBIG's circular returns a browser challenge; its displayed contribution rule is a reviewed assumption, with an explicit warning. BIR/SSS/PhilHealth document hashes are monitored weekly; changed legal text needs review before rules change.

Every bank product/rate/perk is not verified. The broad directory and fee matrix retain their distinct purposes, dates, customer types and footnotes. Treasury yields and native mobile remain future work. Manual workplace selection overrides detected current location. Exact addresses and offline PSGC polygons are not claimed.

## Schedules

Laravel schedule:list confirms five commands: Tuesday 08:00 wage and bulk-money jobs, weekdays 10:30 official FX, daily 08:15 news/inflation, and Tuesday 08:20 institution images, all Asia/Manila. Image refresh checks up to 40 due sites, oldest first, with a seven-day per-site cache. Three local automations remain active; the weekly automation includes the image command after data refresh. These need this device and Codex; production needs one monitored persistent scheduler.

Financial scrapers retain seven-day/24-hour TTLs even on manual reruns. Failed sources retain the last verified data. Daily financial collectors make zero model calls. Optional wage extraction is capped and hashes each attempted normalized text before calling Groq, including failed/pending attempts. Legal wage changes remain pending review.

## Reproduce

Use the test commands in README.md, then scripts/verify_portal.py against the running server, scripts/package_pesolens.py, and scripts/verify_pesolens_setup.py. Keep source dates and limitations when extending or publishing data.
