#!/usr/bin/env bash
# Turns on NetTrack's emails on the server (DEPLOY.md, "Emails and weekend backups"): alert emails,
# and on Saturdays and Sundays a copy of the database backup.
# Run it in the NetTrack folder:   bash deploy/email-setup.sh
#
# You need a Gmail account with 2-Step Verification and an app password for it (DEPLOY.md says
# how). Run it again to change the account; the rest of deploy/.env stays as it is.

set -euo pipefail
cd "$(dirname "$0")" # the deploy folder

title() { printf '\n\033[1m%s\033[0m\n' "$*"; }
fail() { printf '\n\033[31m%s\033[0m\n' "$*" >&2; exit 1; }

# Hidden answers: some terminals wrap pasted text in invisible codes ("bracketed paste").
# Ask the terminal not to, and remove them if they still come.
[[ -t 1 ]] && printf '\033[?2004l'
read_hidden() { # read_hidden "Question: " -> $REPLY
    read -rsp "$1"
    echo
    REPLY=${REPLY//$'\e[200~'/}
    REPLY=${REPLY//$'\e[201~'/}
}

# A value from deploy/.env (only reads that one line; .env isn't run as a script)
env_value() { grep -m1 "^$1=" .env | cut -d= -f2- || true; }

# Change a line of deploy/.env, or add it. cat > .env keeps the file's owner and mode (600).
set_env() { # set_env NAME value
    local tmp
    tmp=$(mktemp)
    NAME=$1 VALUE=$2 awk '
        index($0, ENVIRON["NAME"] "=") == 1 { print ENVIRON["NAME"] "=" ENVIRON["VALUE"]; found = 1; next }
        { print }
        END { if (!found) print ENVIRON["NAME"] "=" ENVIRON["VALUE"] }' .env >"$tmp"
    cat "$tmp" >.env
    rm -f "$tmp"
}

[[ -f .env ]] || fail "deploy/.env is missing. Run deploy/setup.sh first."
docker info >/dev/null 2>&1 ||
    fail "Docker needs sudo for you. Sign out of the server and in again, or run:  sudo bash deploy/email-setup.sh"

email='^[^@[:space:]]+@[^@[:space:]]+\.[A-Za-z]+$'

title "1/3  The Gmail account that sends the emails"
current=$(env_value MAIL_USERNAME)
read -rp "Gmail address${current:+ [$current]}: " gmail
gmail=${gmail// /}
gmail=${gmail:-$current}
[[ $gmail =~ $email ]] || fail "\"$gmail\" isn't an email address like nettrack.group12@gmail.com."

echo
echo "Paste its app password (myaccount.google.com/apppasswords, 16 letters). It isn't shown while you paste."
echo "If Ctrl+V doesn't paste here, right-click or press Ctrl+Shift+V."
[[ -n $(env_value MAIL_PASSWORD) && $gmail == "$current" ]] && echo "Press Enter without pasting to keep the saved one."
read_hidden "App password: "
password=${REPLY//[[:space:]]/} # Google shows it as "abcd efgh ijkl mnop"
if [[ -z $password && $gmail == "$current" ]]; then
    password=$(env_value MAIL_PASSWORD)
fi
[[ -n $password ]] || fail "Nothing was pasted. Run it again and paste with right-click or Ctrl+Shift+V."
[[ $password =~ ^[A-Za-z]{16}$ ]] ||
    fail "An app password is 16 letters (got ${#password} characters). Make one at myaccount.google.com/apppasswords
(it needs 2-Step Verification), not your normal Gmail password."
echo "App password received (ends with ...${password: -2})."

title "2/3  Where the weekend backups go"
echo "Every Saturday and Sunday that day's backup is emailed here (2:30 server time = 10:30 AM in the Philippines)."
saved=$(env_value BACKUP_EMAIL)
read -rp "Email address [${saved:-$gmail}]: " backup
backup=${backup// /}
backup=${backup:-${saved:-$gmail}}
[[ $backup =~ $email ]] || fail "\"$backup\" isn't an email address."

set_env MAIL_HOST smtp.gmail.com
set_env MAIL_PORT 587
set_env MAIL_SECURE tls
set_env MAIL_USERNAME "$gmail"
set_env MAIL_PASSWORD "$password"
set_env MAIL_FROM "$gmail"
set_env BACKUP_EMAIL "$backup"
unset password REPLY
echo "Saved in deploy/.env."

title "3/3  Restarting NetTrack and sending a test email"
docker compose up -d --wait # app and monitor start again with the new settings
if ! docker compose exec -T app php backend/scripts/send-test-email.php "$backup" </dev/null; then
    fail "Check the Gmail address and the app password, then run it again:  bash deploy/email-setup.sh
\"refused the username or password\" = a wrong app password, or 2-Step Verification is off."
fi

echo
read -rp "Email tonight's backup now too, to see that it arrives? [Y/n] " answer
if [[ ! ${answer:-} =~ ^[Nn] ]]; then
    bash backup.sh --email
fi

title "Emails are on."
echo "Last step, in NetTrack (each teammate in their own account):"
echo "  Settings -> Accounts: put your real email address, save, then turn on Email alerts."
echo "  (Send a test email there checks that it reaches you.)"
