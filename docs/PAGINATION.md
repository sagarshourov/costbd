# CostBD pagination update

Extract into the existing project, retaining your local .env and Docker volumes. Rebuild both services with `docker compose up -d --build api web`. No new migration, reseeding or memory limit change is required.

GET /api/v1/home chooses at most four deals, then fills the remaining slots with distinct eligible products for a maximum of ten. The hero reuses product data. The normal catalog keeps its variant-based browsing.

GET /panel-api/dashboard defaults to an admin summary. Use tab=products&page=2&per_page=25&q=phone to load a list, or tab=editor&id=123 for one product. List sizes are 10, 25, 50 and 100. Product selections persist during paging and search within the Products tab. A bulk merge still requires a published master. The product editor loads store choices and the selected product's variants and prices. Vendor and customer dashboards retain their previous role scopes.

Matching uses MySQL 8 window functions. Duplicate groups are computed across the catalog before pagination. On large installations this query can still take time. Deals and coupons use 10 rows per page. Orders and financial lists use 25. The web proxy forwards the pagination and search parameters.

## Verification

Run from api with Composer dev dependencies and SQLite enabled.

    php -d memory_limit=256M vendor/bin/phpunit --filter PagingTest
    COSTBD_TEST_LARGE=1 php -d memory_limit=256M vendor/bin/phpunit --filter PagingTest

The large test seeds an isolated SQLite test database. The production MySQL environment needs a separate smoke test. From web run npm ci, npm run build and npm test.

## Compact admin update

Extract over the project containing the existing compose.yaml and .env. Keep MySQL running. Run sh rebuild-admin.sh in that folder. It builds the API and web images without cache and recreates only those two services. Existing normal API startup migrations still run. It then runs sh verify-admin.sh to check the summary against your own database, verify the frontend bundle and confirm signed-out requests reach the protected routes. To check again without rebuilding, run sh verify-admin.sh.

After a hard reload, the signed-in admin panel uses GET /panel-api/admin-summary for its overview and GET /panel-api/admin-records for pages and editors. The old dashboard URL remains compatible with older clients. If the new overview request still fails, capture the output of sh verify-admin.sh and the dashboard request status, without sharing cookies or passwords.

## Admin Products AJAX update

Run sh rebuild-admin.sh with MySQL already running and your original .env in place. The dedicated admin product list supersedes the earlier shared list URL in the React client.

Open the Products tab, then use the browser Network panel and filter by admin-products. Page 1 calls GET /panel-api/admin-products?page=1&per_page=25. Next calls page=2, Previous requests page=1 again. The API accepts 25, 50 or 100 and returns only products and meta. The total in meta is the SQL count. Search adds q and resets to page 1. The product form still uses admin-records with tab=editor.

With a 50,020-product SQLite test database, the React DOM test sent seven separate requests through Express and Laravel. The sequence was 25, 25, 25, 50, 50, 100 and 100 rows. Run php vendor/bin/phpunit --filter PagingTest from api for the backend regression tests.
