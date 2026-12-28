# Agile implementation — v1
| Sprint | Delivered scope | Acceptance |
|---|---|---|
| 1 Foundation | Docker compose, API and SQLite | Start API with unique password, durable volume |
| 2 Data sources | Authorization config, HTML selectors, JSON and CSV feed adapters, robots and throttling | Unauthorized source cannot enable; fixture extraction |
| 3 Catalog | Decimal prices, stable offers, product identity, review resolution and history | Duplicate fixture offers share one master product; variant separation; repeat import idempotent |
| 4 Operations | Jobs, periodic schedules, limits, dashboard, CSV and JSON | Queue jobs, inspect logs, export catalog |
| 5 Integration | HTTPS bearer-auth batch sender and Laravel staging migration/controller | Local API contract; deployment test required against actual Laravel application |
| 6 QA | Automated Python tests, JS syntax check, examples and operational docs | Local tests pass; Docker and PHP runtime verification remain pending if unavailable |
| 7 CostBD production promotion (next) | Map product/store/variant and offer IDs to CostBD's actual schema | Requires latest source code and dev/staging validation |

The implementation is delivered as one ZIP containing the completed standalone v1 scope, not as separate releases. No live retailer crawling was performed, and no production database was changed.

### v1.1 — Deep HTML extraction
- Listing discovery and independent product detail callbacks.
- JSON-LD master metadata and specifications; separate store offer extraction.
- Safe SQLite specification migration; exports and dashboard display.
- Disabled source template based on supplied HTML; offline validation only.

### v1.2 — MySQL relational export
- Ten related staging tables, consistent SQLite read snapshot, safe UTF-8 SQL encoding.
- Authenticated downloadable SQL in dashboard and CLI.
- Foreign-key relationships and normalized brand, store, category, variant and specification extraction.
- Five targeted export tests passed. Target server execution is pending.

## Maintenance sprint — v1.2.2 resilient crawl
- Skip and count missing pages and malformed detail data; continue with remaining queued URLs within configured limits.
- Retain accepted imports when later requests fail; clearly distinguish partial completion from total failure.
- Preserve the crawl authorization policy and stop a rate-limited run rather than retrying HTTP 429.
- Add tests for worker outcome, long log handling, missing pages and malformed individual records. Crawler tests require Scrapy.
