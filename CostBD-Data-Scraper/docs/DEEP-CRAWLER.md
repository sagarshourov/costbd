# v1.1 — Deep HTML extraction

## Upgrade an existing v1.0 installation
Back up the existing SQLite data and project first. In the OLD project directory, stop the services with `docker compose stop`. Copy the updated project files (app, examples, tests, docs, laravel, requirements and Dockerfile) into the existing project directory. Keep your original .env and compose.yaml, existing project name and named Docker volume. Run `docker compose up --build -d`. Do not use `docker compose down -v`. A backwards-compatible SQLite migration adds specifications to products at startup. Old review records are retained; they can be reviewed/discarded individually. Use a new source name to distinguish old listing-only observations.

## Deep HTML configuration
A deep source uses two callbacks: listing discovery and detail extraction. Listing pages are not imported as retailer offers. Detail pages use Product JSON-LD for name, brand, model, SKU/GTIN, category, image, and additionalProperty specifications. When offer_selector is configured, each visible comparison row yields an independent retailer offer using the selectors in offer_fields; otherwise individual JSON-LD Offer objects are accepted. Aggregate prices alone are never imported as named store offers. SKU is included as an explicit variant identifier when provided. The visible table is preferred for stock because JSON-LD availability can disagree with visible stock. Other ambiguous product identities remain in manual review. Only product detail links from the listing callback are followed; related-product links on detail pages are not followed.

Use examples/pricebd-deep-source.json as the inner configuration for a new disabled HTML source. It is based on the two supplied saved HTML samples, not a live crawl. Price.bd's terms restrict bulk copying: obtain permission before enabling or reusing its data. The source stays disabled until actual permission and terms references are entered. The default page cap is 10, including robots requests depending on Scrapy's stats. Start with an authorized one-page test: change start_page to detail and start_urls to one approved product URL. Enable only once authorized. Inspect Job history and then Product catalog. Increase the cap only within authorization and site policy.

Existing robots, exact source host allowlists, throttling and HTTPS Laravel syncing are unchanged. Retailer links are stored but not fetched. This upgrade does not implement browser rendering or challenge bypass. Specifications are now included in CSV/JSON exports. Update the supplied Laravel staging controller if specifications should be retained in its payload; no production catalog migration is performed. Existing Laravel staging endpoints may ignore the new optional field until upgraded.

## Offline preview
From the project root, run:
```sh
python -m app.preview path/to/saved-authorized-detail.html examples/pricebd-deep-source.json --url https://example.com/product/item
```
The preview never fetches a remote URL and never writes to SQLite. For real HTML, provide the actual page URL. This CLI requires Scrapy installed as in requirements.txt.

## Validation
The supplied listing sample had 24 distinct product detail links and two identical next-page links. The supplied detail sample produced three retailer offers under one master product and 24 specs in an offline extraction and database test. The visible table reported unknown stock for the third store, so it was preserved as unknown. The attached HTML itself is not redistributed in this ZIP.
Three targeted tests passed using an lxml XPath-equivalent selector adapter because Scrapy packages were unavailable in this execution environment. In a Docker installation the tests use Scrapy directly. Python compilation and JavaScript syntax check passed. Run the full suite in the rebuilt container:
```sh
docker compose exec web python -m unittest discover -s tests -v
```
The complete Scrapy runtime, Docker build, Laravel and live crawl were not tested during this update.
