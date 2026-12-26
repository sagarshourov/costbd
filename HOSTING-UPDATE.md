# CostBD frontend update

For Apache shared hosting, back up public_html including .htaccess and proxy.php. Merge the contents of web/public_html into the public web root. Preserve custom hosting directives, unrelated files and uploads. The included PHP proxy assumes https://api.costbd.com, PHP 8 with cURL, and Apache rewrite support. Keep the existing Google-enabled Laravel API on that subdomain. No new database changes are needed for this frontend release. Clear cached HTML after deployment.

To rebuild from web run npm ci then npm run shared. For Node use npm run build then npm start. For Docker rebuild the web service. Public paths are /privacy-policy and /terms-of-service. The shared build generates both pages with readable HTML even without JavaScript. The loading screen appears during client-side startup. Server-rendered storefronts can display content immediately.

Before publishing verify support@costbd.com, the date, handling of data, seller policies and transaction terms. Edit web/src/Legal.jsx and rebuild if needed. These are draft texts for business review.
