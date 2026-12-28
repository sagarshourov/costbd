# CostBD Laravel staging receiver
This is an integration kit, not a complete Laravel installation. It has been written for modern Laravel applications and should be tested with your version.

1. Copy the migration into your Laravel `database/migrations` and controller into `app/Http/Controllers`.
2. Copy the route in `routes/scraper.php` into the existing `routes/api.php` (or require that file from api.php). Ensure your API routing is enabled. It should expose POST /api/scraper/products/bulk.
3. Add to the returned array in `config/services.php`:
```php
'costbd_scraper' => [
    'token' => env('COSTBD_SCRAPER_TOKEN'),
],
```
4. Generate a random secret (e.g. `openssl rand -hex 32`), set COSTBD_SCRAPER_TOKEN in the Laravel .env, then run:
```sh
php artisan migrate
php artisan config:clear
php artisan route:list --path=scraper
```
5. Set the scraper .env:
```dotenv
LARAVEL_URL=https://YOUR-COSTBD-HOST/api/scraper/products/bulk
LARAVEL_TOKEN=YOUR_GENERATED_SECRET
```
6. Restart both scraper services with `docker compose up -d --force-recreate`. Import demo data and click Sync.
7. Inspect the `scraper_staging_offers` table. The receiver is intentionally isolated. It verifies the token, validates up to 100 rows, upserts by source and external ID, and returns { "accepted": N }. The API never writes the real product tables. Use a single scraper database per receiver, because source IDs are local to that database. Keep its database if you reinstall.

## Production mapping needed
Review CostBD's actual schema and implement a separate approval/promotion transaction that maps staged master product IDs to existing products, creates store offers and variants, and records prices. Do not directly copy the scraper product_id into the production primary key. Store stable staging-to-production mappings and audit changes. The latest source ZIP (models, migrations, routes, relevant controllers) is required for this implementation. No actual production credentials are needed.
