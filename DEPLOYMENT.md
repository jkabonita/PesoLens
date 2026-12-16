# Deployment and continuous integration

PesoLens runs as one Render Docker web service with Laravel, nginx and Python. Neon PostgreSQL holds published observations and shared job state. Render currently deploys GitLab main after its Python, Laravel and production-container checks pass. GitHub main stores the same release and provides code verification.

## GitHub workflows

Only application verification starts automatically on relevant main pushes or pull requests. Documentation-only changes do not start builds. Superseded runs for the same branch or pull request are canceled. Workflow tokens have read access, checkouts do not retain credentials, tests use isolated SQLite, and automatic jobs do not receive production database or crawler secrets.

| Workflow | Trigger | Maximum job time | Purpose |
| --- | --- | --- | --- |
| Verify application and deployment | Relevant main pushes, pull requests, or manual | 10 minutes | Python tests, public snapshot validation and Laravel tests |
| Optional production-container check | Manual verification with container_smoke enabled | 15 minutes | Docker startup, PostgreSQL and hosted worker dependency checks |
| Refresh public data and merge to main | Scheduled or manual | 60 minutes | Crawl sources, update Neon, validate and commit eligible public snapshots, then request and verify a Render deployment |
| Check hosted data freshness | Manual | 4 minutes | Read the public Render status endpoint, with at most 120 seconds of polling |
| Verify live Render deployment | Manual | 6 minutes | Check public pages, APIs, exports, assets and optional deployed commit |
| Verify Crawl4AI cloud integration | Manual | 5 minutes | One metered publisher check using the configured read key |
| Build Android application | Manual | 25 minutes | Build and lint APKs, with an explicit option to publish a signed release |

The scheduled GitHub refresh remains enabled. It writes validated observations to Neon; eligible snapshot modes commit exports to GitHub main and request a verified Render deployment. News, crypto, daily and context refreshes update Neon without committing snapshots. Render's hosted worker also processes due source jobs, while GitLab schedules check its progress. Keep database, crawler and deployment credentials in encrypted settings. The deployment-hook secret is used by the refresh workflow when a snapshot commit is produced. Manual Crawl4AI and Android signing jobs use their specific secrets only when invoked.

Android debug artifacts expire after seven days and signed artifacts after fourteen days. Publishing a GitHub Release requires selecting publish_release on a main-branch run and supplying the signing secrets.

Public repositories can have free standard Actions usage, but GitHub platform limits and acceptable-use rules still apply. Job limits, caching and narrower triggers reduce unnecessary usage. These changes cannot guarantee exemption from account restrictions or explain a prior suspension without GitHub's account notice. Review billing budgets and Actions usage in GitHub account settings when needed.

## Render configuration

The tracked render.yaml describes the existing service, its GitLab repository, main branch, Singapore region, free plan and /healthz check. Keep the older GitHub Blueprint paused while GitLab is the deployment source. A GitHub sync does not switch the service repository.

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

/api/v1/refresh-status reports pending, running, retrying, ok or failed for each mode. A failed crypto check gets one retry after five minutes in the same hourly slot. A successful mode can still include unavailable individual sources. /sources shows those results. Previously validated observations remain available during outages. Wage changes remain candidates for review.

GitLab schedules wake the existing service and verify job status through scripts/check_refresh.py. The first word of CI_PIPELINE_SCHEDULE_DESCRIPTION selects weekly, daily, fx, news or crypto. A daily check also waits for context and fuel. These jobs do not receive database credentials, scrape sources or commit exports. The CLI supports --mode and --wait for bounded manual checks. GitLab schedules can consume runner minutes and may be delayed.

Free Render services can sleep and scheduled starts may be late. Neither workflow configuration nor a successful refresh guarantees upstream source availability. Check source publication dates and retrieval times.

## Manual operation and recovery

Run local Artisan refresh commands against the configured database. Use a hosted environment only when intending to update production. scripts/refresh_hosted.sh supports explicit operator runs and snapshot exports. scripts/deploy_render.py remains a legacy manual deploy-hook utility and is not called by GitHub workflows. Brand images are bundled with releases.

To synchronize reviewed changes, push the same commit to GitHub main and GitLab main. Do not force-push either history. GitLab CI then gates Render's deployment. Verify /healthz against that commit after the build. If GitHub is unavailable, the GitLab-backed app and Render worker continue independently. Local backups remain available through the configured local-backup remote.

Switching production to GitHub later requires changing the Render repository deliberately, selecting its deployment checks and avoiding duplicate schedulers. Source freshness checks can stay on Render. This synchronization does not perform that migration.

See [crawler operations](docs/CRAWLING.md) for source request budgets and [Android delivery](docs/ANDROID.md) for signed builds.
