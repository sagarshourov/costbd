# Sprint 08.12.1 — Product search authorization hotfix

The PanelAccess middleware denied unlisted routes by default. Register product-search, merge-product and review-match as admin-only and match-request as vendor-only, matching controller authorization. Keep authentication, MFA, session version checks and throttling unchanged. Improve search error messages for 401, 403 and 429. Added Laravel feature regression test (requires installed Composer dependencies and test database driver). No schema changes.

Deploy: docker compose up -d --build; docker compose exec api php artisan optimize:clear. Hard refresh browser. Run regression in a test environment: php artisan test --filter=test_product_search_requires_admin_and_returns_matching_products.
