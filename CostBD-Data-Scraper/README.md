# CostBD Data Scraper
Independent catalog collection and staging service for CostBD. Python + Scrapy + FastAPI + SQLite + Docker; dashboard requires no frontend build.

## Start on your Mac mini M4
Install Docker Desktop, then extract the archive and open its root:
```sh
cd CostBD-Data-Scraper
cp .env.example .env
# Edit .env, set ADMIN_PASSWORD to a unique strong password.
# Optional: set LARAVEL_URL and LARAVEL_TOKEN after installing the receiver.
docker compose up --build -d
docker compose logs -f web worker
```
Open http://localhost:8000 in your browser, enter the ADMIN_USER and ADMIN_PASSWORD from .env.
The dashboard is only bound to the loopback address by default. For remote use, use an SSH tunnel or authenticated TLS reverse proxy; do not expose plain HTTP publicly. Never put credentials into source configurations. Stop with `docker compose down` (keeps data); **do not add -v unless deleting all data intentionally**.

### Quick offline demo
1. Data sources → Add source → Local licensed file.
2. Name it "Synthetic demo". Paste the config from `examples/local-source.json` (the inner config object), enable, and save. This file is synthetic, so permission is documented.
3. Click Import on the source and choose `examples/products.json`.
4. Expect 2 master products, 3 offers, and 1 pending match. Review the unresolved record and select an existing product or choose Create separate.
5. Export CSV or JSON from the overview. No live websites are contacted.

The examples use fictional data; no licensed third-party product catalog is bundled.

## Source authorization and configuration
Only use retailers, merchant feeds, or local files you have permission to collect and reuse. An enabled source requires permission_confirmed=true, a permission_reference (e.g. data-sharing agreement identifier) and a terms_reference describing when/how terms were reviewed. A disabled HTML/JSON/CSV source can be saved as a draft. The operator is responsible for verifying permission; the application cannot authenticate licensing documents.
Never set these flags for a restricted source without authorization. There is no Price.bd connector or attempt to bypass restrictions. Configure each retailer separately using its permitted URLs and CSS/field mappings. Use a distinct stable store name and source name.

- **HTML**: configure product_selector, fields (Scrapy CSS selectors such as `.price::text` or `a::attr(href)`), variant_fields, follow_selectors (links for listing pagination/detail pages), defaults, start_urls and exact allowed domains. For single product detail pages set detail_page=true to default URL to the response URL.
- **JSON feed**: set kind=json, records_path (dot-separated object path for a list; leave empty for a top-level array), and fields mapping normalized field names to feed keys. variant_fields maps variant keys to feed keys. Omit fields to consume normalized JSON directly.
- **CSV feed**: kind=csv, headers map using fields as for JSON. UTF-8, comma-separated.
- **Local import**: kind=local; upload licensed normalized CSV or JSON through the dashboard. A CSV variant field should be a JSON object string (CSV-quoted). The UI chunks records into batches of 500, maximum 20 MB per file; split larger files.
- Exact allowed domains are required; redirect targets are not followed. Set delay to at least the permission/terms/robots crawl-delay (minimum 2 seconds); a declared larger robots crawl-delay blocks the crawl until the operator raises the configured delay. Crawl jobs have one concurrent request, AutoThrottle, a page cap and a one-hour cap. Robots rules apply to HTTP feeds too. Unavailable or non-success robots responses other than 404/410 block access; no CAPTCHA/login/proxy bypass.
- Schedules are in minutes, 0 for manual, minimum 60 for automatic. Pending duplicate jobs are suppressed. Disabling a source prevents newly launched jobs, but does not cancel an active subprocess. Current job logs are shown after completion, not streamed.

### Normalized fields
Required: name, store, url, price. Recommended: stable external_id, brand, model, GTIN (valid checksum), variant object (e.g. storage and color), category, currency (default BDT), availability, image_url (authorized URL only). Price is stored as four-decimal text, never floating point, and URL images are not fetched. All offers must carry their retailer product URL. A source ID + external ID identifies an offer. Do not change IDs between refreshes. If no ID is supplied, the product URL becomes its ID.
Matching uses a valid GTIN + variant or normalized brand/model + explicit variant. It never automatically matches by name alone. Missing identifiers and changed offer identities enter the review queue. Confirm matching against product IDs or create separate products. A manual match is retained for subsequent observations with unchanged identity. A matching key is not proof of equivalence: configure complete variant identifiers and audit results. The algorithm intentionally will not infer that a GTIN record and a model-only record are the same; resolve these manually where appropriate.
Price history adds a record only when an offer is first seen or its price/currency changes. Absent offers are not automatically marked out of stock (a partial crawl may omit them). No fuzzy merge, image downloading, JS browser rendering, direct scraping of authenticated feeds, or independent inventory verification is implemented.

