# CostBD

This Laravel, React and MySQL project starts with an empty catalog. There are no preconfigured accounts, automatic catalog imports or generated prices. The default Laravel seeder intentionally does nothing.

## Admin catalog CSV update

For an existing installation, back up MySQL, replace the `api` and `web` source directories and keep your root `.env`, Compose project name, database volume and uploads. Run the following from the project root.

```sh
docker compose up -d --build --wait api web
```

The API runs the migration for `products.brand_id` on startup. Existing brand names stay in place and unique matches are linked automatically. Skip the schema SQL on an existing installation.

Open **Admin → Import & Export → Catalog · products and store offers**. Select the original 18-column `costbd-catalog.csv`. Review category, brand and store IDs, select **Validate all rows**, download the report if needed, then choose **Import records**. New products are drafts. [Read the import guide](docs/CSV-MANAGEMENT.md) for missing paths, store domains and repeat uploads. The older release notes below are for their individual features.

## Authenticator QR setup

If the Brand Directory version is already running, update only the `web` folder and keep your existing environment, database and uploads. Run this from the project root.

```sh
docker compose up -d --build --no-deps web
```

This QR update requires no migration. For a new installation, follow the full installation steps below.

In two-factor authentication settings, enter your password and choose **Start setup**. In your phone's authenticator app, tap **+ → Scan a QR code**. Scan the code on the website, enter the six digits and choose **Verify and enable**. Save the one-time recovery code privately.

The browser generates the QR code locally. If you use one device, expand **Can’t scan? Use the setup key** to add a time-based account manually. Keep both the QR code and key private. If either was shared during setup, cancel and start again to get a fresh key.

## Brands update

For an existing CostBD installation, back up your database and retain the root `.env`, Compose project name, MySQL volume and uploads. Install the updated source in the project directory. Docker applies the new brand logo migration at API startup.

```sh
docker compose up -d --build --wait api web
```

Choose one import method after the update. For a first installation, complete the Docker setup below before importing.

