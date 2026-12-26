# CostBD store links

Back up your site and merge local customizations with the update. Install the Laravel patch in public_html/api, run php artisan optimize:clear there, then extract the frontend build in public_html including .htaccess. Keep api and uploads. Clear cached HTML and exclude /go/* and /api/v1/publisher-go/* from CDN caching.

Offers use /go/{offer_id}. In Admin → Offers, edit the store URL and affiliate flag for the correct price. Keep the real HTTPS destination in the database. Never paste a CostBD redirect back into the destination. For affiliate programs that support it, COSTBD_CLICK_TOKEN is replaced with the recorded click ID. Publisher links use /go/p/{code}. The old publisher route remains available. A store price must be live, external and available for the redirect to work.

Both hosting paths issue a temporary redirect with an empty body. The browser can inspect Location and the merchant site opens at its real address. A GET can record a click, including automated requests. HEAD requests do not record clicks. No URL supplied in the query string overrides the stored destination. This release does not alter your database or retroactively change offer approvals.
