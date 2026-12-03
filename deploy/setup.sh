#!/usr/bin/env bash
# Turns a new Ubuntu 24.04 server into the NetTrack server (DEPLOY.md, step 5).
# Run it in the NetTrack folder:   sudo bash deploy/setup.sh
#
# It installs Docker, makes deploy/.env (the address and long random passwords), starts NetTrack
# with https, asks for the admin password, turns on a daily database backup and, if you want,
# installs Tailscale. Safe to run again: it keeps deploy/.env and the database.
# A new admin password on a later run:   sudo bash deploy/setup.sh --admin-password

set -euo pipefail

cd "$(dirname "$0")" # the deploy folder
NETTRACK_DIR=$(cd .. && pwd)

title() { printf '\n\033[1m%s\033[0m\n' "$*"; }
fail() { printf '\n\033[31m%s\033[0m\n' "$*" >&2; exit 1; }

# Hidden answers (token, passwords): some terminals wrap pasted text in invisible codes
# ("bracketed paste"). Ask the terminal not to, and remove them if they still come.
[[ -t 1 ]] && printf '\033[?2004l'
read_hidden() { # read_hidden "Question: " -> $REPLY
    read -rsp "$1"
    echo
    REPLY=${REPLY//$'\e[200~'/}
    REPLY=${REPLY//$'\e[201~'/}
}

[[ $EUID -eq 0 ]] || fail "Run it with sudo:  sudo bash deploy/setup.sh"
# shellcheck disable=SC1091
[[ -f /etc/os-release ]] && . /etc/os-release
[[ ${ID:-} == ubuntu ]] || fail "This script is for Ubuntu 24.04. This server runs ${PRETTY_NAME:-something else}."

# The normal account you signed in with (ubuntu on Oracle, azureuser on Azure)
USER_NAME=${SUDO_USER:-root}

title "1/7  Docker"
if command -v docker >/dev/null && docker compose version >/dev/null 2>&1; then
    echo "Docker is already installed."
else
    apt-get update
    apt-get install -y docker.io docker-compose-v2
fi
systemctl enable --now docker
if [[ $USER_NAME != root ]]; then
    usermod -aG docker "$USER_NAME" # docker without sudo, after you sign in again
fi

title "2/7  Memory"
memory_mb=$(free -m | awk '/^Mem:/ {print $2}')
if ((memory_mb < 2000)) && [[ -z $(swapon --show) ]]; then
    echo "Only $memory_mb MB of memory: adding 2 GB of swap (extra memory on the disk)."
    fallocate -l 2G /swapfile
    chmod 600 /swapfile
    mkswap /swapfile >/dev/null
    swapon /swapfile
    grep -q '^/swapfile ' /etc/fstab || echo '/swapfile none swap sw 0 0' >>/etc/fstab
elif [[ -n $(swapon --show) ]]; then
    echo "$memory_mb MB of memory plus $(swapon --show --noheadings | awk 'NR == 1 {print $3}') of swap: enough."
else
    echo "$memory_mb MB of memory: enough."
fi

title "3/7  Web ports"
# Oracle's Ubuntu blocks everything except SSH (/etc/iptables/rules.v4): allow http and https.
# The cloud's own firewall has to allow them too (DEPLOY.md, step 1).
RULES=/etc/iptables/rules.v4
if [[ -f $RULES ]] && grep -q -- '-A INPUT -j REJECT' "$RULES"; then
    for rule in "-p tcp -m state --state NEW -m tcp --dport 80 -j ACCEPT" \
        "-p tcp -m state --state NEW -m tcp --dport 443 -j ACCEPT" \
        "-p udp -m udp --dport 443 -j ACCEPT"; do
        grep -qF -- "-A INPUT $rule" "$RULES" || sed -i "/-A INPUT -j REJECT/i -A INPUT $rule" "$RULES"
        # shellcheck disable=SC2086
        if ! iptables -C INPUT $rule 2>/dev/null; then
            line=$(iptables -L INPUT --line-numbers -n | awk '$2 == "REJECT" {print $1; exit}')
            iptables -I INPUT "${line:-1}" $rule
        fi
    done
    echo "Opened ports 80 and 443 (http and https)."
else
    echo "Nothing to open on this server."
fi

title "4/7  Settings (deploy/.env)"
first_time=false
if [[ -f .env ]]; then
    echo "deploy/.env is already there: keeping its address and passwords."
else
    if docker volume inspect nettrack-server_db-data >/dev/null 2>&1; then
        fail "The NetTrack database already exists, but deploy/.env (its passwords) is gone.
Put the old deploy/.env back, or delete the database with:  cd deploy && docker compose down -v"
    fi
    first_time=true

    read -rp "Website address [nettrack.duckdns.org]: " domain
    domain=${domain:-nettrack.duckdns.org}
    [[ $domain =~ ^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$ && $domain == *.* ]] ||
        fail "\"$domain\" isn't a website address like nettrack.duckdns.org."

    profiles=caddy
    duckdns_token=
    if [[ $domain == *.duckdns.org ]]; then
        profiles=caddy,duckdns
        echo "Paste your DuckDNS token (duckdns.org, top of the page). It isn't shown while you paste."
        echo "If Ctrl+V doesn't paste here, right-click or press Ctrl+Shift+V."
        read_hidden "DuckDNS token: "
        # Keep only the token itself, also when the word "token" or spaces were copied along
        duckdns_token=$(grep -oiE '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}' <<<"$REPLY" | head -1 | tr 'A-F' 'a-f' || true)
        if [[ -z $duckdns_token ]]; then
            [[ -z $REPLY ]] && fail "Nothing was pasted. Run the setup again and paste with right-click or Ctrl+Shift+V."
            fail "That doesn't look like a DuckDNS token (it should be like a1b2c3d4-1234-5678-9abc-def012345678; got ${#REPLY} characters)."
        fi
        echo "Token received (ends with ...${duckdns_token: -4})."
    fi

    echo
    echo "With your router's address, NetTrack notices when it can't reach your network"
    echo "(\"Checks paused\") instead of marking every device Offline."
    echo "More networks? Their routers too, separated by commas: 192.168.100.1,192.168.1.1"
    read -rp "Router address, e.g. 192.168.100.1 (empty = skip): " network_check
    network_check=${network_check// /} # "a, b" -> "a,b"
    ip='[0-9]{1,3}(\.[0-9]{1,3}){3}'
    if [[ -n $network_check && ! $network_check =~ ^$ip(,$ip)*$ ]]; then
        fail "\"$network_check\" isn't an IP address like 192.168.100.1 (or several, separated by commas)."
    fi

    (
        umask 077
        cat >.env <<EOF
# NetTrack server settings, made by deploy/setup.sh on $(date '+%Y-%m-%d').
# Private: don't share this file or put it in git. What each line means: .env.example
DOMAIN=$domain
COMPOSE_PROFILES=$profiles
DUCKDNS_TOKEN=$duckdns_token
DB_PASSWORD=$(openssl rand -hex 24)
DB_ROOT_PASSWORD=$(openssl rand -hex 24)
NETWORK_CHECK=$network_check
MAIL_HOST=
MAIL_PORT=587
MAIL_SECURE=tls
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM=
BACKUP_EMAIL=
CLOUDFLARE_TUNNEL_TOKEN=
EOF
    )
    chown "$USER_NAME" .env
    echo "Made deploy/.env (only $USER_NAME can read it)."
fi

title "5/7  Starting NetTrack (the first time takes a few minutes)"
docker compose build # only app builds; monitor and duckdns use its image
docker compose up -d --wait
docker compose exec -T app php backend/scripts/migrate.php >/dev/null
echo "NetTrack is running."

title "6/7  Admin password"
# Still admin123 from schema.sql (also after a setup that stopped halfway)? Then ask for a new one.
default_password=false
if docker compose exec -T app php -r 'require "backend/src/bootstrap.php";
    $hash = db()->query("SELECT password_hash FROM users WHERE username = '"'"'admin'"'"'")->fetchColumn();
    exit($hash && password_verify("admin123", $hash) ? 0 : 1);'; then
    default_password=true
fi
if $first_time || $default_password || [[ ${1:-} == --admin-password ]]; then
    echo "Choose the password of the admin account (at least 8 characters; it isn't shown)."
    while true; do
        read_hidden "Admin password: "
        password=$REPLY
        read_hidden "Type it again:  "
        again=$REPLY
        if ((${#password} < 8)); then
            echo "Use at least 8 characters."
        elif [[ $password != "$again" ]]; then
            echo "The two don't match. Try again."
        else
            break
        fi
    done
    printf '%s\n' "$password" | docker compose exec -T app php backend/scripts/set-password.php admin
    unset password again
else
    echo "Keeping the admin password. (A new one: sudo bash deploy/setup.sh --admin-password)"
fi

title "7/7  Daily backup and Tailscale"
# A copy of the database every day at 2:30 server time (UTC on cloud servers), in deploy/backups (backup.sh keeps 14)
echo "30 2 * * * $USER_NAME bash $NETTRACK_DIR/deploy/backup.sh >/dev/null 2>&1" >/etc/cron.d/nettrack-backup
echo "Daily database backup: on (deploy/backups). Emails and weekend backup copies: bash deploy/email-setup.sh"

# Tailscale lets this server reach the devices in your own network (DEPLOY.md, step 6)
if command -v tailscale >/dev/null; then
    echo "Tailscale is already installed."
    tailscale set --accept-routes 2>/dev/null || true
else
    read -rp "Install Tailscale now, to check the devices in your own network? [Y/n] " answer
    if [[ ! ${answer:-} =~ ^[Nn] ]]; then
        curl -fsSL https://tailscale.com/install.sh | sh
        echo
        echo "Open the link below and sign in with your group's Tailscale account:"
        tailscale up --accept-routes --hostname nettrack-server
    else
        echo "Skipped. Later: DEPLOY.md, step 6."
    fi
fi

domain=$(grep '^DOMAIN=' .env | cut -d= -f2)
title "Done. NetTrack: https://$domain"
cat <<EOF
- The first visit can take a minute while Caddy gets the https certificate.
- Sign in as admin with the password you chose.
- Sign out of this server and in again, so docker works without sudo.
- See what NetTrack is doing:  cd $NETTRACK_DIR/deploy && docker compose logs -f
- Get the newest code later:   bash $NETTRACK_DIR/deploy/update.sh
EOF
