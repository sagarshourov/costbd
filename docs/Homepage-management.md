# Homepage management

In the admin panel, open Homepage management. Each section supports automatic or manual selection and a display limit. Search by at least two characters, add results, reorder with the arrows and save. A manual section can be left empty. Products must have an eligible offer to appear. Deals also need an active discount. Store cards use the store logo or a built-in icon.

The homepage displays up to eight recently updated products and five active price drops by default. Smaller screens can scroll horizontally. The comparison panel uses available offers for the same variant across multiple stores. The discount badge is calculated from active price drops. Set the Top Stores limit to zero to hide the merchant strip.

The starter category tree provides shortcuts to popular departments and nested entries, including Kitchen Appliances. The All Categories menu follows the hierarchy and display order. The website language switch changes the interface. Custom category names use the stored text unless a matching translation exists.

The main banner, secondary banner, footer skyline, logo and category icons are under `web/public/skin`. Actual products, store counts and prices come from the database. Empty product sections stay hidden.

Set optional `FACEBOOK_URL`, `YOUTUBE_URL`, `INSTAGRAM_URL` and `TIKTOK_URL` to your own HTTPS addresses in the root .env file. Recreate the web service to show these links. Newsletter signup stores unique addresses in `newsletter_subscribers`. Sending newsletters requires a separate email service.
