# CostBD 17.0 merchant URL resolver

The patch adds two Laravel classes and a test. It needs no migration, frontend build, API key or public route. Extract the patch into the Laravel directory containing artisan (public_html/api on shared hosting or api in the source). The full source already includes these files. Laravel discovers commands in app/Console/Commands.

## Run from the Laravel directory

Back up the database before applying. Preview sends real GET requests to price.bd, which may count as clicks. Preview leaves the database unchanged. Run only one batch at a time. Avoid saving console output in a public directory because merchant links can contain affiliate parameters.

    php artisan costbd:resolve-pricebd --limit=3
    php artisan costbd:resolve-pricebd --offer=1
    php artisan costbd:resolve-pricebd --offer=1 --apply
    php artisan costbd:resolve-pricebd --apply

The offer number is offers.id in your database. It is independent of the price.bd link number. If command discovery fails on a host with an authoritative Composer class map, run composer dump-autoload -o in the Laravel directory.

## Docker

The supplied compose file builds the API code into the image. From the project root rebuild the API after copying the files. The existing container startup also runs pending migrations. Check for unrelated pending changes first.

    docker compose up -d --build --no-deps api
    docker compose exec api php artisan costbd:resolve-pricebd --limit=3
    docker compose exec api php artisan costbd:resolve-pricebd --apply

## Batches

    php artisan costbd:resolve-pricebd --apply --limit=100
    php artisan costbd:resolve-pricebd --apply --limit=100 --after=250

Replace 250 with the last completed offer ID printed by the previous apply run. Start from the beginning when switching from preview to apply. A fresh run ignores converted URLs and retries unresolved ones. The command waits 1.1 seconds between candidates. It stops on a connection error, 401, 403, 429 or server error. Resume after service recovers. Completed writes remain committed.

## PHP usage in trusted server code

    $resolver = app(\App\Catalog\PriceBdResolver::class);
    $preview = $resolver->resolveOffer(1);
    $result = $resolver->resolveOffer(1, apply: true);

The result has status (preview, updated, skipped or paused) and message. Use Artisan for bulk work. Keep this operation restricted to administrators.

## What changes

Only offers.url on external offers is changed. The resolver requests https://price.bd/go/{numeric ID} and reads the first HTTP redirect. It accepts an HTTPS merchant host matching stores.host, ignoring a leading www. It keeps destination query parameters. It skips a bare homepage, unexpected hosts, invalid links, JavaScript redirects and multi-hop redirects through third parties. It does not visit or validate each merchant product page. Review samples before applying. If a store has price.bd or a placeholder as its host, verify and correct the merchant domain first.

Prices, approval fields, affiliate flags, stock and enabled status remain unchanged. Offers held for review on import still need approval. CostBD's public /go/{offer_id} links continue to work through the existing redirect controller. Review skipped records in Admin > Offers.

## Tests

    php vendor/bin/phpunit --filter ResolvePriceBdTest
