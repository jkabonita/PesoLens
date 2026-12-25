# PesoLens project overview

## Purpose

PesoLens is a public information dashboard for Philippine public finance and everyday money. It brings records that are usually spread across government agencies, banks, and publishers into a single place where readers can compare figures, understand their context, and follow links to the original source.

The goal is to make public financial information easier to use without hiding how a number was produced. A reader should be able to see what a figure measures, which date or period it covers, which region or budget stage applies, and where the underlying publication came from.

## Who it serves

PesoLens is designed for Philippine residents, workers, students, journalists, civic organizations, and researchers who want a practical way to explore public spending and household finance. It supports questions such as:

- How do selected sector allocations compare between the enacted national budget and an executive proposal?
- What minimum wage order applies in a region, and how might deductions affect take-home pay?
- What do recent inflation, employment, reserve, exchange-rate, or fuel observations show?
- What fees have banks and e-wallet providers disclosed for transfers?
- Which dated public source supports an answer?

## What the product provides

- **Public budgets:** dated records for selected budget stages and priority sectors, with amounts and shares connected to Department of Budget and Management publications.
- **Wages and household estimates:** regional minimum-wage references, basic-needs comparisons, and take-home pay estimates with their inputs and assumptions.
- **Economic context:** saved time series and source references for selected Philippine indicators, official exchange rates, fuel reports, financial news, and indicative crypto-market data.
- **Bank and transfer references:** institution directories and published transfer-fee disclosures, with product terms shown only where a source supports them.
- **Questions and exports:** English and Filipino question matching against saved observations, dated source cards, and CSV downloads for supported datasets.
- **Mobile access:** an Android WebView client that presents the shared web application and adds native navigation and permission controls.

Coverage is intentionally described as selected and source-backed. The app does not claim to contain every government record, bank product, fee, or news report.

## How a figure reaches the reader

1. Python collectors request registered public sources such as government releases, feeds, reports, spreadsheets, and PDFs.
2. Parsers normalize dates, units, categories, and source details. Validation rules reject malformed or unsupported values. HTML recovery services are bounded fallbacks for selected pages; they do not replace the source-specific parsers.
3. Validated observations are passed to Laravel, which imports them into the application database. Local setup uses SQLite. The hosted Render service uses Neon PostgreSQL so saved records persist across service restarts.
4. Laravel pages and APIs read the saved observations to render dashboards, comparisons, calculators, question answers, freshness information, and exports. The app can show the last saved record during a source outage and displays its date and check status.
5. GitHub workflows verify code and refresh selected public data. Render hosts the Laravel application and supervised refresh worker. The Android client loads the same hosted application.

```mermaid
flowchart LR
    Sources[Public agencies, banks, publishers] --> Collect[Python collectors and parsers]
    Collect --> Validate[Normalize and validate dated records]
    Validate --> Import[Laravel import]
    Import --> Store[(SQLite locally / Neon PostgreSQL hosted)]
    Store --> Web[Laravel pages, APIs and exports]
    Web --> Readers[Readers and Android client]
```

## Product principles

- **Keep evidence close to the figure.** Show source links, periods, units, and budget stages so readers can inspect the original record.
- **Keep missing data missing.** Do not fill unavailable values with guesses or present a forecast as a confirmed change.
- **Keep estimates explainable.** Label calculator assumptions and distinguish an estimate from an official rate or measured outcome.
- **Keep useful records during outages.** Retain validated observations and show when each source was last checked.
- **Keep AI optional and bounded.** Question matching uses saved records; optional summaries do not replace citations or numeric validation. Important figures should be checked against the linked publication.
- **Respect user choice.** PesoLens requests location automatically and falls back to a rate-limited IP estimate. A manual workplace selection or saved opt-out takes precedence.

## Boundaries and interpretation

PesoLens is an exploratory reference, not a complete official registry or personalized financial, legal, or investment advice. Agency publications can be revised, source checks can fail, and some providers restrict access. A successful source connection does not guarantee that every statement in a publication is correct. Wage proposals and other legal changes may require review before publication. Crypto values are indicative market observations, and official exchange references do not include retail spreads. Read each page's source, date, and notes before relying on a figure.

## Where to continue

- [README](../README.md): features, screenshots, local setup, usage, schedules, and verification.
- [Architecture guide](../ARCHITECTURE.md): routes, service boundaries, database, privacy, and technical contracts.
- [Deployment guide](../DEPLOYMENT.md): GitHub workflows, Render setup, hosted refreshes, and recovery.
- [Crawler operations](CRAWLING.md): source coverage, parsing, fallback limits, caches, and troubleshooting.
- [Android client](ANDROID.md): app behavior, security boundaries, and build steps.
- [Live dashboard](https://pesolens-neon-render.onrender.com) and [portfolio case study](https://jancee.vercel.app/projects/pesolens).
