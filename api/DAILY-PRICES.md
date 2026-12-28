# CostBD daily merchant price checks

The Laravel job checks direct merchant URLs on external offers during 02:00–02:59 Asia/Dhaka. It runs in short batches, with no browser or open admin session required. It does not register a public endpoint. Installing files alone on shared hosting does not start a cron job.

## Shared hosting

Back up your database and code first. For a new deployment use the API project directory containing artisan in the updated full source. For an existing price updater follow STOCK-SYNC.md instead. Keep your existing .env and web routes. PHP CLI needs cURL, DOM, working TLS certificates, public IPv4 DNS resolution, direct outbound HTTPS and a persistent Laravel cache that supports locks. Use the PHP version from your working CostBD API. All commands below run in that directory.

1. Create the check table using only this migration.

    php artisan migrate --path=database/migrations/2026_12_28_000300_create_costbd_price_checks.php --force

2. Test without writing. Use your own CostBD offers.id value for a single item.

    php artisan costbd:refresh-prices --limit=5
    php artisan costbd:refresh-prices --offer=1

3. Choose exactly one scheduling method.

   **Direct cron for the Laravel-only patch.** Create one job running every minute. Replace /absolute/path/to/api and php with the actual Laravel directory and CLI PHP executable. The command checks the Dhaka clock internally even if the server uses UTC. No edit to routes/console.php is needed for this option. Where the hosting panel has separate time fields use * in all five and paste just the command after them. If your host only allows five-minute intervals, fewer checks can fit.

    * * * * * cd /absolute/path/to/api && php artisan costbd:refresh-prices --scheduled >> storage/logs/daily-prices.log 2>&1

   **Existing Laravel scheduler.** In the small patch only, append the following PHP line once to routes/console.php. The full project already contains it.

    require __DIR__.'/daily_prices.php';

   Keep one Laravel scheduler cron entry. If schedule:run already runs every minute, no new cron entry is needed.

    * * * * * cd /absolute/path/to/api && php artisan schedule:run >> storage/logs/scheduler.log 2>&1

   Verify this option with php artisan schedule:list --timezone=Asia/Dhaka. It should show * 2 * * * for costbd:refresh-prices --scheduled. Do not enable both methods. Rotate log files on your host. The time window is checked inside the command as well.

## Docker full source

The included API entrypoint starts schedule:work after the existing migration step. The full release preserves the URL resolver page, command and React code. Review pending migrations and back up first, then run from the project root.

    docker compose up -d --build --no-deps api
    docker compose exec api php artisan schedule:list --timezone=Asia/Dhaka
    docker compose exec api php artisan costbd:refresh-prices --limit=5

Do not add another cron if the Docker scheduler is running.

## Results and troubleshooting

    php artisan costbd:refresh-prices --report

After 03:00 check the status counts and Remaining since 02:00 Dhaka. Unchecked rows are eligible the next night, with never-attempted and oldest checks first. The daily job stops at 03:00. A slow or very large catalog can exceed that window. The report includes failures. HTTP 403, 429, 503 and legacy host_paused records stay eligible for rechecking after the pause. Successful observations use changed, unchanged, out_of_stock, upcoming or restocked. For updates to an existing installation see STOCK-SYNC.md. The latest result for each offer is in costbd_price_checks. Check timestamps are UTC. For phpMyAdmin use this read-only query to see the latest failures and flagged prices.

    SELECT c.offer_id, s.name AS store, c.status,
           c.old_minor / 100 AS old_bdt, c.found_minor / 100 AS found_bdt,
           c.checked_at AS checked_utc, o.url
    FROM costbd_price_checks c
    JOIN offers o ON o.id = c.offer_id
    JOIN stores s ON s.id = o.store_id
    WHERE c.status NOT IN ('changed', 'unchanged', 'out_of_stock', 'upcoming', 'restocked')
    ORDER BY c.checked_at DESC LIMIT 100;

For a manual write or retry, check the preview first, then run the corresponding command with --apply. A manual --limit=N processes the first N external offers, with a maximum of 500. Manual checks are not restricted to the nightly window.

    php artisan costbd:refresh-prices --offer=1 --apply

## Pricing rules and limits

- Every external offer with a nonempty URL is considered, including disabled listings. Direct and vendor checkout offers are excluded. The job never enables an offer or changes affiliate flags, shipping, regular/list price or product details.
- Store domains must match stores.host, allowing www. Only HTTPS URLs with a public IPv4 address are contacted. Redirects are skipped. Convert price.bd links first with the existing URL resolver. Use direct, variant-specific product pages. Generic pages can report a default variant even if the product has other configurations.
- The parser reads a single BDT amount from product Offer JSON-LD, itemprop price metadata or product price meta tags. It does not execute JavaScript or guess prices from raw text. Review templates without supported data or with conflicting prices individually. Changes over 50% are flagged for review, leaving the existing price intact.
- The job uses up to six separate store domains in parallel with one request per domain per batch, a 1.1 second pause between fetch batches, a 10 second transfer timeout and a 4 MiB page limit. A 403, 429 or 503 pauses that domain. Deferred offers remain pending. See HOST-PAUSE.md for delays and reporting. Use merchant-approved feeds when available and observe store terms.
- Successful prices use CostBD's existing PriceWriter to record price history and refresh fresh_until according to stores.fresh_minutes. A store with a freshness window shorter than a day can disappear from the public comparison before the next check. Failed or ambiguous pages retain the old price without extending freshness. Confirmed out-of-stock observations set in_stock to 0 while preserving the last price. Upcoming items can record a validated listing price while unavailable. See FUSION-TECH.md. Restocking requires explicit availability and a validated BDT price. See STOCK-SYNC.md.
- To stop scheduled updates, remove the direct cron entry or the daily_prices.php registration for the scheduler option. Restart schedule:work if applicable. Removing the schedule does not reverse past prices.

## Validation

Development only, with the bundled SQLite test configuration

    php vendor/bin/phpunit --filter DailyMerchantPricesTest
