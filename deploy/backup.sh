#!/usr/bin/env bash
# Saves a copy of the NetTrack database in deploy/backups (DEPLOY.md, "Backups").
# setup.sh runs it every night; run it yourself before a big change:   bash deploy/backup.sh
# Keeps the newest 14 copies.

set -euo pipefail
cd "$(dirname "$0")"

mkdir -p backups
chmod 700 backups # the copies hold the accounts too
file="backups/nettrack-$(date '+%Y-%m-%d-%H%M').sql.gz"

docker compose exec -T db sh -c 'mariadb-dump -u root -p"$MARIADB_ROOT_PASSWORD" --single-transaction nettrack' |
    gzip >"$file"

# shellcheck disable=SC2012
ls -1t backups/nettrack-*.sql.gz | tail -n +15 | xargs -r rm --
echo "Saved $file"
