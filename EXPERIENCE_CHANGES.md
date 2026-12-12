# PesoLens experience update — December 12, 2026

## Interface and navigation

- Rebuilt the shared portal layout with a persistent desktop sidebar, compact mobile navigation, breadcrumbs, source access and a consistent footer. The eight topic routes and existing calculators remain available.
- Added local SVG interface icons and a keyboard accessible topic search: Ctrl/Cmd+K, word filtering, arrow selection, Enter navigation, Escape dismissal, empty results and native modal focus handling.
- Rebuilt the overview around a labelled paycheck example, real database snapshots, four decision tools, economy indicators, source transparency and headlines from distinct publishers.
- Added shared forest, sage and lime styling, responsive cards and controls, readable tables, focus indicators, reduced motion support and immediate content visibility. All 11 pages were checked at a 390px CSS viewport without page-level overflow.
- Added bank and wallet quick picks, a reset control, section tracking, a sticky institution column for horizontal comparisons, and alphabetical fee rows. Existing customer type, category, directory, transfer planner, savings and pagination controls remain functional.
- Corrected the wages and source-health descriptions to explain the actual GitHub Actions → Neon → Render schedule, including possible runner delays. Restored a visible NWPC/PSA provenance label on wages.

Files: shared portal layout, overview, icon partial, experience CSS/JavaScript, bank section, MoneyData, wage provenance partial, dashboard schedule and source-health section.

## Sources

- Added the Department of Finance official RSS feed and Philippine News Agency public business listing to the shared publisher configuration and source library: 17 configured connections in total.
- Changed BusinessWorld from its general feed to its economy category feed to reduce unrelated stories.
- Direct production-parser checks returned 6 relevant DOF headlines, 11 PNA headlines and 30 BusinessWorld economy headlines. Counts are observations of the check, not permanent coverage promises.
- Existing headline-only, exact-host, publication-date and topic filtering safeguards remain active. No article bodies are republished.

Files: services/ingestion/news_sources.json and money/source-directory.blade.php.

## Institution identities

- Expanded the catalog from 73 to 88 verified local identity assets, consolidating exact aliases of the same institution.
- Added or consolidated BDO, UnionBank, Security Bank, PSBank, Netbank, UNO, City Savings, HSBC, MUFG, Philippine Business Bank, Cebuana Lhuillier Bank, China Bank Savings, OFBank, Standard Chartered, CTBC, DOF, PNA and Inquirer identities.
- Retrieved several marks from the rendered official page when the automated HTTP client was blocked. Each cached file retains its exact official source URL and content hash. No logo aggregator was used.
- Set dark backgrounds for reversed wordmarks so white lettering remains visible.
- Replaced a fully transparent Bank of Commerce HTTP response with the visible asset from its official rendered page.
- Tightened candidate selection so an anchor without an href cannot turn an unrelated product image into a bank logo. Fully transparent raster files are now rejected.
- Added regression tests for both failures and improved the temporary logo audit utility to show reversed marks on dark backgrounds.
- Official marks currently match 55 of 105 fee-disclosure identities and 59 of 457 directory identities. Remaining entries have labelled initials; absent marks are not invented or borrowed from another institution. Blocked or absent official assets remain a real coverage limit.

Files: refresh_brandmarks.py, review_brandmarks.py, test_brandmarks.py, brandmarks.json, brandmark-health.json and local institution assets. Temporary review HTML is removed before publication.

## Verification and publication

- Laravel: 35 tests, 201 assertions passed locally.
- Python: 27 tests passed, including the new identity regressions.
- Public data and all 88 image hashes validated.
- Local HTTP checks passed for all 11 pages, 99 referenced assets and the salary API.
- Browser checks covered desktop/mobile layouts, all mobile routes, search empty results and keyboard navigation, mobile navigation, bank quick picks, customer/category filters, reset, pagination and live salary recalculation.
- Work is published on codex/pesolens-experience, verified in the full Docker/PostgreSQL GitHub Actions job, then merged to main for Render deployment. Live revision and refresh outcomes are recorded after publication below.
