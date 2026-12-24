# CostBD · Sprint 08.4.2

Cart now sits beside Saved in the storefront header. Click it to review products, adjust quantities, check out or open My orders. Adding a product opens the popover. Close it with Escape, the close button or a click outside. The cart scrolls independently on smaller screens.

For an existing 08.4.1 project, update the web folder and run `docker compose up -d --build --no-deps web` from the same project directory with the API running. Keep your existing .env and database. No migration is needed.

The layout suite includes popover placement, dismissal and page position checks. Demo screenshots are in docs/ui-08.4.2.

# CostBD · Sprint 08.4.1

This patch fixes the checkout form clipped by search styles. It adds a responsive order summary, direct navigation to My orders, clearer notification rows with Dhaka times, a searchable deal editor and improved forms, wallet summaries and empty states across the panels.

## Update an existing 08.4 installation

Copy the updated web source into the existing project. Keep your .env, APP_KEY, Compose project name and volumes. From the project root, run `docker compose up -d --build --no-deps web` with the existing API running. Refresh your browser. No migration or seed is needed for this patch.

## Check the changes

See `docs/ui-08.4.1/` for Chromium screenshots from a disposable demo. The cart example uses synthetic prices. On a freshly seeded demo with Playwright and the same environment variables as `tests/commerce.cjs`, run `node tests/layout.cjs` before the commerce test. The layout test saves demo payment settings and creates a test courier. Use a separate fresh database for each suite. The layout checks cover 360px and 1280px in English and Bangla. Local backend verification used SQLite. Retest staging with MySQL before deployment.

## Sprint 08.4

[Read the 08.4 audit and acceptance results](docs/SPRINT-08.4-AUDIT.md) for current coverage, outstanding work and staging gates. Older sprint notes below describe earlier releases.

**Upgrade from 08.3** — back up the database and preserve the existing .env and APP_KEY. Rebuild with `docker compose up -d --build`. No new migration is required. Live administrator accounts must complete authenticator enrollment before dashboard access. Store the single-use recovery code privately. Demo accounts retain optional MFA.

Checkout now rejects changed prices submitted by the cart and conflicting retries. Remove and re-add stale products before retrying. Legacy API clients should send price_minor and delivery_minor on each item for the same stale-price check. The server always calculates totals from the database. Manual payment approval checks the order allocation. Reused payout references return a conflict. Refund commission reversals round down to whole paisa using integer arithmetic.

Publisher redirects now work through the web origin. Configure AFFILIATE_WEBHOOK_KEYS as a JSON map and AFFILIATE_PUBLISHER_RATE_BPS in the Compose environment only when partner terms are agreed. Point partner callbacks at the Laravel API using the 07.4 contract. Use only signed JSON body fields with no query parameters.

A Bangladesh shopping comparison application. This cumulative release includes the public storefront and three private dashboards. It uses React 19 with Vite, Express server rendering, Laravel 13 on PHP 8.4, and MySQL 8.4. All three services run through Docker Compose. The Laravel API owns prices, offer eligibility and matching. No Python service is required.

## Run on macOS or Linux

Install Docker Desktop or Docker Engine with the Compose v2 plugin or newer. Start Docker. Open Terminal in the extracted CostBD folder and run the following command. You need OpenSSL, a shell and internet access on the first build.

```sh
sh start.sh
```

Open **http://localhost:8080**. The read API is available at http://localhost:8010/api/v1/menu. The script creates a private .env once with random credentials, builds the application and waits for service health checks. It preserves the existing credentials and adds missing demo login passwords. MySQL uses a named volume and has no published database port. The web and API ports listen on loopback. No host PHP, MySQL, Composer or Node installation is required to start the project. macOS with Apple Silicon can use the native images.

