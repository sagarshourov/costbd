# Google sign-in for CostBD customers

The same Continue with Google button supports registration and login on /customer. Admin and vendor access stays unchanged. The button is hidden until the API has all three settings.

## Google Cloud

1. In https://console.cloud.google.com/auth/branding choose a project and configure app branding, contact details and audience. For a public store choose External. Add your testers while testing.
2. Under Clients create a Web application OAuth client. Add the exact frontend callback under Authorized redirect URIs. For local Docker use http://localhost:8080/customer. For production use your real public origin followed by /customer, for example https://shop.example.com/customer. Match scheme, hostname, port, path and trailing slash exactly. Use separate clients for test and production.
3. Request only openid, email and profile. Complete Google's publishing requirements before opening login to customers.

## Install

Back up your database. Keep existing credentials, APP_KEY and uploads. For Docker edit the root .env. For separate Laravel hosting edit api/.env. Replace all placeholders.

    GOOGLE_CLIENT_ID=your-client-id.apps.googleusercontent.com
    GOOGLE_CLIENT_SECRET=your-client-secret
    GOOGLE_REDIRECT_URI=http://localhost:8080/customer

Use your HTTPS callback in production. Keep the secret server-side. Set SESSION_SECURE_COOKIE=true for HTTPS and SESSION_SAME_SITE=lax. Keep the browser on one canonical origin for the entire flow. Do not log authorization query strings. The browser returns to the React customer page, which sends the code and state to Laravel over the existing same-origin panel API. Allow outbound HTTPS to oauth2.googleapis.com and openidconnect.googleapis.com.

### Docker

    docker compose up -d --build api web

The API entrypoint runs migrations. Check docker compose logs api if the button is missing.

### Separate deployment

Deploy the updated Laravel source including the new controller trait and migration. From api run

    composer install --no-dev --optimize-autoloader
    php artisan optimize:clear
    php artisan migrate --force

From web run

    npm ci
    npm run build

Restart the Node server with the new build. The built web/dist is included. Keep the existing same-origin /panel-api proxy and /customer routing. A static assets upload alone cannot run this SSR application.

## Verification

- Open /customer in a private window. Choose Continue with Google. A new verified Google identity creates one customer. Sign out and repeat to check the same account opens.
- For an existing password customer sign in normally. Choose Profile, enter the current password under Connect Google and select the Google account with the same email. Matching email alone never signs in to an existing account.
- Google-only customers can set an optional first password in Profile within 10 minutes of Google sign-in. This enables password login and two-factor setup. Once enabled the CostBD two-factor challenge also applies to Google login.
- If Google reports redirect_uri_mismatch compare the registered callback with GOOGLE_REDIRECT_URI. If state expires check session cookies, the public hostname and proxy configuration. Start again after 10 minutes.
- Do not roll back the Google columns while Google-only customers still need access.

Automated checks use simulated Google responses and SQLite. Run php vendor/bin/phpunit --filter GoogleCustomerTest from api to repeat them.
