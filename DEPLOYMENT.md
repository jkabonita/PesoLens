# Deployment and continuous integration

PesoLens runs as one Render Docker web service with Laravel, nginx and Python. Neon PostgreSQL holds published observations and shared job state. GitHub main is the single release source for code verification and Render deployments.

## GitHub workflows

Only application verification starts automatically on relevant main pushes or pull requests. Documentation-only changes do not start builds. Superseded runs for the same branch or pull request are canceled. Workflow tokens have read access, checkouts do not retain credentials, tests use isolated SQLite, and automatic jobs do not receive production database or crawler secrets.

| Workflow | Trigger | Maximum job time | Purpose |
| --- | --- | --- | --- |
| Verify application and deployment | Relevant main pushes, pull requests, or manual | 10 minutes | Python tests, public snapshot validation and Laravel tests |
| Optional production-container check | Manual verification with container_smoke enabled | 15 minutes | Docker startup, PostgreSQL and hosted worker dependency checks |
| Check hosted data freshness | Hourly and after news, daily, FX and weekly slots; or manual | 53 minutes | Wake Render and verify all due worker jobs through the private status endpoint, with at most 50 minutes of polling |
| Verify live Render deployment | Manual | 6 minutes | Check public pages, APIs, exports, assets and optional deployed commit |
| Verify Crawl4AI cloud integration | Manual | 5 minutes | One metered publisher check using the configured read key |
| Build Android application | Manual | 25 minutes | Build and lint APKs, with an explicit option to publish a signed release |

The scheduled GitHub freshness workflow wakes Render and verifies the latest slot of every feed. Only Render's hosted worker fetches sources and writes observations to Neon. The monitor has a read-only repository token and receives only DEPLOYMENT_URL and the server API credential; it has no database, crawler or deployment secrets and never commits snapshots. Code verification triggers the existing Render deployment hook after tests pass and verifies the deployed revision. Manual Crawl4AI and Android signing jobs use their specific secrets only when invoked.

Android debug artifacts expire after seven days and signed artifacts after fourteen days. Publishing a GitHub Release requires selecting publish_release on a main-branch run and supplying the signing secrets.

Public repositories can have free standard Actions usage, but GitHub platform limits and acceptable-use rules still apply. Job limits, caching and narrower triggers reduce unnecessary usage. These changes cannot guarantee exemption from account restrictions or explain a prior suspension without GitHub's account notice. Review billing budgets and Actions usage in GitHub account settings when needed.

## Render configuration

The tracked render.yaml describes the existing service, its GitHub repository, main branch, Singapore region, free plan and /healthz check. GitHub is the only repository that should receive release pushes.

Required settings include APP_KEY, APP_ENV=production, APP_DEBUG=false, APP_URL, DB_CONNECTION=pgsql, DATABASE_URL, DATABASE_URL_UNPOOLED, DB_SSLMODE=require, TRUST_PROXIES=true, CACHE_STORE=database, SESSION_DRIVER=database and QUEUE_CONNECTION=sync. SAHOD_PYTHON is /opt/venv/bin/python in the image. PESOLENS_HOSTED_REFRESH=true enables the supervised refresh worker. Optional crawler and Groq credentials belong in Render secret settings.

/healthz checks database connectivity and required published datasets and reports RENDER_GIT_COMMIT. /up checks application liveness. Startup applies migrations through the direct PostgreSQL connection under an advisory lock and seeds only missing datasets. It preserves existing records. Tests force an in-memory SQLite connection and clear hosted database URLs.

## Hosted source updates

The supervised worker checks due jobs every 45 seconds and serializes ingestion with a shared database lock. Job slots and last successful times persist in Neon. Source HTTP bodies and provider request caches live on the Render filesystem and can disappear when the container is replaced. After sleep, the worker handles the newest missed slot.

| Job | Philippine time, UTC+8 |
| --- | --- |
| Crypto quotes and history | Every hour at minute 45 |
| Publisher news and confirmed fuel reports | 02:15, 05:15, 08:15, 11:15, 14:15, 17:15, 20:15, 23:15 |
| Economic data, fuel and section links | Daily 09:05 |
| Official BSP exchange rates | Weekdays 10:30 |
| Wage and statistics review | Tuesday 08:00 |

