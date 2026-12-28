# MySQL relational export (v1.2.1)

## Upgrade
Back up your existing project and SQLite database. From the existing project folder:
```sh
docker compose stop
```
Copy the updated project files over your existing project (keep its original folder name and .env; keep the existing Docker volume). Then:
```sh
docker compose up --build -d
```
Do not use `docker compose down -v`. This export does not change the SQLite schema from v1.1.

## Dashboard
Open http://localhost:8000 → Overview → Export MySQL (or Product catalog → MySQL).
The download is named costbd-mysql.sql. The existing CSV, JSON and Laravel synchronization are unchanged. The file contains a consistent SQLite read snapshot of the accepted catalog. Pending review rows, crawler jobs, source configurations, permissions and secrets are deliberately excluded.

## Readable SQL (v1.2.1)
Text is exported directly as UTF-8 quoted SQL strings, including Bangla,
instead of hexadecimal CONVERT expressions. For example:
    
    INSERT INTO scraper_brands (id, name) VALUES (1, 'Walton');

Apostrophes are doubled, backslashes and control characters are escaped, and
the dump temporarily sets the session SQL mode to permit those escapes. It
restores the prior SQL mode after the transaction. Do not remove the session
settings. Numeric values and NULL remain unquoted. Existing snapshots can
be exported again without re-crawling the catalog.

## Import on local MySQL or shared hosting
This is a snapshot, not an incremental sync or live MySQL database connector.
1. Create a **new empty** database, e.g. costbd_scraper_stage, with UTF-8/utf8mb4.
2. In phpMyAdmin select that new database, go to Import, choose costbd-mysql.sql and import as SQL.
3. Or use MySQL CLI (password is prompted, never embed credentials in a dump):
```sh
mysql -u YOUR_DATABASE_USER -p costbd_scraper_stage < costbd-mysql.sql
```
The file does not select/create a database or drop/replace existing tables. Table names are prefixed scraper_. Always select an empty staging database. A second import into the same database fails on table creation rather than silently overwriting. Do not pass --force. On a failed/partial import create another empty database and retry after fixing the error.
The SQL uses InnoDB, utf8mb4, JSON and DECIMAL columns and explicit foreign keys; target MySQL 8 or modern MariaDB. Data inserts are enclosed in a transaction; table creation is not transactional in MySQL. The SQL was generated and inspected locally, not executed against a MySQL server in this environment.

## Tables and relationships
| Table | Function |
|---|---|
| scraper_sources | Source ID/name/created date only |
| scraper_brands | Unique brand labels (case/whitespace normalization) |
| scraper_categories | Category tree; a hierarchy is extracted from a literal > separator, otherwise one category |
| scraper_stores | Unique store labels (case/whitespace normalization) |
| scraper_products | Existing verified product identity, brand and category FKs |
| scraper_product_variants | Explicit variant attributes stored as JSON; optional child row per existing scraper product |
| scraper_variant_attributes | Individual variant key/value rows |
| scraper_product_specifications | Individual specification name/value rows |
| scraper_offers | Product, optional variant, source and store FKs; URL, image, price, currency, stock and updated time |
| scraper_price_history | Offer FK and observed price over time |

Source, product, offer and history IDs are preserved from SQLite. Brand, category and store IDs are derived within each snapshot; they are not stable production IDs across snapshots. Product identity keys are preserved; variants already stored as separate master identities in SQLite remain separate (no speculative regrouping by model). Price comparisons must filter currency.

### Example offer query
```sql
SELECT p.name AS product, s.name AS store, o.price,
       o.currency, o.availability, o.retailer_url
FROM scraper_offers o
JOIN scraper_products p ON p.id = o.product_id
JOIN scraper_stores s ON s.id = o.store_id
WHERE o.currency = 'BDT'
ORDER BY p.id, o.price;
```

### CLI export (optional)
Inside an existing running scraper container:
```sh
docker compose exec web python -m app.mysql_export /tmp/costbd-mysql.sql
docker compose cp web:/tmp/costbd-mysql.sql ./costbd-mysql.sql
```
The CLI refuses to overwrite a preexisting filename. The dashboard creates a private temporary file, serves it and removes it after download.

## Integration
This is intentionally isolated from CostBD's real database schema. Direct production insertion requires your actual Laravel migrations, models, current matching rules and existing ID mappings. No live MySQL password is required to export. Use authorized product data only.

## Exporting a single source
From Data sources, click Export for the selected row, then choose MySQL.
The dump includes only offers and price history belonging to that source,
their related shared master records, and necessary dimension rows. You can
also export via `python -m app.mysql_export /tmp/source.sql --source-id 1`.
Each dump is a standalone snapshot, not a merge script; import into a
separate empty staging database.
