# CostBD 08.4 | Blueprint and release audit

24 December 2026 · Baseline 08.3 · Reference CostBD Software Blueprint, sections 1–19

**Release decision — keep this build in staging.** The tested comparison, commerce and affiliate journeys run locally. Real transfers, payment capture, merchant data rights and production recovery remain unverified. The first candidate for a limited pilot is comparison and deals with approved sources. Keep checkout and payout operations out of that pilot until the relevant gates below pass.

## Evidence

- Laravel ran 33 tests with 261 assertions against SQLite, including ten new workflow tests. The client and SSR builds passed. Eleven web tests passed.
- Chromium exercised guest browsing, saving, comparison, brand selection, pagination, mobile pages, role sign-in, vendor registration, moderation, offer publication, watchlists and logout. A separate run exercised admin enrollment, login without a code being rejected and recovery in a local non-demo database.
- A buyer placed a COD order, a vendor confirmed and shipped it, marked it delivered and accepted a return, and an administrator approved and recorded a partial refund. A publisher link returned a 302 and recorded one attributed click. The test stopped at the redirect. No retailer, bank or courier was contacted.
- HTTP checks covered SSR, public metadata, cache and compression headers, English/Bangla isolation, historical feed submissions and retry conflicts. Tests used PHP 8.4, Node 24, Chromium and a local development server. PHP emitted a system PCRE version-information warning during startup. The tests completed.
- Deployment target remains Laravel, MySQL 8.4 and React with Vite/Express SSR. The blueprint's alternative PostgreSQL, Next.js and Redis architecture was not adopted. Docker and MySQL were not exercised here. The SQL locking behavior needs a separate concurrency run on MySQL.

## Functional requirements

| Blueprint | What the build provides | Remaining work |
| --- | --- | --- |
| FR-01 Accounts | Email/password, revocation, throttling, authenticator and recovery. Live administrators must enroll. | Verified email, password reset, recovery support and optional Google sign-in. |
| FR-02 Catalogue | Products, categories, brands, variants, images and slugs. | Nested taxonomy, GTIN/MPN, structured variant rules and translated merchant records. |
| FR-03 Search | Bangla aliases and digits, keyword, brand, store and category, sorting and paging. | General transliteration, price bands, specifications and offer-type facets. |
| FR-04 Compare | Same-variant ranking by known total, item sort, delivery, type, seller and timestamps. | Destination-based charges, mandatory fees and condition/warranty normalization. |
| FR-05 History | Append-only observation path and 30-day history. | Selectable periods, explicit gap visualization and retention policy. |
| FR-06 Deals | Observed price-drop baseline, manual evidence field, expiry, coupons and terms. | Independent evidence review, draft and rejection queue, scheduling for manual deals. |
| FR-07 Alerts | Private watchlists and deduplicated in-app price alerts with pause/delete. | Verified email delivery, unsubscribe links, availability alerts and delivery retries. |
| FR-08 Merchants | Registration, approval, store-scoped offers, orders and authenticated observations. | Staff invitations and permissions, CSV preview, connector scheduling, feed health and matching review. |
| FR-09 Checkout | Internal-only stock deduction, cart price check, per-line orders, COD and manual payment review. | Expiring reservations, provider capture, receipts, shipping choice, seller grouping and automated reconciliation. |
| FR-10 Support | Return request, acceptance, capped refund, optional restocking and status events. | Tickets, disputes, evidence attachments, reviews, partial-item disposition and refund provider confirmation. |
| FR-11 Affiliate | Publisher links, signed generic conversion intake, rate snapshots, approval, reversals and separate vendor payout controls. | Partner-specific acceptance, attribution windows, publisher withdrawals, clearing, hold rules and balanced accounting. |
| FR-12 Administration | Role checks, catalogue controls, user management, operational logs and dashboard counts. | Granular staff roles, audit retention, matching queue, CMS, policies and production KPIs. |

## Acceptance scenarios

Each row identifies the evidence for the tested portion. Remaining checks prevent treating the entire scenario as passed.

