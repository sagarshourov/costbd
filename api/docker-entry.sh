#!/bin/sh
set -eu
php artisan package:discover --no-ansi
php artisan migrate --force
chown -R www-data:www-data storage bootstrap/cache
mkdir -p /var/www/uploads
chown www-data:www-data /var/www/uploads
chmod 755 /var/www/uploads
(while true; do php artisan alerts:evaluate || true; sleep 300; done) &
php artisan schedule:work --no-interaction &
exec apache2-foreground
