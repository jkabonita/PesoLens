PesoLens runs as one Render Docker web service with Laravel, nginx and native Python. Neon project tiny-moon-46309142 (organization org-orange-sun-54648310) holds persistent PostgreSQL data. The existing Neon Realtime and private uploads configuration is preserved in neon.ts.

Render deploys [GitLab main](https://gitlab.com/jkabonita/pesolens/-/tree/main) after the GitLab pipeline passes. See [Temporary GitLab CI/CD](#temporary-gitlab-cicd) for the active refresh schedules. The GitHub workflows described below are paused during the migration.

Required Render environment variables:

- APP_KEY: a persistent Laravel encryption key.
- APP_ENV=production, APP_DEBUG=false, APP_URL=https://your-service.onrender.com.
- DB_CONNECTION=pgsql, DATABASE_URL: pooled Neon URL, DATABASE_URL_UNPOOLED: direct Neon URL.
- DB_SSLMODE=require, TRUST_PROXIES=true, LOG_CHANNEL=stderr.
- CACHE_STORE=database, SESSION_DRIVER=database, QUEUE_CONNECTION=sync.
- SAHOD_PYTHON=/opt/venv/bin/python (also provided by the image).

Set the Render health check to /healthz. It checks both the database connection and seeded public datasets. /up is process liveness. Migrations use the direct connection under a PostgreSQL advisory lock. Startup imports bundled datasets only into empty corresponding tables. It never resets the live database. Published data, caches and sessions survive Render restarts in Neon; source caches and generated reports on the container filesystem are disposable.

GitHub repository secrets APP_KEY, DATABASE_URL and DATABASE_URL_UNPOOLED are used by Refresh public data and merge to main. RENDER_DEPLOY_HOOK_URL is the encrypted Actions secret for requesting deployments. Render reported automatic deployment enabled, but no commit event/build arrived after the integration merge; the hook is the verified path. The DEPLOYMENT_URL repository variable points to the Render URL. Secrets must remain in encrypted settings, never public snapshots or workflow files. LLM extraction is disabled in scheduled jobs; deterministic parsers perform the source refresh. The local optional LLM configuration remains supported.

GitHub Actions runs these schedules (UTC; Philippine time is UTC+8):

| Mode | UTC | Asia/Manila |
| --- | --- | --- |
| Wages/statistics and weekly money | Tuesday 00:00 | Tuesday 08:00 |
| News and confirmed fuel reports | Every three hours at minute 15 | 02:15, 05:15, 08:15, 11:15, 14:15, 17:15, 20:15, 23:15 |
| Official data and section links | Daily 01:05 | Daily 09:05 |
| Official exchange rates | Weekdays 02:30 | Weekdays 10:30 |
| Crypto quotes and history | Hourly at minute 45 | Hourly at minute 45 |
| Institution images, at most 40 due sites | Tuesday 00:20 | Tuesday 08:20 |

Run the refresh workflow manually with all, weekly, daily, context, fx, news, crypto or brandmarks. The daily job runs the financial checks and the section link collector independently. It reports failure after both finish if either command fails. Context runs the link collector alone. Jobs serialize, reuse source caches and validate records before writing them to Neon. Unavailable or changed source formats retain existing verified observations and show their source status; a run fails if every source for a mode fails. Wage changes remain candidates for human legal review and are never automatically published.

Crawl4AI Cloud is integrated into the existing refresh job using the repository secret `CRAWL4AI_API_KEY` (a read key; no write key is needed). The endpoint is `POST https://api.crawl4ai.com/tools/scrape`, authenticated with a Bearer header. It returns original HTML to the same deterministic parsers; it never extracts financial values with an LLM. Publisher HTML listings use direct requests first, and HTTP-denied or empty JavaScript HTML pages use it as a fallback. Bank parsers can request one cloud retry when their expected HTML is missing. Financial APIs, RSS/XML, PDFs and XLSX remain direct requests. Source and returned final URLs must be approved HTTPS hosts; unapproved publisher redirects fail. Cloud-returned final URLs are checked before parsing or caching, but any redirect fetching inside the hosted service is controlled by that service. Empty, challenged or truncated cloud pages fail validation.

`CRAWL4AI_MAX_REQUESTS=24` bounds each Python ingestion process (wage and money refreshes are separate processes); `CRAWL4AI_TIMEOUT=45` bounds each provider request. Requests serialize with a minimum 6.1-second spacing. Credentials, exhausted credits and provider rate limits stop later cloud calls in that process. Calls are not automatically retried, avoiding repeat charges. Money-source cloud attempts, including failures and parser review, are persisted in the same source-specific persistent cache restored by Actions. Existing direct failures may get one cloud attempt on first enablement. Provider response bodies and keys are never copied to source errors. Private ingestion reports include request counts and credits; published source health continues to show failed or review states and preserves verified observations.

Run `Verify Crawl4AI cloud integration` manually to verify the configured key and parse one current DZRH listing without updating Neon or publishing data. It also runs offline regression tests. Push triggers for this provider check are limited to codex/crawl4ai-actions. Local refresh commands receive the cloud settings from Laravel config, including when config is cached. The read key belongs only in encrypted Actions Secrets and the ignored local `.env`; the write key is unused. Render does not need the key because scheduled retrieval runs in Actions. No Crawl4AI dependency or browser is added to the Render image.

News, daily, context and crypto modes write validated observations directly to Neon, save their private caches and verify the live site without a deployment or snapshot commit. After other successful refresh modes, the job exports allowlisted public JSON/CSVs and institution assets, validates their content and hashes, pushes a codex/data-refresh-<run>-<attempt> branch, merges it into the latest main, reruns validation and tests, and pushes main. Source HTTP caches are saved immediately after ingestion, including failed attempts, before publication or deployment. A later failure therefore does not discard request-limit state. Cache keys include the run attempt so retries can save updated state. Conflicts or branch protection fail the job without overwriting main. A GitHub Actions push does not recursively trigger another Actions workflow; the refresh job runs its own tests and invokes the configured Render hook. Deploy main to Render handles ordinary main pushes and manual deployment requests. Both wait for /healthz to identify the exact merged Git commit, then check public features. No Render cron or always-running worker is required.

The three former laptop-based Codex refresh automations are paused after hosted refresh verification. Run the GitHub refresh workflow to update production manually; local Artisan commands affect the configured local database unless hosted credentials are explicitly provided. Do not start a second scheduler inside the free Render web container.

Free Render services can sleep when idle. GitHub schedules can be delayed or disabled after prolonged repository inactivity; review the Actions run history and source-health page. No scheduler can guarantee that an upstream publisher remains accessible. Source failures are visible and never replaced with invented observations.

Local SQLite use remains unchanged: install the normal Python requirements and Laravel dependencies, then run php artisan sahod:setup from apps/laravel. Hosted startup intentionally requires PostgreSQL. Tests force SQLite :memory: and clear hosted URLs so RefreshDatabase cannot reset Neon.

LlamaParse fallback requires LLAMA_CLOUD_API_KEY in Actions Secrets and LLAMAPARSE_ENABLED=true in refresh-job configuration. The refresh workflow sets LLAMAPARSE_MAX_REQUESTS=8 per process for publisher and section link recovery. News updates Neon every three hours; crypto quotes and five price histories update hourly. These modes do not commit snapshots or deploy the app. Weekly/all exports include current news and crypto for offline recovery. [Crawler operations](docs/CRAWLING.md) documents contracts, audits and licensing.

The [Android workflow](docs/ANDROID.md) builds the Kotlin client independently. Web data changes are visible on reload. A new APK is needed for native changes such as the Sections menu or the embedded About portrait.

When GitHub is unavailable, local commits and backups remain usable. They do not trigger Actions or change Render. After access returns, verify a successful run on main, check the deployed revision in /healthz and compare check times in /sources. Use a manual refresh for missed runs if necessary.

## Temporary GitLab CI/CD

The public GitLab repository uses `main`. The existing Render Docker service tracks that branch with **After CI Checks Pass**. Render waits for GitLab tests and the container smoke test. The GitLab copy of `render.yaml` describes this setup. Keep the original GitHub Blueprint paused to prevent it from switching the service back. Check that `/healthz` reports the full GitLab commit SHA after deployment. The GitHub instructions above apply after switching back.

Set PESOLENS_HOSTED_REFRESH=true on the Render service. The supervised worker serializes Laravel and Python checks, stores completed slots in the Neon database cache, and catches up on the newest missed slot after sleep. It runs independently of web requests. The read-only /api/v1/refresh-status endpoint reports pending, running, retrying, ok or failed for each mode. A failed crypto check gets one retry after five minutes if the same hourly slot is still current. The GitLab job waits during this cooldown. A successful run can still have individual unavailable sources. See /sources for details. Python response caches are local to the running instance. The weekly wage job stages changes for review. The daily economic check includes the money sources that the GitHub weekly task also visits.

Use these GitLab pipeline schedule descriptions on main. The first word selects the check. GitLab lists Asia/Singapore for the same UTC+8 hours as Asia/Manila. The schedule job reads the status endpoint and waits for the relevant checks. Database access, app credentials, and scraper settings remain on Render. No deploy hook or separate cron service is required.

| Description | Cron at UTC+8 |
| --- | --- |
| Daily economic data and section links | 5 9 * * * |
| News and confirmed fuel reports | 15 2-23/3 * * * |
| FX official BSP rates | 30 10 * * 1-5 |
| Weekly wage and statistics review | 0 8 * * 2 |
| Crypto quotes and history | 45 * * * * |

Scheduled pipelines use GitLab runner minutes. If a schedule is delayed or the quota is exhausted, the worker checks due sources when the service next runs. Institution images ship in the tested container. Use the existing image refresh and validation scripts when updating the bundled catalog.

Before restoring GitHub Actions, pause the GitLab schedules, set PESOLENS_HOSTED_REFRESH=false on Render and switch the service back to the original GitHub main branch. Check /healthz for the expected revision before restoring Blueprint auto-sync.
