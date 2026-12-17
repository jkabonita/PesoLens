# Crawling and crypto operations

PesoLens uses scheduled ingestion and serves saved observations from Neon. Page views do not contact publishers, Crawl4AI, LlamaParse or market APIs. The hosted Laravel worker on Render checks for due jobs. GitHub Actions schedules wake the service and verify completion.

## Philippine source coverage

The registry in services/ingestion/news_sources.json lists 36 national, regional and government sources. Each entry records publisher ownership URL, approved hosts, coverage, verification date, primary feed or listing and optional alternate endpoints. Government releases are identified separately from independent reporting. Registration verifies source identity, not the truth of every headline. This is a curated registry, not exhaustive coverage of Philippine media.

The collector requests publisher RSS/Atom or HTML directly first. It follows up to three approved HTTPS redirects. HTML failures or JavaScript shells can use Crawl4AI; listing parser failures get one rendered retry. A failed feed can use a publisher-owned HTML alternate. No access controls are bypassed. Unavailable publishers remain visible in source health.

General and regional feeds are filtered for economic, household money, energy, employment, tax and crypto topics. Business feeds retain broader business coverage. Canonical article links deduplicate tracking variants. Each feed is bounded to 60 entries, each listing to 35 headlines, and confirmed fuel parsing to four articles per run. Publisher-supplied descriptions are plain text limited to 240 characters; full articles are not republished. Available bylines and publication precision are retained. Missing dates never become retrieval dates. Forecasts never become confirmed fuel changes.

Fintech News Philippines covers crypto, lending and payments. The Social Security System publishes member loan and pension announcements. The Market Monitor and The Daily Chronicle PH supply business feeds filtered for money topics. BusinessWorld has separate Stock Market and Banking and Finance checks under one publisher. Their listing cards show publication times in Manila and their RSS feeds provide a fallback. All six endpoints use the same 150-minute cache. The news filters include loans and credit, investing and trading, and crypto. A publisher crypto tag can identify a story even when the headline omits the asset name.

## Google News discovery and crawler budgets

Up to three calls to Crawl4AI POST /tools/google-news search the Philippine edition. Two cover the economy and crypto. The third rotates every three hours among employment, public budgets, contributions and taxes, energy, banking and exchange rates, investments and trading, and loans and credit. Each uses lang=en-PH, country=PH, limit=12 and a three-day query window. Tested responses contain rows with title, source, url, google_url and RFC 2822 published timestamps. Only resolved HTTPS URLs on the publisher registry become headlines. Google redirects, unregistered domains, missing dates, dates older than three days and future dates are excluded. Search snippets are not presented as publisher descriptions. Discovery records identify their index publication basis and link directly to original reporting. Source identity and metadata validation do not independently verify every reported claim.

Discovery shares the process budget with rendered HTML recovery and can use up to three calls before publisher traversal. The first publisher rotates each three-hour interval so a fixed source order cannot monopolize fallback calls. Discovery successes and failures are cached for 150 minutes. Failed or unusable paid HTML attempts have a separate twelve-hour cooldown while direct publisher checks remain eligible after 150 minutes. The google-news tool can perform several internal fetches and actual credit usage can exceed the catalog base cost; the tested twelve-result call charged several credits. Existing account limits and credit/rate-limit stops apply, with no automatic paid retries. The separate audit reads the same caches. LlamaParse reuses completed jobs for one day. Configure the hosted worker request budget in Render settings.

BitPinas adds Philippine digital-asset coverage, Bilyonaryo business reporting, Baguio Herald Express regional coverage and DOE energy releases. Government releases are a source's own statements. Feed connections with no matching current money story are reported separately from failed connections.

## Section source links

The daily workflow runs the economic, budget, bank, fuel and tax checks and then refreshes links from 15 registered sources in services/ingestion/section_sources.json. A failure in either command still lets the other finish. To rerun just the link collection, choose context in Actions or use the local --context command.

Each page can supply up to eight relevant HTTPS links on its own host and a short description. The collectors try direct HTML, rendered HTML through Crawl4AI and finally LlamaParse Markdown. A separate money-cache/context directory and distinct database identifiers keep link checks independent of numeric parsers that read the same URL. A source link cannot change a tax rate, wage order or quote. The application labels saved links as stale after 48 hours or a failed check.

