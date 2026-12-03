#!/usr/bin/env bash
# Saves a copy of the NetTrack database in deploy/backups (DEPLOY.md, "Backups").
# setup.sh runs it every day at 2:30 server time (cloud servers use UTC: 10:30 AM in the Philippines).
# Run it yourself before a big change:   bash deploy/backup.sh
# Keeps the newest 14 copies.
#
# On Saturdays and Sundays it also emails the copy to BACKUP_EMAIL (deploy/.env, set by
# email-setup.sh), so one copy is safe even if the server is lost. Email it now:
#   bash deploy/backup.sh --email
# What happened is written to deploy/backups/backup.log.

set -euo pipefail
cd "$(dirname "$0")"

mkdir -p backups
chmod 700 backups # the copies hold the accounts too
log() { echo "$*"; echo "$(date '+%Y-%m-%d %H:%M')  $*" >>backups/backup.log; }
env_value() { grep -m1 "^$1=" .env 2>/dev/null | cut -d= -f2- || true; }

file="backups/nettrack-$(date '+%Y-%m-%d-%H%M').sql.gz"
docker compose exec -T db sh -c 'mariadb-dump -u root -p"$MARIADB_ROOT_PASSWORD" --single-transaction nettrack' |
    gzip >"$file"

# shellcheck disable=SC2012
ls -1t backups/nettrack-*.sql.gz | tail -n +15 | xargs -r rm --
log "Saved $file ($(du -h "$file" | cut -f1))"

# Saturday (6) and Sunday (7), or --email: send it away from the server too
if [[ ${1:-} == --email || $(date +%u) -ge 6 ]]; then
    to=$(env_value BACKUP_EMAIL)
    if [[ -z $(env_value MAIL_HOST) || -z $to ]]; then
        log "Not emailed: no email account or BACKUP_EMAIL yet (run: bash deploy/email-setup.sh)"
    elif sent=$(docker compose exec -T app php backend/scripts/email-backup.php "$to" "deploy/$file" </dev/null 2>&1); then
        log "$sent"
    else
        log "Emailing it failed: $sent"
        exit 1
    fi
fi