| ID | Evidence | Still to verify or implement |
| --- | --- | --- |
| AT-01 | SecurityTest and WorkflowTest cover TOTP, recovery, invalidated sessions, throttling and the live admin gate. | Verified email and invalid reset token handling. |
| AT-02 | CatalogTest, WorkflowTest and browser.cjs cover Bangla and English, brand filtering, variants, empty results and page navigation. | The API uses numbered pages instead of cursors. |
| AT-03 | CatalogTest covers unknown delivery, different storage, stale stock and complete totals. Chromium opens the comparison page. | Condition mismatch handling during ingestion. |
| AT-04 | CatalogTest and collector.mjs cover historical events, duplicates and expiry. | Independently substantiate manual deal evidence and test gaps. |
| AT-05 | WorkflowTest evaluates a reached target twice with a repeated save and checks one in-app notification, then deletes the alert. | End-to-end delivery outside the app and a new threshold crossing after unsubscribe. |
| AT-06 | PortalTest, WorkflowTest and panels.cjs exercise store isolation, moderation, registration and order access. | Multi-staff roles and merchant acceptance. |
| AT-07 | WorkflowTest verifies a second sequential purchase fails on exhausted stock, transaction rollback, identical retries and conflicting reuse. | Simultaneous last-unit contention, reservation expiry and duplicate provider captures. |
| AT-08 | WorkflowTest checks split manual totals, rejects mismatches and excess refunds, and verifies restock once. commerce.cjs checks the COD journey. | Hosted capture and provider refund settlement. |
| AT-09 | WorkflowTest covers duplicate callbacks, snapshot, reversals, suspended links, insufficient funds, dual actors and duplicate payout references. | Actual provider statements, publisher disbursement and concurrent cash settlement. |
| AT-10 | Live administrator enrollment, role checks, offer moderation and payout events tested. | Separate moderator and support roles, match evidence and immutable audit storage. |
| AT-11 | Local responsive and HTTP checks only. | Full load, accessibility, dependency review, backups and provider outage drills. |

## Launch gates and owners

1. **Product and operations** — document source permissions, pricing evidence, disclosures, returns, dispute responsibilities and merchant acceptance. Agree on activation criteria and the feature set of the pilot.
2. **Engineering** — validate Compose on staging with a copy of the existing schema. Confirm migration and restart safety, exercise simultaneous buyers and payout reviewers, and contract-test signed provider callbacks. Add redacted monitoring and restore drills. The current catalogue collector accepts pre-mapped submissions. Scheduled partner ingestion and an automatic matching engine are missing.
3. **Finance** — reconcile COD receipts independently. Delivery status currently marks COD collected. A withdrawal marked paid records a prior external transfer. It does not issue one. Verify balances, hold periods, provider references, partial refund allocations and transaction-level balancing before using real money.
4. **QA and infrastructure** — measure the proposed 100,000-variant, 500,000-offer, 100-shopper workload. Validate p95 targets of 500 ms cached and 1.5 seconds uncached. Demonstrate recovery within four hours and at most one hour of data loss. Test alerting, outage behavior, keyboard navigation, assistive technology, mobile layouts and dependency updates. No production performance or availability commitment follows from the local tests.
5. **Release owner** — review the privacy inventory, account export/deletion, retention, secrets, TLS, secure cookies, staging isolation and merchant sign-off. The app uses a language cookie with shared URLs. Separate localized routes and hreflang remain open. Record approval before staged rollout.

## Reproduce on disposable data

Run `php vendor/bin/phpunit` under api with Composer development dependencies, then `npm ci && npm run build && npm test` under web. From the project root, run `node tests/smoke.mjs`, `node tests/language.mjs`, `node tests/performance.mjs` and `node tests/browser.cjs` against a freshly seeded demo. For collector.mjs supply a temporary COSTBD_TOKEN for pixel-mart. The browser suites require Playwright and Chromium.

Run `node tests/panels.cjs` and `node tests/commerce.cjs` on **separate fresh demo databases**. Both write data. Export DEMO_ADMIN_PASSWORD, DEMO_VENDOR_PASSWORD and DEMO_CUSTOMER_PASSWORD from the corresponding test setup. The commerce test uses seeded offer IDs 1 and 4. BASE_URL and API_URL override the web and API origins. CHROME_PATH can point to an existing Chromium executable. Never reset a production volume for testing.