- Check status with `docker compose ps`. Diagnose startup with `docker compose logs --tail=100 api mysql web`.
- Stop with `docker compose down`. Restart with `sh start.sh`. Keep the .env file with its database volume. Replacing passwords in .env alone does not rotate existing database credentials.
- If ports conflict, edit WEB_PORT, API_PORT and SITE_URL in the generated .env and start again. Use the selected web port in SITE_URL.
- Rebuild after editing source using `sh start.sh`. The images copy source at build time. This setup does not mount your local vendor or node_modules.
- The Laravel seeder runs only in demo mode on an empty catalogue. Example deals expire after 7 days and the example offers after 30 days. For fresh test data, use a new Compose project name with `docker compose -p costbd-fresh up -d --build --wait` after stopping the earlier stack. Keep the existing volume if you need its data.

## Upgrade from Sprint 1 or Sprint 2

1. Stop the old stack with `docker compose down` in the old CostBD folder. Keep the named database volume. Do not use the `-v` flag. Back up any data you need.
2. Extract the new ZIP separately. Copy the old root `.env` into the new CostBD folder next to `compose.yaml`. On macOS press Command + Shift + period to show hidden files. Keep the same Compose project name. Both versions default to `costbd`.
3. Run `sh start.sh` from the new folder. This rebuilds both services, runs the migrations and adds missing demo users. The ordinary catalogue seeder skips an existing catalogue.
4. Open the web port, normally 8080. Port 8010 is the API. If you see a 404 on the web port, run `docker compose ps` from the new project and check that the new images started successfully.

## Offer links in Sprint 2.1

The startup migration adds a nullable approved affiliate domain to each offer. Existing store links require no changes. See the [updated offer editor](docs/previews/CostBD-Affiliate.png).

- For a regular product, use the exact HTTPS store domain displayed below the URL. In the demo you can also leave it blank. A mismatch previously produced an HTTP 422 error after saving. The editor now explains the problem immediately.
- For a trusted external affiliate platform, use **Admin → Offers → Edit**. Paste the partner link, select **Affiliate link**, check the exact domain, and select **Approve … for this offer only**. Then save. Confirm the destination matches the product and seller. This approval covers only the named domain on the selected offer. The editor clears the confirmation when you change the URL or store. Vendors can update the price and stock while the link remains locked.
- Use **In stock** only for available items. Out-of-stock offers are excluded from public comparison. Demo links do not redirect to outside websites. Live redirects recheck link authorization before recording a click.

## Sign in

Select **Sign in** on the storefront or use one of the links below. The footer also links to each dashboard. Use a separate browser profile for each simultaneous session or sign out to switch accounts.