- In [phpMyAdmin](http://localhost:8081), select your CostBD database, choose **Import**, select `CostBD-Brands.sql` and click **Go**.
- From the project directory run `docker compose exec api php artisan db:seed --class=BrandDirectorySeeder --force`.

Open [All brands](http://localhost:8080/brands). The directory contains 180 entries when imported into an empty table. The import retains existing brand IDs, names, slugs, active status and custom logos. It fills missing logos for matching names. If an existing slug belongs to a different name, the importer skips that entry. The import adds no products, offers or prices.

Use **Admin → Brands → Edit** to upload, change or remove an image. Supported uploads include PNG, JPEG and WebP up to 2 MB and 4096 × 4096 pixels. You can also set an HTTPS image URL. The package includes 109 brand marks and 71 text badges under `web/public/brand-logos`. See [artwork sources](docs/Brand-sources.md). For custom deployments serve that directory at `/brand-logos/`. Importing SQL alone does not install the images or frontend.

Each directory card shows the number of distinct published products with an eligible offer. Multiple sellers and configurations count as one product. The linked product page shows available configurations. Archived brands are hidden from the directory. Importing the file again fills any cleared logos for listed brands.

## Start with Docker Compose

Extract this release into a new directory. Use Docker Compose v2 and OpenSSL. If CostBD is already running, stop the previous stack in its own directory with `docker compose stop` to free its ports. Keep the previous files, credentials and volumes.

```sh
sh start.sh
docker compose exec api php artisan panel:admin your-email@your-domain.com
```

Replace the address with your own. The command prompts twice for a password of 12 to 72 bytes. Visit [the admin panel](http://localhost:8080/admin), sign in, and finish two-factor setup with a time-based authenticator. Save the one-time recovery code before continuing.

The first start creates a private root `.env` with random credentials. Keep a secure backup of the file. Future starts reuse the same database and credentials. The public site runs at http://localhost:8080 and the Laravel API listens locally on port 8010. Customers and vendors can register at `/customer` and `/vendor`.

## Sign-in update

The public panel chooser lists Vendor and Customer. Administrators can sign in directly at `/admin`. First-time administrators still need to set up an authenticator before opening the dashboard.

The first screen asks for the email and password. For an account with two-factor authentication enabled, the server starts a five-minute verification step. Enter the authenticator code or an unused recovery code. **Back to sign in** cancels the pending verification. No password is stored in the pending session.

Deploy the API and web service together. Keep the existing root `.env`, uploads and MySQL volume. From the previous storefront and categories release, run `docker compose up -d --build --wait api web`. No additional database changes or category imports are needed for this update.

## Storefront and category update

For an existing no-demo Docker installation, back up MySQL and uploads, deploy the new source and retain your root `.env`, Compose project name and named volumes. Run the following in the project directory.

```sh
docker compose up -d --build --wait --wait-timeout 240
docker compose exec api php artisan migrate:status
```

The API startup script runs the migration. Existing categories stay at the top level and keep their URLs, product assignments and images. Skip SQL import during upgrades. The local phpMyAdmin service runs at [localhost on port 8081](http://127.0.0.1:8081) with the MySQL username `costbd` and your root .env file’s `DB_PASSWORD`. If another service uses that port, set `PHPMYADMIN_PORT` in the root .env before starting.

Open **Admin → Categories**. Select **New category** for a top-level entry or **Add child** on an existing row. Edit **Parent category** and **Display order** to move and sort entries. A parent page includes all products under it. The hierarchy supports three levels, for example Home Appliances → Kitchen Appliances → Air Fryer.

When the category list is empty, **Create starter categories** installs the optional retail tree from `api/config/departments.php`. The same action is available in the terminal.

```sh
docker compose exec api php artisan catalog:categories
```

The starter tree adds only category names and relationships. To use your own catalog, create categories directly or import them from CSV. See [CSV management](docs/CSV-MANAGEMENT.md) and [homepage management](docs/Homepage-management.md).

## Database selection and upgrades

- Docker uses a new MySQL volume named `costbd_db_live` by default. The previous `costbd_db` volume remains untouched. Existing records do not automatically appear in a new volume. For multiple installations, give each a unique `COSTBD_DB_VOLUME` and Compose project name.
- For a previous installation containing generated or mixed data, start fresh and transfer only reviewed real records and their files. Older versions could flag manually entered records as samples or leave samples unmarked. Never convert all flags in bulk. Keep the old database backup available for reconciliation.
- For an existing **real-only** MySQL installation, back up the database, application key, uploads and credentials first. Test on a copy. Preserve your original root `.env` and set `COSTBD_DB_VOLUME` to the exact volume you intend to upgrade before starting. Retain your original application key for encrypted authenticator data. Remove obsolete mode and test-password variables. The migration stops if any tagged sample rows remain. Old schemas cannot serve panel or catalog requests until migration succeeds. Restoring the backup is the rollback path.
- Deploy a clean copy of both code directories. Extracting over old folders can leave obsolete scripts, seeders and public images behind. Restore only your own media. Never run `docker compose down -v` to install this update.

## Plain SQL and non-Docker setup

The included `costbd.sql` is for an **empty MySQL 8.4 database**. It contains the tables and Laravel migration history only. It does not drop tables. Docker creates the same schema through migrations, so skip SQL import when using Docker.

For a manual deployment, use PHP 8.4 with PDO MySQL, Composer 2 and Node.js 24. Copy `api/.env.example` to `api/.env` and configure the application URL, database and credentials. Set a new key only on a fresh installation. Run the following from `api`.

```sh
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan migrate --force
php artisan panel:admin your-email@your-domain.com
```

The migration command also checks for pending changes after a clean SQL import. Serve Laravel from `api/public` and provide writable storage and bootstrap cache directories. The default media location is `/var/www/uploads`, writable by PHP and readable by Node. Schedule `php artisan alerts:evaluate` every five minutes outside Docker.

In `web`, run `npm ci`, `npm run build`, then `npm start` with `API_URL` set to the Laravel origin and `SITE_URL` set to the storefront origin. The storefront needs a Node process for rendering and proxying requests. Before public deployment configure HTTPS, the real site origin and secure session cookies.

## First catalog entries

1. In Admin, create a category, a brand and an active store. Category images are optional. A blank path uses the CostBD tag icon. For a custom category image place the file under `web/public/images` before building and enter its path such as `/images/accessories.webp`.
2. Open Products and add a product with a photo, a variant and a store price. External offers require HTTPS and an approved destination. Direct and vendor purchases require stock quantity and a known delivery charge.
3. Publish the product. Use Homepage management to curate sections, or leave them on automatic selection. Review payment methods, commission settings, store permissions and affiliate approvals before accepting orders.

## Verification

Run `php vendor/bin/phpunit` from `api` with development dependencies and PDO SQLite. Tests use isolated in-memory data. In `web` run `npm ci && npm test && npm run build`.

With both services running, use the following read-only checks from the root. Use `EXPECT_EMPTY=1 node tests/smoke.mjs` only before adding catalog records.

```sh
node tests/smoke.mjs
node tests/language.mjs
node tests/performance.mjs
sh verify-admin.sh
```

The optional `node tests/browser.cjs` check requires Playwright and Chromium. Set `CHROMIUM_PATH` if using a system browser. Override test origins with `BASE_URL` and `API_URL`. Files in `docs` include historical sprint notes. Follow this README for installation and database selection.
