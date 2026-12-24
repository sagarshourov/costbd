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
        printf 'COSTBD_DEMO=true\nWEB_PORT=8080\nAPI_PORT=8010\nSITE_URL=http://localhost:8080\n'
    } > .env
fi
chmod 600 .env
if ! grep -q '^COSTBD_DEMO=false' .env; then
    for role in ADMIN VENDOR CUSTOMER; do
        key="DEMO_${role}_PASSWORD"
        if ! grep -q "^$key=." .env; then
            secret=$(openssl rand -hex 12)
            printf '\n%s=%s\n' "$key" "$secret" >> .env
        fi
    done
fi
docker compose up -d --build --wait --wait-timeout 240
echo "CostBD ready at $(sed -n 's/^SITE_URL=//p' .env)"
if [ "${CI:-}" != "true" ]; then sh accounts.sh; fi
