# CostBD store pauses and retries

The earlier updater saved host_paused for a skipped URL when a previous request to that domain returned HTTP 403, 429 or 503. The affected rows are not evidence of an inventory problem. A NULL found_minor means that no new amount was collected.

## Install on an existing Daily Prices project

1. Back up your existing Laravel files. Extract the small patch into the directory containing artisan between runs. Replace the four PHP application files together. The patch includes the stock sync changes. Keep your existing .env, database, routes and cron. The tests are optional on production.
2. No migration is needed if costbd_price_checks already exists. Use a persistent Laravel cache such as the project's database cache. Keep existing pause entries intact. Old one-hour flags expire naturally.
3. Keep the existing --scheduled job and the 02:00–02:59 Asia/Dhaka window. A UTC cron panel uses * 20 * * *. Do not run overlapping copies.
4. To inspect active pauses, from the Laravel directory run

    /opt/alt/php84/usr/bin/php artisan costbd:refresh-prices --report

For a Hostinger Custom command, keep the absolute path to your existing artisan file. Use --report in place of --scheduled on a separate temporary job and remove that temporary entry after checking View Output. The scheduled job should stay installed.

## What to expect

- An actual 403, 429 or 503 is stored on the offer that received it. Other offers for the same domain remain pending. Their last check, price, stock and price history stay untouched. Other stores can still run.
- A 429 or 503 pauses the domain for at least 5 minutes on the first response, 10 minutes on the second and 60 minutes from the third within the rolling strike period. A longer Retry-After in seconds or HTTP date takes precedence. An HTTP 403 pauses the domain for at least one hour. For repeated 403 responses, contact the retailer for authorized access or use its feed. Do not clear the cache to force more requests.
- Next eligible in the report is a Dhaka timestamp. It is the earliest permissible check. Automatic work still occurs only during the nightly window. After that window the next run picks up outstanding offers. Actual completion depends on store availability and catalog size.
- Old host_paused rows are eligible for another check. They keep their original status until a real check replaces it. The earlier release stored only a boolean in the pause cache, so the exact reason may be unavailable. New pauses include the status, triggering offer ID and expiry. The Laravel log also records the event.
- After expiry, preview an offer without modifying it. Add --apply only if you want to save the current result.

    /opt/alt/php84/usr/bin/php artisan costbd:refresh-prices --offer=2079
    /opt/alt/php84/usr/bin/php artisan costbd:refresh-prices --offer=2079 --apply

## Diagnose the screenshot in phpMyAdmin

Use these read-only queries. The second shows possible triggers for the same stores within the hour before each skipped check. Each offer retains its latest result only. Prior results may already have been replaced or a preview might have caused the pause without writing a row.

    SELECT o.id, s.host, c.status, c.checked_at, o.in_stock, o.price_minor
    FROM offers o JOIN stores s ON s.id = o.store_id
    LEFT JOIN costbd_price_checks c ON c.offer_id = o.id
    WHERE o.id IN (2079, 2080);

    SELECT a.id AS skipped_offer, s.host, e.offer_id AS possible_trigger,
           e.status, e.checked_at AS triggered_utc
    FROM offers a JOIN stores s ON s.id = a.store_id
    JOIN costbd_price_checks p ON p.offer_id = a.id
    JOIN offers b ON b.store_id = a.store_id
    JOIN costbd_price_checks e ON e.offer_id = b.id
    WHERE a.id IN (2079, 2080) AND p.status = 'host_paused'
      AND e.status IN ('http_403','http_429','http_503')
      AND e.checked_at BETWEEN DATE_SUB(p.checked_at, INTERVAL 1 HOUR) AND p.checked_at
    ORDER BY e.checked_at DESC LIMIT 20;

Development tests use the isolated SQLite configuration. Run php vendor/bin/phpunit --filter MerchantPauseTest to check retry behavior.
