# Sprint 08.9 — approved feed synchronization (phase 1)
The existing Laravel observation API and reviewed SKU registration remain authoritative. A Python standard-library worker reads merchant CSV files, validates BDT prices without floating point, and submits observations with store-scoped tokens. Unknown mappings are rejected by the API and logged for review. No arbitrary crawling or automatic product creation is enabled.

## Usage
Follow docs/Collector.md to register reviewed mappings and issue a token. Copy an authorized CSV feed into collector/feeds/store.csv using the example header. Set its modification time to the actual source observation time (or pass --observed-at explicitly for one-off imports). Refresh the feed atomically; unchanged file timestamps do not renew stale offers.

    python3 collector/collect.py collector/example.csv --store example-merchant --dry-run
    export COSTBD_TOKEN='your private token'
    docker compose -f compose.yaml -f compose.collector.yaml --profile collector run --rm collector /feeds/store.csv --store example-merchant

Add --interval 3600 to repeat; the external feed provider must refresh the file. Logs are JSON lines, with failed rows reported and a nonzero exit code for one-off failures. Inspect with Docker logs when running a named container. Never commit tokens. Run `cd collector && python3 -m unittest` for validation.

Existing price history and stale-offer rules are applied by Laravel. No new migration is needed. Pending: merchant-specific HTTP/API adapters, Excel support, admin import dashboard, automatic candidate matching for new items and live integration tests. This phase does not implement those features.
