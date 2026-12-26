# CostBD homepage controls

This update builds on the CostBD Homepage source and the Laravel upload fix. Existing settings in homepage_settings are reused. No new migrations are required for that release. Keep the existing Laravel .env, vendor, uploads and database. Back up the files you replace and merge any custom changes.

## Shared hosting

1. Extract the Laravel patch into the folder containing artisan (public_html/api on your existing setup). Merge the app and config directories. From that folder run php artisan optimize:clear.
2. Extract the public_html ZIP into the main costbd.com document root. Keep the api folder intact. Preserve custom Apache directives when merging .htaccess. This build uses the existing api.costbd.com proxy. Clear cached homepage HTML and refresh the browser.
3. Open /admin and choose Homepage management. Select Automatic or Manual selection, set each limit, then click Save homepage. Open View homepage to review. Set a limit to zero to hide a section. Manual selection with no items does not load automatic replacements. Switch back to automatic to restore the default selection method.
4. Check /api/v1/home for layout.categories and layout.limits if the new controls do not appear. Ensure your hosting does not cache authenticated panel requests.

## How selection works

- Main banner and Side banner use the three existing slide designs. Benefits use the five existing highlights. Choose and order those presets or keep the default order.
- Just Updated Prices uses products with live offers. Today's Price Drops uses active deals. Automatic price drops can fall back to labelled store discounts. Compare Prices needs two live stores on the same variant.
- Shop by Category shows 16 by default, parents first then subcategories by sort order. It includes categories without offers. Choose any category manually. The grid wraps after eight on desktop and four on phones.
- Popular Brands ranks by distinct products with live offers. Top Stores uses active stores. Store coupons are currently valid coupons, earliest expiry first.
- Manual mode displays eligible selections in saved order up to each limit. Search by name or coupon code. The selector lists up to 40 matches at a time. Unavailable selections are skipped. Limits are upper bounds, not generated content. The section positions are fixed.

## Developers

The source ZIP includes the Laravel app, React source, SSR build, shared hosting build and tests. Rebuild with npm ci followed by npm run shared from web. For Docker use the supplied compose.yaml with the original upload volume setting. For a managed production installation use the two release ZIPs above instead of overwriting the whole project.