| Panel | Local demo email | Preview |
| --- | --- | --- |
| [Admin](http://localhost:8080/admin) | admin@costbd.test | [Admin overview](docs/previews/CostBD-Admin.png) |
| [Vendor](http://localhost:8080/vendor) | vendor@costbd.test | [Vendor overview](docs/previews/CostBD-Vendor.png) |
| [Customer](http://localhost:8080/customer) | customer@costbd.test | [Customer overview](docs/previews/CostBD-Customer.png) |

The start script generates three unique local demo passwords and prints them in your terminal. Run `sh accounts.sh` to see the initial passwords again. Keep the output and .env private. Changing a password under **Profile** takes effect in MySQL and leaves the initial value in .env unchanged. Restarting never resets existing accounts.

When COSTBD_DEMO=false, create a separate administrator with `docker compose exec api php artisan panel:admin you@example.com`. Replace the email and enter the password twice. Use a separate database and fresh credentials for a real deployment. Admin registration is restricted to the command line.

### Try the review flow

1. In the vendor panel, choose **Register a new store**. Enter a unique store name and a bare domain, such as shop.example. The account opens with a pending store.
2. As administrator, open **Stores**. Check store ownership independently before approving. Under **Products**, add products and variants if needed. Use a local file from web/public/images, for example /images/123-2.webp. Rebuild the web image after adding new files.
3. Refresh the vendor dashboard. Use **New offer**, select a variant and enter the price, delivery and stock. Blank delivery means unknown. Set zero for free shipping. Live listings need an HTTPS product URL on the registered host.
4. In **Admin → Offers**, filter by **In review**, check the details and approve. A fresh in-stock listing from an active store on a published product is eligible for the public comparison. Existing price and stock changes take effect when saved. A vendor URL change returns the offer to review. Only admins can manage affiliate links.
5. Sign in as a customer and tap a heart on the storefront. Open **Saved products** and set a target in BDT. Reload the dashboard to check the lowest known delivered total against the target. Status appears in the panel. Email and push notifications are future work.

The vendor account is limited to its own store. Administrators can pause listings or stores, hide products, suspend non-admin users and review the latest 50 catalogue and moderation events. Account panels use Laravel database sessions and CSRF tokens, and return private, no-store, noindex responses. Both /account and /user open /customer.

## Five-minute storefront review

1. Open the home page and search for **iPhone**. The results show two configurations. Choose the 128 GB phone and switch to 256 GB to see different offers.
2. Compare delivered totals and sort by item price. The cheapest complete total gets the badge. Check an offer to open its demo summary.
3. Select a heart, reload and open Saved. Guests save up to 50 SKUs in that browser. A signed-in customer has a separate list stored in MySQL. It fetches current offers when the list opens.
4. Browse Phones, Today's deals and Stores. Try a query with no results. Open a product's page source and find its name, description, canonical URL and JSON-LD without running JavaScript.
5. See [desktop](docs/previews/CostBD-Home.png), [mobile](docs/previews/CostBD-Mobile.png) and [product](docs/previews/CostBD-Product.png) screenshots from the app.

## Project layout

| Location | Responsibility |
| --- | --- |
| web/src | React UI, responsive layout, server and client rendering entries |
| web/server.mjs and web/seo.mjs | Public URLs, API requests, HTML, metadata, status codes, sitemap, robots and redirects |
| api/app/Catalog | MySQL queries, store ranking and reviewed product registration |
| api/app/Http/Controllers | Public API, role permissions, panel actions, scoped ingestion and redirects |
| api/database | Migrations and transactional sample seeding |
| tests and .github/workflows | Browser tests, MySQL integration checks and proposed Docker CI |
| docs | Sprint board, collector contract, asset sources and previews |

## Demo and live separation

The default catalogue has 20 fictional or illustrative product records, 21 variants, eight categories, five fictional retailers, 82 sample offers and synthetic history. Prices are examples. Store links cannot place orders in demo mode. The API stores BDT as integer paisa, checks freshness in UTC and shows observation times in Dhaka. A null delivery charge means unknown. Stale and unavailable offers never win the ranking. Cards display the item price from the store selected by delivered total. Only a qualifying discount on that offer enters the deals feed.

Demo pages send noindex and omit price markup. The demo sitemap has no entries. In live mode the server adds approved product, category and store paths to the sitemap, includes aggregate prices for available variants, and noindexes searches, sorted lists and saved items. Before indexing, set SITE_URL to the real HTTPS origin and verify public policy pages, domain configuration, partner permissions and image rights. See [the registration and collector guide](docs/Collector.md). Retailer connections, payments and payouts are not active in this release.

## Verification

Run the following in the project root after startup. Node 24 on the host is optional for the additional integration and browser tests.

```sh
docker compose exec -T api php vendor/bin/phpunit
node tests/smoke.mjs
```

The frontend Docker build runs the web test suite. To repeat outside Docker, use `cd web && npm ci && npm test && npm run build`. To run the browser journey, install Playwright in the project root with `npm install --no-save --no-package-lock playwright@1.56.1`, then `npx playwright install chromium` and `node tests/browser.cjs`. The workflow also exercises a historical price update and panel journeys in a disposable database. The panel test changes prices, creates a store and updates saved products. Run it only on a fresh disposable demo instance. With the generated local .env and Playwright installed, use the following command.

```sh
(set -a && . ./.env && set +a && node tests/panels.cjs)
```

The source was tested directly on PHP 8.4, MySQL 8.4 and Node 24 with Chromium. Fourteen backend tests use isolated SQLite, while HTTP tests use MySQL. Compose configuration was parsed with Docker Compose. The Docker daemon was unavailable in the authoring environment, so the image build and GitHub workflow still need a Docker run. This is a local development release. Harden secrets, TLS, image contents, backups, abuse controls, error monitoring and deployment permissions before exposing it publicly.

## Sprint 06.3
Returns are requested from delivered paid orders. Vendor/admin reviews, admin approves amount and records external refund reference after payment. Optional full-order restock only after inspection. One return per order; partial monetary refund supported, not partial quantity. No automatic payout.

## Sprint 07.3
Customer portal Affiliate publisher: apply, await admin approval, generate link by affiliate offer ID. Admin Publishers: approve/reject/suspend. Attributed clicks and conversion states are visible to the owner. No publisher earnings or payouts are posted yet; existing house commission accounting is unchanged. Run artisan migrate.

## Sprint 07.4 — affiliate automation
Set `AFFILIATE_WEBHOOK_KEYS` in the API environment to a JSON map of store slug to unique secret (at least 32 characters), and `AFFILIATE_PUBLISHER_RATE_BPS` to the agreed publisher share (0–10000; default zero). Clear config cache. Configure approved affiliate destination URLs with `COSTBD_CLICK_TOKEN` as the value of the partner's tracking query parameter. The redirect replaces that placeholder with the recorded click UUID. Partners must return it.

POST `/api/v1/affiliate/callback/{store}` with JSON `click_token`, `external_ref`, `order_minor`, `commission_minor` (integer BDT paisa). Headers `X-CostBD-Timestamp` (Unix seconds) and `X-CostBD-Signature` (lowercase hex HMAC-SHA256 of timestamp + '.' + store slug + '.' + exact raw body). Requests outside five minutes are rejected. Duplicate conversion references are idempotent; conflicting payloads rejected. Callback only records pending conversion; admin approves or rejects. Approval splits receivable into publisher payable and platform revenue; reversal posts opposite amounts. Historical conversions are not retroactively allocated. No payout or cash collection is implied. This is a generic callback contract, not a certified integration with any affiliate network.

### Sprint 07.5 — vendor withdrawal requests
Run `docker compose exec api php artisan migrate`. Vendor Finance shows recorded, pending and available balances, and allows idempotent withdrawal requests. Admin Finance lists requests. Requests reserve funds; no actual payout or approval is performed in this release. Refunds can reduce available funds after a request; future approval must recheck solvency. Existing vendor ledger remains unchanged; this is not a complete double-entry settlement system. Runtime and concurrency testing required before production.

### Sprint 07.6 — manual payout review
Run `docker compose exec api php artisan migrate`. Admin Finance supports approve/reject and recording externally confirmed payment. A second administrator must record payment, with unique reference and reconciliation note. No payment is initiated by this app. Check available funds before any external transfer; external transfer and database recording are not atomic. Paid withdrawals remain deducted via the existing held/paid calculation, not a new ledger debit. Audit events record each transition. Full double-entry accounting, publisher payouts, provider reconciliation and runtime testing remain outstanding.

## Sprint 08.1 — account security

Back up the existing database and preserve the deployment's APP_KEY. From the project root run `docker compose up -d --build`. The API entrypoint runs migrations automatically. Check `docker compose exec api php artisan migrate:status` for 000170. Never reset the database to upgrade. Reverting this migration deletes enrolled factors and recovery data.

Admin, vendor and customer panels have a Security tab. Enrollment is optional except for non-demo administrators from 08.4 onward. Enter the current password, enter the private setup key manually in your authenticator app (time based, SHA-1, six digits, 30 seconds), then confirm with the current code within ten minutes. Keep clocks synchronized. Save the one-time recovery code outside the application. Other sessions are invalidated after factor changes. The server accepts the adjacent time steps and rejects previously consumed or older steps. Wait for the next code after enrollment.

Sign in with the password and a fresh code. With a lost phone, use the saved recovery code once in the code field. Within ten minutes open Security in that session, enter the password and turn off verification, then enroll the new device. If both factors are lost there is no self-service reset. Recovery code replacement requires a fresh code and current password.

Admin → Activity log shows the latest 50 events, including recognized account sign-in failures, successful logins, factor changes and administrator writes. Financial review notes are restricted to admins. Events live in the application database and are not tamper-proof. Role checks run before panel actions, with resource ownership enforced in controllers. Sign-in and registration share an eight-per-minute email limit and a 60-per-minute source limit. The source may be the shared web proxy. Review limits and proxy configuration before scaling. Enable HTTPS, secure session cookies and persistent key backups for live deployment.

Validation on a temporary SQLite database used PHP 8.4 and Composer dependencies, php vendor/bin/phpunit, npm ci, npm test, npm run build and a headless Chromium admin enrollment and recovery smoke test. Docker and MySQL 8.4 still require staging verification.

## Sprint 08.2 — catalogue performance and search metadata

Back up the database, keep the existing environment and APP_KEY, then run `docker compose up -d --build`. The API applies migration 000180 on startup. Confirm with `docker compose exec api php artisan migrate:status`. Allow time for creating indexes on large catalogues.

- Canonical URLs now stay separate from React navigation. Listings include previous and next links. Product variants beyond the default have dedicated sitemap URLs. Live pages include breadcrumbs, listing structured data and social metadata. Demo pages remain noindex and the demo XML sitemap stays empty.
- Public HTML and build assets support compression. Fingerprinted assets have a one-year immutable policy. The server caches navigation only, for up to 20 seconds per web process. Successful panel changes to stores, products, categories, vendor records and moderation invalidate the local snapshot. Other replicas refresh on expiry. Restart web processes when switching demo mode. Prices, stock, rendered catalogue HTML, sessions and finance data are outside this cache.
- The catalogue counts distinct qualifying variants. Featured listings page variant IDs before ranking matching offers. Price sorts still rank across all matching stores before pagination. New indexes cover published categories and active deals.

### Local measurements

SQLite with demo data plus 3,000 synthetic variants, each with three offers. These are elapsed times for Catalog::browse on page one with 12 results, measured in a single PHP process using two warm-ups and the median of ten calls per case. All three serialized responses matched the 08.1 baseline. Timings exclude HTTP and page rendering.

| Listing | 08.1 | 08.2 |
| --- | ---: | ---: |
| Featured | 102.86 ms | 16.82 ms |
| Price low to high | 99.79 ms | 67.75 ms |
| Deals | 37.76 ms | 9.80 ms |

Run `php vendor/bin/phpunit` under api after Composer installation. Under web run `npm ci`, `npm run build` and `npm test`. With the standard seeded demo running, run `node tests/smoke.mjs` and `node tests/performance.mjs` from the project root. Test large catalogues on staging with MySQL before relying on these timings. The sitemap is a single XML document and will need partitioning for very large inventories.

## Sprint 08.3 — English and বাংলা

Keep the current .env and APP_KEY. Rebuild both containers with `docker compose up -d --build`. This release adds no database migration. Keep the existing database volume. Rebuilding the web image installs the bundled Bengali font. No external font service is needed.

Select বাংলা or English in the storefront header, sign-in page or dashboard top bar. Switching updates the interface in place. The preference uses a first-party costbd_lang cookie for one year on this browser. English is the default. If cookies are blocked, a new page may return to English. Public pages render in the chosen language with the same canonical URL. Keep HTML outside shared caches.

Try searching for আইফোন ২৫৬ or ল্যাপটপ. Search includes Bengali digits, common aliases and literal text. Maintain aliases in api/config/catalog.php and interface translations in web/i18n.mjs. Merchant-written product names, specifications, descriptions, coupon terms and custom categories remain as supplied. Audit text, some status labels and server validation errors can fall back to English. Enter amounts, phone numbers and authentication codes using standard 0–9 numerals. The UI formats prices for display without converting stored amounts or changing identifiers.

Tests include php vendor/bin/phpunit under api, npm ci, npm run build and npm test under web. With the standard demo running, execute node tests/language.mjs from the project root for English and Bengali server-rendered pages. Local validation used SQLite and Chromium. Verify Docker and MySQL in staging.

## Sprint 08.8
See [product gallery, store logos, original prices and publishing](docs/SPRINT-08.8.md). Apply the new migration before using the updated application.

## Independent collector
Python is now distributed separately. See docs/SPRINT-08.10.md.

Sprint 08.13.1: existing offer variants are editable. Changing a variant disables the previous offer and creates a replacement; duplicate store/variant targets are rejected. Historical records remain linked to the old offer.
# costbd
