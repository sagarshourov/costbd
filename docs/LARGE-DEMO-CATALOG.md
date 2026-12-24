# Large demo catalog
Run after normal migrations and seed, in local demo mode only:

    docker compose up -d --build
    docker compose exec api php artisan db:seed --class=LargeCatalogSeeder

Adds 50,000 fictional products, 1,000 fictional stores, 125,000 variants and 375,000 store price listings to the existing catalog. Existing seed records are retained. Deterministic keys allow reruns without duplicate rows; existing edits are not overwritten. Images are representative bundled photos, not exact model photos. Store hosts use reserved .example domains and no outbound URLs are provided. Prices expire after 30 days; reruns do not refresh existing prices. No vendor login accounts are created for these stores. Back up your database first. Do not use on production.