The section_context field in /api/v1/money includes the associated sections, links, retrieval method, check time and status. The application also matches up to six related headlines to topics without a dedicated news feed. The registry covers wages, location, economy, exchange, budgets, banks, fuel, taxes, news and crypto. Check /sources for ongoing coverage.

## LlamaParse fallback

The LlamaIndex credential is stored as LLAMA_CLOUD_API_KEY in Render secret settings for the hosted worker and in the ignored local environment for operator runs. Set LLAMAPARSE_ENABLED=true to enable it. Laravel explicitly passes cached configuration to the ingestion subprocess.

The client submits POST https://api.cloud.llamaindex.ai/api/v2/parse with source_url, rule-based fast tier, pinned 2026-11-30 version, link annotations and a ten-page limit. It polls GET /api/v2/parse/{id}?expand=markdown for at most 30 iterations, stopping new polls after 75 seconds. Each HTTP timeout is 25 seconds and response size is capped at 2 MB. The default budget is four job submissions per process, hard-capped at twelve. Authentication, credit or rate-limit failures disable further submissions for that process. The private cache retains pending job identifiers and permits another poll after one hour, without resubmitting the job within one day.

Fallback output is Markdown. Only explicit links to approved hosts become headlines or section references. OCR dates, prose and tables never enter official financial parsers. Recovered links have no inferred publication timestamp and carry retrieval_method=llamaparse-fast. Provider error bodies and credentials never enter public source health.

Successes and failed attempts share a 24-hour cache. The provider may itself reuse parse results. This fallback cannot guarantee a fresh response from a restricted site. Crawl4AI remains the HTML provider; LlamaParse is the final recovery step for publisher and section links.

## Crypto integration and licensing

The upstream nirholas/crypto-data-aggregator LICENSE restricts reuse without written permission. PesoLens includes no upstream source code or SDK. Its original adapter calls the documented public /api/market/coins?type=top&limit=20 endpoint. The upstream service returned HTTP 500/503 during December 13, 2026 integration checks; it remains primary and retries after its hourly cache expires.

CoinGecko's public /api/v3/coins/markets endpoint provides the direct fallback. Both sources must supply Bitcoin, Ethereum, Solana, Tether and USDC with valid positive USD quotes, market cap, volume, changes and timezone-aware provider timestamps. Quotes older than six hours, future timestamps, nonfinite values, missing coins and duplicate identifiers reject the entire response. Seven-day change may be unavailable.

Live CoinGecko calls are spaced at least fifteen seconds apart; cache hits add no delay. HTTP 429 stops remaining live CoinGecko calls for that process without retrying. Rate-limit failures become eligible after two minutes for a later scheduled or manual run, while successful data keeps the fifty-minute cache. Previously validated observations remain published. Shared public-provider limits can still interrupt a run.

Each asset also requests seven-day history from /api/market/history/{id}?days=7, falling back to CoinGecko /api/v3/coins/{id}/market_chart?vs_currency=usd&days=7. History validates 48–2,000 finite positive USD points, strictly increasing provider timestamps, no gaps over six hours, at least six days of coverage and an endpoint no older than six hours. Invalid history never replaces the last good series. A rolling-7d record per asset/provider bounds storage. The UI shows 24-hour and seven-day graphs, exact dates, a range-specific vertical axis, accessible observation sliders and a complete values table. No points are fabricated. Quotes and history have independent provider times and two-hour stale badges. Market responses additionally retain available 24-hour high/low and supply fields; absent values remain unavailable.

The /crypto page and /api/v1/money expose attribution, original update times and source health. Quotes become stale after two hours. Provider outages retain the last validated data. Values are indicative aggregated USD quotes; fees and spreads are excluded and no official BSP PHP conversion is implied. Crypto news comes from the Philippine publisher registry. A stablecoin quote is not assumed to equal one dollar.

News and hourly crypto runs update Neon without snapshot commits or Render rebuilds. Seven days of quote history are retained after successful refreshes. Weekly/all public exports include quotes and rolling history for offline setup and recovery.

