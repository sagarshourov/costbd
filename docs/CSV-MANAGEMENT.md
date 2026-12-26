# CSV management

Open **Import & Export** in the admin or vendor panel. Download the current template, select the CSV file, validate it and confirm the import. Back up the database first and keep the browser open until all batches finish.

## Catalog import for administrators

1. Select **Catalog · products and store offers**. Choose your original UTF-8 CSV (up to 20 MB). The template lists all required column headings. Quoted commas, double quotes, multiline cells and a UTF-8 BOM are supported.
2. Expand **Categories**, **Brands** or **Stores** to review the assignments. The dropdown shows a local database ID for every distinct source name. A change applies to all matching rows in this upload. Matching ignores capitalization, repeated whitespace and spacing around `>`.
3. Resolve missing or ambiguous values. Select an existing record or add a missing one. **Save now** writes a reference immediately after confirmation. New stores start inactive. Verify their real domains. An inactive brand must be reactivated in Brands before selection. The optional `CostBD-Categories.sql` and `CostBD-Brands.sql` in the package can populate empty reference lists through phpMyAdmin.
4. Choose **Validate all rows**. Validation does not write products, offers or observations. Use **Download report** for the resolved IDs, integer prices, actions and warnings. CSV row 2 is the first data record. Correct conflicting records before importing.
5. Choose **Import records** and keep the tab open. The importer processes up to 60 offers per batch. Completed batches remain saved if interrupted. Revalidating and uploading the same file with the same assignments skips unchanged observations.
6. Review drafts under Products. Activate trusted stores and verify stock, images and destinations before publishing. An external price may be stale when imported. Update it with a fresh observation before relying on it for a public listing.

### How names become IDs

A path can omit leading levels. For example, `Kitchen Appliances > Blender` matches `Home Appliances > Kitchen Appliances > Blender`. If that leaf has ID 43, the product receives `category_id = 43`. A different Blender elsewhere cannot match the supplied parent. A bare leaf must be unique. A missing child stays unresolved until you explicitly select a category. **Use matching parents** assigns the closest uniquely matched parent path to missing children. This is useful when the database already has three levels and the source has a fourth. Review those assignments before continuing.

The importer stores the active brand's ID in `products.brand_id` and its display name in `products.brand`. Shared products have no vendor owner. Each price is linked through `offers.store_id` to its seller. A store and brand can have different names in the CSV and database when the administrator chooses a mapping.

### Product and offer rules

- The source fields `source_id`, `product_id` and `offer_id` never replace local IDs. An imported brand and normalized model identify a shared product. Its variant uses the source JSON sku. Different models may have the same display name. Existing manually created products are not matched by a similar title. Review them using the normal merge workflow.
- The first imported row supplies the product description, HTTPS image and flat JSON specifications. Missing images use the site icon. External images remain remote. Verify usage and availability before publishing. Existing product details, publication status and manually edited links are preserved on price refresh.
- One external ID per store identifies an offer. An observation uses the CSV `updated_at` in UTC. Older prices are historical. Conflicting values at the same timestamp are rejected. Prices are BDT amounts. For example, `1352.0000` becomes `135200` poisha. Unknown stock is treated as unavailable.
- URLs must use HTTPS. When the domain differs from the merchant domain, a new offer is saved disabled. Replace the URL with a verified merchant link or explicitly review the affiliate settings in the product editor before enabling it. No affiliate domain is automatically approved.

## Categories

Only admins can import categories. The columns are `id,name,image,parent_id,sort_order`. Leave `id` empty for new records. Use an existing category ID to rename or move it. An empty parent places the category at the top level. Lower sort values appear first. Leave the image blank for an automatic icon or specify a file such as `/images/category.webp` in the web public directory.

Import top-level categories first and export them to obtain the assigned IDs. Use those IDs in the next import for children. Repeat once for the third level. A preview validates against saved records, so children cannot reference unsaved rows. The API rejects cycles and moves that exceed three levels.

## Other section templates

Import brands, stores and categories before products. Import variants before prices. Product creation requires an existing catalog image and creates drafts for admin review. Prices use integer minor units. Vendor catalog edits are limited to owned drafts and price updates use the usual offer rules.

Exports stream 500 records at a time. Single-section imports submit batches of up to 25 rows, with a separate transaction for each row. Preview rolls back changes. User and financial records are export-only. Formula-like text is prefixed with an apostrophe for spreadsheet safety.
