# Sprint 08.5 — Shared catalogue and store selection
- Product detail selects an offer by ID, updates price, delivery and total, and uses the existing tracked redirect or cart action.
- Admin Products → Add store offer: select variant, store, price and destination. Vendors continue to use Offers → New offer against shared variants.
- Admin Products → Merge product: select same-brand/category master and confirm model identity. Identical labels/specifications are combined; distinct configurations are moved separately. Conflicting same-store offers abort the entire transaction. Offer IDs and historical order/click/price records remain unchanged. Old products are hidden and aliases retained. Existing duplicate watchlists keep the master entry.
- Automatic fuzzy matching and vendor submission review queue are not implemented. No automatic destructive merging is performed.
- Apply migration with `docker compose exec api php artisan migrate --force` after rebuilding (check service name in compose). Back up database first. Merge data changes are not undone by migration rollback.
- Validation: PHP syntax checks, JSX parse checks, existing Node unit tests. Full Laravel and browser integration tests require dependencies and Docker.
