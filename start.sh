#!/bin/sh
set -eu
cd "$(dirname "$0")"
docker compose version >/dev/null
if [ ! -f .env ]; then
    command -v openssl >/dev/null || { echo "Install OpenSSL to generate application credentials."; exit 1; }
    umask 077
    {
        printf 'APP_KEY=base64:%s\n' "$(openssl rand -base64 32)"
        printf 'DB_PASSWORD=%s\n' "$(openssl rand -hex 24)"
        printf 'DB_ROOT_PASSWORD=%s\n' "$(openssl rand -hex 24)"
        printf 'WEB_PORT=8080\nAPI_PORT=8010\nSITE_URL=http://localhost:8080\n'
    } > .env
fi
chmod 600 .env
docker compose up -d --build --wait --wait-timeout 240
echo "CostBD ready at $(sed -n 's/^SITE_URL=//p' .env)"
echo "Create your first administrator with docker compose exec api php artisan panel:admin YOUR_EMAIL"
