# Historical sprint board

See [Sprint 08.4 audit](SPRINT-08.4-AUDIT.md) for the current release status.

The original plan used eight two-week sprints. This implementation moves a customer journey into Sprint 1 so the team can test the architecture early. The sprint numbers below express priorities and dependencies. Re-estimate after the first retailer pilot.

| Sprint | Scope | Acceptance gate |
| --- | --- | --- |
| 1 · implemented | React server rendering, Laravel REST, MySQL, Docker files, role gates, sample catalogue, approved mappings, search, comparisons, history, deals, local saves and collector API | Automated feature, SEO and browser checks pass. Docker startup remains to be verified on a Docker host. |
| 2 · implemented | Admin, vendor and customer dashboards, sessions, manual merchant onboarding, category creation, product editing, variant creation, price updates, moderation, activity log, saved products and price targets | Only admins approve new stores and vendor listings. Cross-store and customer isolation tests pass. |
| 3 · next | MFA, password recovery, verified email, CSV preview, partner feed adapters, scheduled refresh, backoff, feed health and optional Python candidate matching | Conflicting variants stay unpublished. A failed feed ages out safely. |
| 4 | Bangla localisation, specifications and facets, email price alerts, coupons and comparison beta | Verified customer gets a single alert after a threshold crossing and can unsubscribe. |
| 5 | Seller order tools, stock reservations, cart, quotes, reservations and internal offers | Two concurrent buyers cannot reserve the same last unit. External links stay separate. |
| 6 | Hosted payment, split orders, courier, returns, refunds and tickets | Provider retries never duplicate an order or refund. Totals reconcile. |
| 7 | Publisher links, conversion callbacks, commission ledger and settlement controls | Repeated conversions post once. Reversals balance before payout. |
| 8 | Accessibility and load checks, merchant UAT, operational readiness and launch | Restore drill, launch review, confirmed rights and production metrics meet agreed targets. |

## Release review

The sample UI uses the earlier emerald palette with real product photographs and fictional stores. Guests save in one browser. Customers have private watchlists. The administrator oversees the catalogue through /admin. The dashboards currently load complete lists for local testing. Add server pagination and run scale tests before a large catalogue rollout. A live redirect records an outbound click and can use a pre-approved affiliate URL. Conversion attribution, affiliate payout and checkout are future work. The first public pilot depends on source permissions, accurate prices, delivery terms and a review of public policies.