## Schedules and cache

| Mode | Philippine time | Minimum cache interval |
| --- | --- | --- |
| Regional wage review and bulk export | Tuesday 08:00 | Seven days for wage sources |
| Financial checks and section links | Daily 09:05 | 22 hours for direct checks, 24 hours for LlamaParse |
| Publisher news and Google discovery | Every three hours, minute 15 | 150 minutes |
| Inflation within news mode | First due news run | 24 hours |
| Official FX | Weekdays 10:30 | 24 hours |
| Crypto quotes and five histories | Hourly, minute 45 | 50 minutes |
| Institution images | Tuesday 08:20 | Seven days |

The hosted worker can start late after Render sleeps. Cache intervals are shorter than the three-hour/hourly schedule to tolerate delays. Inflation retains its daily cache. Jobs serialize and preserve private caches on the current container. Container replacement can discard HTTP caches. Conditional direct requests use ETag/Last-Modified. Crawl4AI request limits are configured on Render, with 12 calls by default locally and at least 6.1 seconds between submissions. APIs, RSS, PDFs and spreadsheets never use the browser provider. Source and returned URLs must match approved HTTPS hosts.

Weekly wage and money ingestion have separate Crawl4AI budgets. The news and context collectors can use LlamaParse. Failed retries wait for the next cache interval. Actions restores the caches; the audit reads the same cache state.

## Verification and troubleshooting

Run from repository root, with provider settings loaded into the process environment:

~~~powershell
python -m pytest services/ingestion -q
python scripts/audit_news_sources.py
php apps/laravel/artisan pesolens:refresh --news
php apps/laravel/artisan pesolens:refresh --crypto
php apps/laravel/artisan pesolens:refresh --daily
php apps/laravel/artisan pesolens:refresh --context
~~~

The audit writes docs/source-audit.json with every registered publisher, headline count, transport and endpoint health. A successful connection with zero matching headlines is distinct from a failed source. News Actions runs upload a report artifact for fourteen days. The committed report is a dated integration observation.

Check Actions, its audit artifact and /sources when data is old. Verify secret names, credits and next_check_at before retrying. Resolve changed endpoints in the registry, add parser tests and rerun with the existing cache. Do not delete caches merely to force billable requests. Review legal wage changes separately.

Actions invokes the encrypted Render deploy hook for main pushes and published snapshots. The service reported automatic deployment enabled, but no build or commit event arrived after the integration merge, so the existing hook remains the verified deployment path. Deployment verification waits for the exact revision in /healthz and exercises thirteen pages including /about, APIs, calculators, exports and assets. News, crypto, daily and context runs only update the hosted database. Revert the implementation commit through Git to roll back the application; Neon observations remain intact. The offline importer preserves existing records and is not a destructive snapshot restore.

References: [LlamaParse recipes](https://developers.llamaindex.ai/llamaparse/parse/guides/recipes/), [Aggregator API](https://github.com/nirholas/crypto-data-aggregator/blob/main/docs/API.md), [upstream license](https://github.com/nirholas/crypto-data-aggregator/blob/main/LICENSE), [CoinGecko API](https://docs.coingecko.com/reference/coins-markets).

## Feed concurrency and cache updates

The news worker warms primary feed caches with up to four concurrent direct requests, one per host in that batch. HTML, alternate discovery and paid recovery keep their existing order and service limits. The parsing pass reuses each result, including failed checks. Identical bodies keep their existing file. Changed responses and check metadata use same-directory atomic replacement. Missing bodies and unreadable metadata trigger a fresh download. Weekday FX refresh uses a 22-hour minimum cache interval to tolerate small differences in worker start time.

## DOE Oil Monitor

The hosted worker runs the oil monitor independently at 09:05 PHT alongside the other daily checks. Local daily runs include the oil monitor by default. A single amount uses the numeric value field. A reported range has a null value and signed value_min and value_max fields, also exposed in the last two money CSV columns. A decrease has negative endpoints. The period is the report date. The effective period is retained separately when the report specifies it. Missing or repeated products fail validation.
