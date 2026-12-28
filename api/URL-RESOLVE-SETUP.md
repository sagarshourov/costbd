# CostBD browser URL resolver

Open https://api.costbd.com/url_resolve after installing on the Laravel API. The page uses CostBD's existing admin login and two-factor verification. Signing in at costbd.com may create a separate session. The storefront and public_html frontend need no changes.

## Install the small Laravel patch

1. Back up the database and existing API code. Extract the patch into the API project directory containing artisan, app and routes. The patch includes the resolver and command from the previous release with a shared query and an audit event for browser updates. It excludes routes/web.php to avoid overwriting your existing routes.
2. Append the line below once inside the PHP section of routes/web.php. Keep existing routes. If you have a catch-all route, place this line before it.

    require __DIR__.'/url_resolve.php';

3. If the host caches routes, run php artisan route:clear from the API project directory. If the server uses a Composer authoritative class map, refresh it with composer dump-autoload -o. Confirm with php artisan route:list --path=url_resolve if a terminal is available. The API domain should serve Laravel's public directory. Exclude /url_resolve and /panel-api/* from any CDN cache.
4. No new schema migration, React build, public web script or queue worker is needed. The application must already have CostBD's standard schema and working sessions, cache and writable storage/framework/views. Keep the API on HTTPS.

The full-source archive already registers the routes. Do not add the require line twice. To update an existing deployment, use only the small patch. Keep production .env, vendor, storage, uploads and any local customizations.

## Run

1. Sign in as an active administrator. If required, complete two-factor setup on the main admin panel first.
2. Select 3 offers and Preview links. The page shows the original and destination URLs when resolved. Preview does not change offers. Checking links issues actual GET requests to price.bd and may register clicks.
3. Select a batch size or All remaining offers. Click Update URLs and confirm. Leave the tab open. Each successful update commits independently, and the admin event records the offer ID.
4. Pause stops after the current lookup. To continue, keep the last completed offer ID in Start after offer ID. After reopening the page, start at 0 to retry skipped links. Updated merchant URLs are automatically excluded. A preview does not advance the start field.
5. The resolver checks the first redirect against stores.host, allowing a leading www. It does not visit merchant pages or follow tracking chains. Verify skipped offers individually, especially if the store's configured host is price.bd. It leaves prices, stock, affiliate and approval flags untouched. Review disabled offers in the admin panel.
6. Run only one batch at a time. The page displays the latest 100 results and waits between lookups. If rate limited, wait before continuing. For background processing use the CLI command in PRICEBD.md.

## Verify or remove

Run php vendor/bin/phpunit --filter UrlResolvePageTest in a development copy. To disable the browser page, remove the added require line from routes/web.php and clear cached routes. This leaves the CLI available. Restore original links from your database backup if necessary.
