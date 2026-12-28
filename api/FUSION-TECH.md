# CostBD Fusion Tech price update

## Install on the existing Laravel daily price updater

Back up the affected files. Between refresh runs, merge the patch's app folder into public_html/api/app, next to public_html/api/artisan. Replace the four included PHP files together. They include the preceding stock sync and host pause fixes. The tests and Markdown files are optional on the server. Keep the existing .env, database and scheduled cron. No migration or Composer change is needed for an updater with costbd_price_checks already installed.

## Check one offer

Run the following command once via SSH or Hostinger's Custom command. If you create a temporary cron job to use Run now, remove that temporary job after checking View Output. Keep the regular scheduled job. Remove --apply for a read-only preview of the offer.

    /opt/alt/php84/usr/bin/php /home/u228544066/domains/costbd.com/public_html/api/artisan costbd:refresh-prices --offer=2052 --apply

For a local replay of the captured page with the original offer price and stock, the result was

    #2052 upcoming | BDT 18300.00 -> 18300.00 | in_stock 1 -> 0

The live output depends on the current listing. You can confirm the latest stored result in phpMyAdmin with this read-only query.

    SELECT o.id, o.price_minor, o.price_minor / 100 AS price_bdt,
           o.in_stock, o.enabled, c.status, c.old_minor, c.found_minor, c.checked_at
    FROM offers AS o
    LEFT JOIN costbd_price_checks AS c ON c.offer_id = o.id
    WHERE o.id = 2052;

## How upcoming listings work

Up Coming, Upcoming and Coming Soon mean the product is unavailable. Fusion Tech also publishes OutOfStock in JSON-LD. Both signals can coexist. An upcoming offer records its validated BDT listing price and sets in_stock to 0. The updater leaves enabled unchanged. If no price is published it retains the old amount and records a null found_minor. Ordinary sold-out pages retain their previous price. A later explicit in-stock status with a validated price can restore availability.

The parser ignores installments, crossed-out text and related-product text. Conflicting stock or price signals, invalid amounts, non-BDT prices and changes greater than 50% leave the offer unchanged. If the merchant host is paused, wait until its scheduled retry.