The private /api/v1/refresh-status endpoint requires a server-held PESOLENS_API_TOKEN (at least 32 securely generated characters) in an Authorization: Bearer header and reports pending, running, retrying, ok or failed for each mode. Every failed feed gets one retry after five minutes in the same slot. A successful mode can still include unavailable individual sources. /sources shows those results. Previously validated observations remain available during outages. Wage changes remain candidates for review.

After a restart, the 40-minute feed lock can outlast the 35-minute worker lock. If the feed is busy, the worker waits five minutes before trying again and preserves the remaining attempts and last successful timestamp. The checker allows up to 50 minutes for the lock to expire and the recovery pass to finish.

News requires at least one validated headline written in the current run. A malformed publisher batch goes to review without blocking other publishers. On retry the worker runs pesolens:refresh --news --direct-news with a temporary cache so the normal 150-minute feed cache cannot replay a failed response. This pass skips Google News discovery, paid crawlers and the supplemental BSP inflation check. Render logs report the failure stage without forwarding raw process output. The freshness check waits for other active jobs to finish before reporting failed feeds by name.

Crypto quotes try the existing aggregator, CoinGecko, then CoinPaprika's public USD tickers. Each provider must supply all five assets with valid values and recent provider timestamps. One cached CoinPaprika request supplies the five fallback quotes without an API key. History remains independently validated against its original providers; a recovered quote never fabricates a chart or refreshes its history timestamp. JSON market APIs are excluded from metered HTML crawler fallbacks. Render uses the existing optional crawler credentials with limits of 12 Crawl4AI requests and four LlamaParse submissions per process.

The refresh-data.yml schedule wakes the existing service through scripts/check_refresh.py two minutes after worker slots: hourly at :47, every three hours at :17, daily at 09:07, weekdays at 10:32, and Tuesdays at 08:02 (Philippine time). Every scheduled run uses --mode all to catch missed jobs after sleep. Manual runs can select a single mode; daily also waits for context and fuel. Configure the same PESOLENS_API_TOKEN as an encrypted GitHub Actions secret and Render environment variable. The checker fails immediately if credentials or job statuses are invalid. It polls while jobs are pending, running or retrying and fails when attempts are exhausted or the wait budget expires. Keep the workflow enabled in GitHub Actions; a disabled workflow cannot wake a sleeping service.

### Public website security settings

The Blueprint sets APP_DEBUG=false, SESSION_SECURE_COOKIE=true and SESSION_ENCRYPT=true for HTTPS deployment. All /api/* routes reject anonymous access. An empty PESOLENS_API_TOKEN disables the integration API while public pages, CSVs and session/CSRF-protected tools continue to work. Configure a token only when trusted server integrations need it. Never place it in browser or Android configuration. Rotate it on the server and trusted runners together, then refresh cached application configuration or redeploy.

The deployment smoke script checks anonymous API rejection, rejects tool POSTs without CSRF, then uses a website session to verify Ask, salary estimates, location mapping, exports, pages and assets. It needs no private API credential. Health checks and deployed revision verification remain available. Apply and verify the application release before relying on these restrictions in production.

Free Render services can sleep and scheduled starts may be late. Neither workflow configuration nor a successful refresh guarantees upstream source availability. Check source publication dates and retrieval times.

## Manual operation and recovery

Run local Artisan refresh commands against the configured database. Use a hosted environment only when intending to update production. scripts/refresh_hosted.sh supports explicit operator runs and snapshot exports. scripts/deploy_render.py requests the configured Render hook from the verification workflow after successful tests. Brand images are bundled with releases.

To release reviewed changes, push the commit to GitHub main. Render deploys the GitHub main commit after its configured checks. Verify /healthz against that commit after the build. Local backups remain available through the configured local-backup remote.

The Render service is configured to use GitHub main. Keep one source scheduler and avoid adding a second repository deployment path.

See [crawler operations](docs/CRAWLING.md) for source request budgets and [Android delivery](docs/ANDROID.md) for signed builds.
