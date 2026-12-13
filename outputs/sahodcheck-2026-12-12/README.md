# SahodCheck research data package

Compiled December 12, 2026 (Asia/Manila).

## Files

- SahodCheck_PH_Regional_Data.xlsx: nine-sheet workbook covering all 18 current regions.
- SAHODCHECK_SYSTEM_ARCHITECTURE_PROMPT.md: complete prompt for a coding AI.
- CSVs: machine-readable historical wage summary, category/tranche rates, CPI, food/poverty thresholds, rice prices, regional coverage, and PDF catalog.
- dataset.json: combined source-preserving records.
- sources/: four downloaded NWPC PDFs, extracted text, regional HTML/text, PSA metadata, query bodies, and responses.
- source_manifest.json: SHA-256 checksums for source snapshots.
- verification_report.json: data, formula, export, and limitation checks.
- scripts/: research extraction and compilation scripts. Run with Python and pypdf, python-dateutil, pandas as needed; the original scripts assume the project root as their location. Change ROOT in research_sources.py or place the scripts in your project root before replay.

## Coverage limits

The 566 historical wage rows are NON-AGRICULTURE summary ranges, not a complete normalized worker-category or agricultural history. Four date/status records remain unresolved and are preserved for review. Current data includes 49 category/tranche records; CALABARZON retains a locality range. NIR uses separately documented Region VI and VII coverage. The catalog contains 619 PDF links, including rules/advisories, not 619 distinct orders; those catalog documents have not all been downloaded.

PSA poverty/food observations included here are for 2018, 2021, and 2023. A newer 2025 official report was discovered but retrieval returned HTTP 403; its tables are not included. CPI and rice series run from January 2018 through November 2026 with unavailable source observations retained as blanks and original symbols. Rice includes only two specifications; this is not a complete food basket.

Future tranches are excluded from the December 12, 2026 summary and retained on Rates. The workbook contains source links. This is a research seed with explicit gaps; original orders and reviewed geographic/category mappings are required before publishing exact worker-specific legal-rate answers.

A runnable Laravel research starter is included under apps/laravel in the ZIP. Run composer install, composer setup, then php artisan serve from that directory. See its README for requirements and limits. Weekly Python scraping and Groq/xAI extraction adapters are implemented. Statistics refresh automatically; wage changes remain pending review. Mobile, full historical category matching and production wage publication remain planned.
