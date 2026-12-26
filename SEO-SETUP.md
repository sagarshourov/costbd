# CostBD social sharing and SEO

1. Back up public_html, including .htaccess. Merge any local hosting rules and scripts. The shared build includes the AdSense publisher ID observed on the live homepage template.
2. Extract CostBD-SEO-public_html.zip directly in public_html. Keep api, uploads and any custom server files. Check that .htaccess, social.php and index.html are together. The PHP handler requires PHP 8.1+, cURL and Apache-compatible rewrite rules. Enable GD with JPEG/WebP support for resized JPEG cards and mbstring for long descriptions.
3. Clear cached pages in the hosting panel and CDN. Keep the sku and sitemap part query parameters in cache keys. Do not cache private account pages. Request a fresh scrape of previously shared URLs at https://developers.facebook.com/tools/debug/ and submit https://costbd.com/sitemap.xml in Search Console.

## Verify
Open page source for https://costbd.com/product/motorola-edge70pro-csv-854e4258af3d661c29ef and check for the product-specific title, og:image and Product JSON-LD. Open the image URL without signing in. If the title stays generic, check rewrite rules and cached HTML. A 503 indicates the catalog cannot be loaded. Verify outgoing HTTPS access to api.costbd.com.

Generated defaults are calculated on request. They do not overwrite database fields. Primary images and then gallery images are used, followed by a site fallback. The shared-hosting JPEG handler only fetches supported filenames from price.bd/storage/products and api.costbd.com/uploads. Other HTTPS images are linked directly and must allow public requests. If GD is unavailable the original image URL is used. A fetch or decode failure redirects the image request to the original. Individual platforms choose how to crop and display previews.

The full source includes the previous Laravel project unchanged. Build the shared package with npm ci and npm run shared in web. npm test runs frontend tests. The separate Node server uses direct product images.
