#!/usr/bin/env bash
# Gets the newest NetTrack from GitHub and restarts what changed (DEPLOY.md, "Updating").
# Run it in the NetTrack folder:   bash deploy/update.sh
# The database, deploy/.env and the https certificate stay as they are.

set -euo pipefail
cd "$(dirname "$0")/.."

fail() { printf '\n\033[31m%s\033[0m\n' "$*" >&2; exit 1; }

docker info >/dev/null 2>&1 ||
    fail "Docker needs sudo for you. Sign out of the server and in again (setup.sh gave you access), or run:  sudo bash deploy/update.sh"

echo "Getting the newest code from GitHub..."
if [[ $EUID -eq 0 && -n ${SUDO_USER:-} ]]; then
    sudo -u "$SUDO_USER" git pull --ff-only # with your GitHub key, not root's
else
    git pull --ff-only
fi

cd deploy
docker compose build # only app builds; monitor and duckdns use its image
docker compose up -d --remove-orphans --wait
docker compose exec -T app php backend/scripts/migrate.php
if docker compose ps --services --status running | grep -qx caddy; then
    docker compose exec -T caddy caddy reload --config /etc/caddy/Caddyfile
fi
echo "Done: NetTrack is up to date."
