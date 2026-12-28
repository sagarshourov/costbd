# CostBD stock sync update

For an existing Daily Prices installation, back up your PHP files and database and extract the small patch into the API directory containing artisan. Replace the three included PHP application files together between runs. The test file is optional on production. Keep the existing --scheduled cron command. No migration or frontend build is required if costbd_price_checks is already installed.

## Recheck one offer

The old not_in_stock check was a log entry and could include unrecognized availability labels. Never use those historical entries for a blanket stock update. The next nightly pass will check the URLs again. To recheck immediately, use these commands from the Laravel directory. The first previews the result. The second writes it.

    /opt/alt/php84/usr/bin/php artisan costbd:refresh-prices --offer=1914
    /opt/alt/php84/usr/bin/php artisan costbd:refresh-prices --offer=1914 --apply

For Hostinger Custom cron, use the absolute path to artisan from your existing job, replace --scheduled with --offer=1914 --apply, run it once and remove only that temporary job. Do not add --apply to the nightly command. A manual check during the overnight window counts as that offer's check.

## Verify with phpMyAdmin

    SELECT o.id, o.enabled, o.in_stock, o.price_minor, o.price_minor/100 AS price_bdt,
           c.status, c.found_minor, c.checked_at, o.observed_at
    FROM offers o
    LEFT JOIN costbd_price_checks c ON c.offer_id = o.id
    WHERE o.id = 1914;

- out_of_stock sets in_stock to 0, keeps price_minor, and writes a stock observation. The check has found_minor NULL because the page's price was not used. The storefront already filters out these offers.
- restocked sets in_stock to 1 when the merchant confirms availability and the selling price passes validation.
- changed and unchanged reflect the selling price. If availability is missing, stock is preserved.
- Unknown or conflicting availability, blocked requests, wrong product pages, rejected prices and concurrent edits do not change the offer. The job never changes enabled, delivery fees or affiliate flags.
- The command reads product-level schema.org JSON-LD, itemprop and product availability metadata. It cannot infer a particular variant from a page that reports only the default option. Use variant-specific URLs.

From the project directory in a development copy, run php vendor/bin/phpunit --filter DailyMerchantPricesTest.
