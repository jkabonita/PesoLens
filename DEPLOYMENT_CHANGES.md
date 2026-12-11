Deployment record — December 12, 2026 (Asia/Singapore)

Live application: https://pesolens-neon-render.onrender.com

Infrastructure and configuration changes:

- Linked the existing Neon project tiny-moon-46309142 in org-orange-sun-54648310; retained its production branch br-mute-lake-bism08cr, Singapore region, database and owner role.
- Installed the Neon CLI and Neon agent plugin/MCP configuration during setup. The requested published Neon skill matches the installed skill. Existing local Laravel configuration and SQLite database were preserved.
- Added neon.ts, package.json and package-lock.json for the Neon configuration packages. neon.ts retains existing Realtime and the private uploads bucket.
- Added .neon, node_modules and local environment exclusions to .gitignore. Database URLs and deployment keys are stored in ignored local environment files and encrypted service/repository settings.
- Created the isolated Neon render-validation branch br-hidden-pond-bihemwj5, expiring December 15, 2026 at 00:00 UTC, and tested migrations and repeated initialization there before production.
- Rotated the production and validation database owner passwords during setup and updated their local deployment environment files. No credentials were committed.
- Created one free Singapore Render Docker web service, pesolens-neon-render, ID srv-dce7ri4s728c73900600, through Render MCP.
- Adopted that existing service into Blueprint exs-dce7u3mgekts73atp8v0 through Render MCP. render.yaml declares the free plan, main branch, Docker paths and /healthz readiness check. The adoption retained existing environment variables.
- Renewed the existing Render MCP OAuth session when its access token expired, preserving unrelated credentials and configuration.
- Added encrypted GitHub repository secrets APP_KEY, DATABASE_URL and DATABASE_URL_UNPOOLED, and repository variable DEPLOYMENT_URL. RENDER_DEPLOY_HOOK_URL must be added by the account owner because Render MCP does not expose deploy hooks and browser settings access was blocked by URL permissions.

Repository changes:

| Files | Result |
| --- | --- |
| Dockerfile, .dockerignore, .gitattributes, deploy/start.sh, deploy/nginx.conf.template, deploy/supervisord.conf | Package PHP 8.4, native Python 3.13, normal locked Python dependencies, nginx and PostgreSQL drivers. Exclude private/runtime files. Initialize safely before opening the listening port. |
| apps/laravel/config/database.php | Use pooled DATABASE_URL for traffic, direct DATABASE_URL_UNPOOLED for migrations, and PDO preparation compatible with the pooler. |
| apps/laravel/bootstrap/app.php | Honor Render HTTPS proxy headers when TRUST_PROXIES is enabled. |
| apps/laravel/config/sahodcheck.php, apps/laravel/routes/web.php | Add database/dataset readiness and deployed Git revision reporting at /healthz. |
| apps/laravel/routes/api.php | Give each API endpoint a separate rate-limit bucket, so calculators and data reads do not exhaust location limits. |
| InitializeHosted.php | Add pesolens:initialize: direct migrations under an advisory lock, followed by imports only for empty hosted datasets. No live resets. |
| ImportExplorer.php, ImportMoneySnapshot.php | Batch imports to reduce network round trips while retaining idempotence and existing verified money records. |
| RefreshSources.php, RefreshMoney.php | Batch validated public observations; retain failed-source values; allow retry after failed wage runs. Wage candidates remain unpublished. |
| RefreshBrandmarks.php, scripts/refresh_brandmarks.py | Export institution records from Laravel's configured database and pass them to Python, removing hosted dependence on local SQLite. Keep the seven-day image cache and verified local assets. |
| 2026_12_12_000005_expand_money_headlines.php | Widen stored headlines to text so PostgreSQL accepts the parser's supported headline lengths. |
| ExportPublicSnapshots.php | Add pesolens:export for published public research/money JSON and CSVs. Exclude private data and pending wage candidates. |
| apps/laravel/phpunit.xml, apps/laravel/tests/TestCase.php | Force testing variables in all PHP environment sources before bootstrap, bypass cached production config, and refuse database tests outside SQLite :memory:. Verified while hosted connection variables were present. |
| .github/workflows/verify.yml | Laravel/Python tests, full Docker build and PostgreSQL 18 container smoke tests on the deployment branch and main. |
| .github/workflows/refresh-data.yml, scripts/refresh_hosted.sh | Scheduled/manual source refresh, Neon updates, cached source requests, allowlisted public exports, data branches, validation, tests and automatic merge into main. |
| .github/workflows/deploy-render.yml, scripts/deploy_render.py | Direct Render deploy-hook trigger for main pushes; the refresh workflow also invokes it because Actions-generated pushes do not recursively trigger workflows. |
| scripts/smoke_deployment.py | Check 11 pages, APIs, salary calculation, location mapping/fallback, invalid input, CSVs, visible assets, private-file protection and PostgreSQL readiness. Wait for the expected deployed commit after merges. |
| scripts/validate_public_data.py | Validate public snapshot fields, wage ranges, attribution and all 73 institution image hashes. |
| research.json, money-data.json, PesoLens_Money_Data.csv, PesoLens_Regional_Data.csv | Export the successfully refreshed production public data back into version control on a separate data-update branch. |
| DEPLOYMENT.md, DEPLOYMENT_CHANGES.md | Record setup, schedules, required secrets, deployment behavior, validation and remaining account requirements. |

Validation completed:

- 35 Laravel tests (201 assertions) and 25 Python tests passed. The affected refresh tests also passed after batching changes.
- Migrations and initialization passed repeatedly against the Neon validation branch without replacing populated datasets.
- Render built the complete Linux production image and served all 11 pages, the APIs, calculators, exports and 73 visible assets successfully against production Neon.
- Ran the full production refresh manually using the same Laravel/Python commands configured in Actions: 7,812 statistical observations with no source failures, 995 weekly money records with four source issues, 31 FX records with no source issues, and 172 news records with three source issues.
- The image refresh correctly attempted zero sites because all 73 existing verified assets were within their cache period. Public exports passed validation with 1,182 records and 73 image hashes.
- Failed or restricted publisher, Senate, Maya and Pag-IBIG sources retain verified data and display their actual source status. No unavailable observation was invented.

Account requirements still blocking automated execution:

- GitHub rejected the verification and manual all-sources refresh jobs before starting a runner: "The job was not started because your account is locked due to a billing issue." Clear this account lock before rerunning Actions.
- Save the Render service Deploy Hook URL as the encrypted repository secret RENDER_DEPLOY_HOOK_URL. Automatic Render redeployment from GitHub pushes did not fire during verification, so Actions uses an explicit hook and checks the deployed revision.
- GitHub Actions scheduling, an Actions-executed merge and hook-triggered deployment cannot be claimed as verified until those requirements are resolved. The live deployment and manual production refresh are independently verified.

Code was developed on codex/neon-render-deploy and merged into main. Production data exports use a separate codex/data-refresh branch before merging. No paid Render cron, background worker or Render database was created. Previously cancelled Wasmer resources remain removed.
