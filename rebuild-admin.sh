#!/bin/sh
set -eu
cd "$(dirname "$0")"
test -f .env || { echo "Run this from your existing CostBD project with its original .env file."; exit 1; }
grep -q 'admin-summary' web/src/Portal.jsx && grep -q 'admin-summary' api/routes/web.php || { echo "Extract the entire update over the current api and web folders."; exit 1; }
docker compose build --no-cache api web
docker compose up -d --no-deps --force-recreate --wait --wait-timeout 240 api web
sh verify-admin.sh
