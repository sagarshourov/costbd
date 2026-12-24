#!/bin/sh
set -eu
cd "$(dirname "$0")"
if [ ! -f .env ]; then echo 'Run sh start.sh first.'; exit 1; fi
if grep -q '^COSTBD_DEMO=false' .env; then echo 'Demo logins disabled. Use php artisan panel:admin to provision your first administrator.'; exit 0; fi
base=$(sed -n 's/^SITE_URL=//p' .env)
echo 'Private local demo logins. Keep this terminal output private.'
for role in admin vendor customer; do
    key=$(printf '%s' "$role" | tr '[:lower:]' '[:upper:]')
    pw=$(sed -n "s/^DEMO_${key}_PASSWORD=//p" .env |tail -1)
    printf '%s/%s   %s@costbd.test   %s\n' "${base:-http://localhost:8080}" "$role" "$role" "$pw"
done
