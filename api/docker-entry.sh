#!/bin/sh
set -eu
php artisan package:discover --no-ansi
php artisan migrate --force
if [ "${COSTBD_DEMO:-false}" = "true" ]; then
  php artisan db:seed --force
  php artisan db:seed --class=PanelSeeder --force
fi
chown -R www-data:www-data storage bootstrap/cache
mkdir -p /var/www/uploads
chown www-data:www-data /var/www/uploads
chmod 755 /var/www/uploads
(while true; do php artisan alerts:evaluate || true; sleep 300; done) &
exec apache2-foreground