## Local development (no Docker)
```sh
python3 -m venv .venv
source .venv/bin/activate
pip install -r requirements.txt
export ADMIN_USER=admin ADMIN_PASSWORD='your-unique-password'
# Same env in both terminals; defaults to data/scraper.sqlite3
uvicorn app.api:app --host 127.0.0.1 --port 8000
# separate terminal, same working directory and environment:
python -m app.worker
```
Run tests: `python -m unittest discover -s tests -v`. No external sites are required.
For backup, stop both services and copy the SQLite volume or use the SQLite online backup API. Keep secrets out of backups shared with others. One worker per database is supported; do not scale worker replicas. The app uses SQLite WAL and transactions; for high throughput, move to PostgreSQL and a durable queue.

## Laravel integration
See [laravel/README.md](laravel/README.md). The supplied importer stages rows in a new table and does not assume your existing catalog schema; deploy it only after reviewing on a development environment. The dashboard Sync button sends 100-row batches, with Bearer token and acknowledgment count. Re-running sends the current full catalog; staged identity is unique and upserted. If a batch fails, previously accepted batches remain imported; retry is safe. No deletion propagation or live catalog promotion is included. For integration into your actual CostBD product, store, offer and variant tables, provide the latest Laravel source ZIP with migrations and models (and optionally React admin source). Do not provide production credentials.

## Project map
- app/api.py: authenticated dashboard API, exports and review actions
- app/crawler.py: Scrapy crawler and authorization middleware
- app/catalog.py: normalization, matching, offer upsert and history
- app/worker.py: SQLite background job polling, schedules and subprocess isolation
- app/sync.py: Laravel batch delivery
- app/static/: responsive dashboard
- examples/: synthetic offline demo and disabled source template
- laravel/: isolated receiver for staging
- tests/: automated local tests
- docs/SPRINTS.md: Agile scope and acceptance checklist

## Operational notes
The source operator is trusted; do not allow anonymous source configuration. Outbound checks enforce HTTP(S), exact domain allowlists and public DNS results, but do not replace deployment-level egress firewall controls (including DNS rebinding protection). The app is intended for a private administrator-controlled deployment. Terms and permission references are audit notes rather than legal verification. Use one source per stable feed/store context. SQLite database and job logs are local; back them up. Source data can change without notice and CSS mappings may need maintenance.

## v1.1 update
See [Deep HTML crawler and upgrade instructions](docs/DEEP-CRAWLER.md) for two-stage product discovery, JSON-LD and retailer offers, and preserving existing SQLite data.

## v1.2 update
See [Relational MySQL export](docs/MYSQL-EXPORT.md) for the ten-table schema, SQL download, staging import and upgrade steps.

## v1.2.1 update
MySQL export now uses plain readable UTF-8 SQL strings, with safe escaping and the same ten-table staging schema. No database migration or re-crawl is required. See [MySQL export](docs/MYSQL-EXPORT.md).

## v1.2.2 — Resilient crawling
Missing (404/410) pages and detail HTML without usable product offers are logged and skipped. Other recoverable request errors are counted; transient network/server errors use Scrapy's existing bounded retry policy. Access restrictions are respected; HTTP 429 stops the current crawl without retrying the rate-limited URL. Wait for the retailer's allowed retry window before running again. No permission, robots.txt, concurrency or crawl delay checks were removed.

The dashboard displays "Completed with warnings" for a crawl that saved records or pending reviews but encountered recoverable problems. A process crash or a run with no records is still reported as failed. Logs show imported, review, skipped, errors, restricted and stop reason counts, even when long logs are truncated. The page/time limits still apply; reaching the page limit can leave discovered URLs unprocessed. Set a sufficiently large authorized max_pages value when testing larger catalogs.

To upgrade, stop the existing project, copy updated files over it while preserving its folder name, .env and Docker data volume, and run docker compose up --build -d. Do not use docker compose down -v. No database schema change is required. Existing products, review records and MySQL plain SQL exports remain intact.

## v1.2.3 — Reset scraper data
Click **Reset data** in the dashboard header. Choose whether to keep data
sources (default) or delete sources too, then type RESET and confirm.
The action permanently deletes the local products, offers, price history,
match reviews and job history in one SQLite transaction. Source URLs,
selector configuration and permissions are kept by default; scheduled
sources switch to manual runs to prevent automatic repopulation.
No Laravel records, remote databases, previously downloaded files or .env
settings are changed. Export or back up the local database before resetting.
The reset endpoint requires administrator authentication and the action
header. It refuses reset when a crawl/sync is queued or running or a local
import/review API request is active. Finish any local batch imports in all
browser tabs first. The supplied single-web-process deployment is supported.
There is no database migration. Upgrade in the same project directory and
preserve the existing Docker volume and .env; never use down -v to upgrade.

## v1.2.4 — Source-wise data export
Open Data sources, find the desired registered source, and click its **Export**
button next to Edit and Run/Import. Select CSV, JSON or MySQL. Only accepted
offers linked to that source ID are included. The SQL snapshot also contains
the selected source, related master products, brands, categories, stores,
variants, specifications and price history; unrelated offers are excluded.
Shared master product metadata reflects the current deduplicated catalog.
Pending reviews, crawler logs and source credentials are not exported.
The existing Overview exports still export all sources. Each SQL snapshot
must be imported into its own empty staging database; separate snapshots
may reuse IDs and create the same table names. No database migration is
needed. Existing reset and crawl error handling remain unchanged.
