# Store registration and price ingestion

## Approved mappings

Use a separate development project and a fresh database for real mappings. Stop the demo services first. Keep the generated credentials. Change COSTBD_DEMO to false in the root .env and set SITE_URL to your test origin. Use a private test origin until the catalogue is ready to index. The following commands illustrate the workflow with a reserved example domain. Replace the example JSON, product images and URLs with permitted material before use.

```sh
docker compose -p costbd-data up -d --build --wait
docker compose -p costbd-data exec api php artisan catalog:register examples/mappings.json
docker compose -p costbd-data exec api php artisan catalog:token example-merchant
```

Registration is an operator action. Supply reviewed rows in the same format as api/examples/mappings.json. Images are paths under web/public/images. Rebuild after adding files or copy the JSON into the container using docker compose cp. Use one consistent SKU for the identical model, storage, condition and colour. Use a distinct SKU for a different variant. This release handles new products only. One price per store per SKU is allowed. Each store has one exact approved HTTPS hostname. Repeating a matching registration leaves existing offers intact. Conflicting mappings fail the batch. The command displays the collector secret once and invalidates the previous token. Store it privately in the collector environment.

## HTTP contract

POST /api/v1/stores/{store-slug}/observations requires a bearer token specific to that store. The collector sends one observation for a pre-registered offer. Include the SKU and store's external key. A collector cannot set a destination URL, create a product or alter another store's mapping. The observation timestamp must be UTC at whole-second precision. Keep it identical on retries.

The following example uses a shell variable named COSTBD_TOKEN containing the secret. Never commit it. Use a secure transport for remote environments.

```sh
observed=$(date -u +%Y-%m-%dT%H:%M:%SZ)
curl -fsS http://localhost:8010/api/v1/stores/example-merchant/observations \
  -H "Authorization: Bearer $COSTBD_TOKEN" \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  --data "{\"external_key\":\"one-blue-128\",\"sku\":\"EXAMPLE-ONE-BLUE-128\",\"price_minor\":3999900,\"delivery_minor\":10000,\"currency\":\"BDT\",\"in_stock\":true,\"observed_at\":\"$observed\"}"
```

The example item costs BDT 39,999 and delivery costs BDT 100. The total is BDT 40,099. Send null for unknown delivery. Inspect GET /api/v1/products/example-one. Refresh active prices at least every 24 hours by default. A drop below the lowest observed in-stock price in the preceding 30 full UTC days qualifies when there are at least three distinct days of evidence. Discounts expire after seven days or a price change. A price becomes invisible sooner if its offer goes stale.

| Result | Handling |
| --- | --- |
| 200 updated | The current price and history were committed together. |
| 200 historical | Only history changed. The newer price remains current. |
| 200 duplicate | The same observation already exists. Stop retrying. |
| 401 | Check token and store status. |
| 404 or 409 | Unknown item, mismatched SKU or competing values for one timestamp. Hold for review. |
| 422 | Correct the fields before retrying. |
| 429 or temporary failure | Respect Retry-After when present. Use bounded exponential backoff and the original timestamp. |

## Future Python collector

Use merchant APIs, partner feeds or other authorised sources. Keep adapters outside Laravel. A Python worker can validate source records, extract attributes and normalise Bangla and English titles. An AI model can propose candidate matches. Route ambiguous or conflicting matches to review. Keep credentials and database access out of model prompts. Confirm exact SKU and store mappings before posting. Treat third-party text as untrusted data. Record source, permission, extraction time and evidence for review. The current release includes the receiving endpoint and tests. No websites are crawled and no AI provider is called.
