# Clean CSV URLs
Back up the database and site files together. This patch is based on CostBD-Prices. Merge local changes, pause imports and edits and test on staging first.
From public_html/api run php artisan down. Extract the Laravel patch there. Then run

    php artisan migrate --path=database/migrations/2026_12_27_000290_csv_import_keys.php --force
    php artisan optimize:clear

Extract the frontend in public_html including .htaccess and social.php. Keep the existing api folder and uploads. Run php artisan up from public_html/api and clear the CDN cache. Check a previous product URL, a secondary variant, the sitemap, and a repeat CSV preview.

The migration creates csv_import_keys, converts slugs ending in -csv- plus 20 hex digits when paired with a generated SKU, and converts CSV- plus 64 hex digit SKUs. Check for manually assigned values in these formats before running. The conversion reuses product and variant IDs. Existing links use these keys as aliases. Keep this table in backups. Use the new SKUs for future integrations. A name collision gets a numeric suffix. The default variant uses the bare slug and additional variants retain a readable SKU query.
If reverting after production edits, reconcile changes before restoring a matching backup of the code and database. Do not drop the mapping table alone.
