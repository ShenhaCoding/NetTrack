# NetTrack
A Web-Based Network Device Monitoring System

NetTrack helps a network administrator keep track of every network device in an organization:
add devices, view and update their details, search them, and see the whole network at a glance on a dashboard.
Device status can be set by hand or checked **automatically** with ping.

Built with plain **HTML, CSS, JavaScript, PHP 8 and MySQL** (no frameworks, no build step), and runs in **Docker**.
The pages are plain HTML files; JavaScript asks the PHP backend for the data as JSON.

**New to NetTrack?** [docs/USER-GUIDE.md](docs/USER-GUIDE.md) shows every page with screenshots, and a diagram of how
the online site reaches your home networks. [docs/ADD-A-NETWORK.md](docs/ADD-A-NETWORK.md) adds another network (a
teammate's home, the school lab) step by step, with a Tailscale account for that person.

## Folder structure

```
NetTrack/
├── .github/workflows/tests.yml  GitHub runs the automated tests after every push
├── frontend/                  ← everything the browser loads
│   ├── public/                the pages, each at a short address: login.html is /login
│   │   ├── login.html         Sign in
│   │   ├── dashboard.html     Summary cards, status chart, recent activity
│   │   ├── devices.html       Device list: search, filters, sorting, Delete selected, View / Delete popups
│   │   ├── device-form.html   Add Device, and Edit Device (/device-form?id=5)
│   │   ├── reports.html       Status over time (7/30/90 days), devices by type, least reliable devices
│   │   ├── activity.html      Every change, with search, filters and pages
│   │   └── settings.html      About, Accounts, Users (administrators), Credits (/settings?tab=users)
│   └── src/                   JavaScript modules, styles and images
│       ├── pages/             one script per page (login.js, devices.js, …)
│       ├── components/        shared pieces: layout (sidebar, header, account popup), alerts bell, icons,
│       │                      popups, ⋯ menu, messages, cards, charts, page links, form helpers
│       ├── services/api.js    talks to backend/api/
│       ├── auth/session.js    sign in, sign out, "who is signed in?"
│       ├── context/user.js    the signed-in user, shared by the whole page
│       ├── hooks/             live-status.js and alerts.js: ask the server again every 30 seconds
│       ├── validation/        form checks (device.js, account.js), same rules as the backend
│       ├── routes/index.js    links to every page
│       ├── utils/html.js      builds HTML safely (escapes text from the database)
│       ├── styles/style.css   all the styles
│       └── assets/logo.svg
├── backend/                   ← all the PHP
│   ├── api/                   the only PHP the browser can open; every answer is JSON
│   │   ├── auth.php           who is signed in, sign in, sign out
│   │   ├── devices.php        list, view, add, edit, delete devices
│   │   ├── status.php         live numbers (the monitor container does the pinging)
│   │   ├── reports.php        data for the Reports page
│   │   ├── activity.php       the Activity page: every change, searchable
│   │   ├── scan.php           Scan network (administrators only)
│   │   ├── account.php        save your own profile, change your password
│   │   ├── users.php          every account: add, edit, delete (administrators only)
│   │   └── alerts.php         alerts for the bell in the page header, and whether the checks are paused
│   ├── src/                   PHP code the API uses (database, login, devices, activity, history, ping checks)
│   ├── config/config.php      app settings (ping timing, ports to try)
│   └── scripts/
│       ├── check-status.php   the ping checks the monitor container runs every minute
│       ├── migrate.php        brings an existing database up to date
│       ├── set-password.php   gives an account a new password from the command line
│       └── remove-sample-data.php  removes the old made-up sample devices (once per computer)
├── databased/
│   ├── schema/
│   │   └── schema.sql         creates the database and tables (a new database)
│   └── migrations/            changes for databases made before them (run by migrate.php)
├── deploy/                    ← NetTrack on a server (see DEPLOY.md): its Docker file, Caddy (https),
│                              setup.sh, update.sh, backup.sh, email-setup.sh. Not used on your laptop.
├── docker/                    Dockerfile + Apache settings
├── docker-compose.yml         runs everything in Docker with one command
├── DEPLOY.md                  how to put NetTrack online
├── docs/                      USER-GUIDE.md (every page with screenshots) and its images, ADD-A-NETWORK.md (Tailscale)
├── tests/                     automated tests (docker compose run --rm tests)
└── .htaccess                  short page addresses, and what the browser may open
```

The browser can only open `frontend/` and `backend/api/`. `backend/src`, `backend/config`, `backend/scripts`,
`databased`, `deploy`, `docker` and `tests` each have an `.htaccess` with `Require all denied`, and the root `.htaccess`
blocks `docker-compose.yml`, `.env` files and the notes (`README.md`, `TODO.md`, `DEPLOY.md`). It also tells
browsers never to show NetTrack inside another website's frame.

**Page addresses.** Every page has a short address: `/login`, `/dashboard`, `/devices`, `/device-form`,
`/reports`, `/activity` and `/settings` (e.g. `http://localhost:8080/devices?status=offline`). The root
`.htaccess` shows the page file for each one (`/devices` shows `frontend/public/devices.html`), opening the site
itself goes to `/login`, and the old long addresses (`/frontend/public/devices.html`) jump to the short ones, so
old bookmarks still work. The pages load their styles and scripts with full paths (`/frontend/src/...`) so they
work at a short address. A new page needs its name in `.htaccess` and in `frontend/src/routes/index.js`. This uses
Apache's rewrite module, turned on in `docker/Dockerfile`: after pulling this change, rebuild once with
`docker compose up -d --build`.

**Where do I change things?**

| I want to change… | Edit |
|---|---|
| Colors, spacing, fonts | `frontend/src/styles/style.css` (colors are at the top) |
| What a page shows | the page in `frontend/public/` and its script in `frontend/src/pages/` |
| The sidebar, page header or account popup | `frontend/src/components/layout.js` |
| Page addresses (`/devices`) | `.htaccess` (root) and `frontend/src/routes/index.js` |
| How devices are saved or searched | `backend/src/devices.php` and `backend/api/devices.php` |
| Device types (Router, Phone…) | `frontend/src/validation/device-types.json`: name, name on Reports and bar colour. The backend reads the same file |
| Form checks | `backend/src/` (always checked) and `frontend/src/validation/` (checked first, in the browser) |
| Ping timing, ports tried when ping is blocked | `backend/config/config.php` |
| Wrong-password lock, idle sign-out | `'login'` in `backend/config/config.php` |
| Email server for alert emails | `'email'` in `backend/config/config.local.php` (see Email alerts) |
| Roles (Administrator, Viewer) | `ROLES` in `backend/src/auth.php` **and** `frontend/src/validation/account.js` |
| Database password | `docker-compose.yml` (`DB_PASSWORD` and `MARIADB_PASSWORD`) |

## How the frontend talks to the backend

Every page loads its script as an ES module (`<script type="module">`). The script calls
`backend/api/*.php` through `frontend/src/services/api.js` and draws the answer:

| Request | Answer |
|---|---|
| `GET auth.php` | the signed-in user, or `401` (the page then goes to the login page) |
| `POST auth.php?action=login` / `?action=logout` | sign in / sign out (`429` while the login is locked) |
| `GET devices.php?q=&status=&type=&page=&sort=&dir=&per_page=` | one page of the device list (each with its 7-day uptime), with the counts |
| `GET devices.php?id=5` | one device, with its status history and uptime |
| `POST devices.php`, `PUT devices.php?id=5`, `DELETE devices.php?id=5` | add, update, delete |
| `DELETE devices.php?ids=1,2,3` | Delete selected: several devices at once (administrators only, up to 100) |
| `GET devices.php?export=xlsx&q=&status=&type=&sort=&dir=` | Export Excel: an .xlsx file with every matching device |
| `GET devices.php?export=csv` (same filters) | the same as a CSV file, the format Import CSV reads |
| `POST devices.php?action=import {csv}` | Import CSV (administrators only): 422 lists the rows to fix |
| `GET status.php?ids=1,2` | counts, recent activity and the status of devices 1 and 2 |
| `GET reports.php?days=7` | counts per day for 7, 30 or 90 days, the counts by type, and the least reliable devices |
| `GET reports.php?days=30&export=xlsx` | Download Excel: the counts per day as an .xlsx file |
| `GET activity.php?q=&action=&by=&page=` | one page of the Activity list (`by` = `people` or `system`) |
| `GET scan.php`, `POST scan.php {network}` | a suggested network, and the devices that answer on it (administrators only) |
| `POST account.php?action=profile` / `?action=password` | Settings → Accounts |
| `GET alerts.php` | the latest alerts and how many this user hasn't seen |
| `POST alerts.php?action=seen` | the alerts popup was opened: mark them as seen |
| `GET users.php`, `POST users.php`, `PUT users.php?id=5`, `DELETE users.php?id=5` | Settings → Users (administrators only) |

When a form has mistakes the answer is `422` with a message per field: `{"error": "...", "errors": {"ip_address": "..."}}`.
Changes (`POST`, `PUT`, `DELETE`) must be sent as JSON. Together with the `SameSite=Lax` session cookie, this stops
other websites from making changes in NetTrack (CSRF).

## Setup

Install [Docker Desktop](https://www.docker.com/products/docker-desktop/), then in this folder run:

```
docker compose up -d --build
```

| Open | What |
|---|---|
| <http://localhost:8080> | NetTrack |
| <http://localhost:8081> | phpMyAdmin (user `nettrack`, password `nettrack`) |
| <http://localhost:8025> | Mailpit: a test inbox where alert emails show up (nothing is really sent) |

**Default login:** username `admin`, password `admin123`.
Change it in **Settings → Accounts**, and add an account for each teammate in **Settings → Users**.

- The database is created automatically the first time (from `databased/schema/schema.sql`), with no devices:
  add your real ones with **Add Device** or **Scan network**.
- **Still see made-up devices** like *Lab 1 PC-01* or *Switch SW-02*? Your database is from before the sample data
  was removed. Run this once (it lists what it would remove; add `--yes` to remove it). Your own devices stay:
  ```bash
  docker compose exec app php backend/scripts/remove-sample-data.php
  ```
- Code changes show up right away; just refresh the browser.
- Automatic ping checks run every minute in the background (the `monitor` container).
- NetTrack starts again by itself whenever Docker Desktop starts. To have it running after every PC restart,
  turn on **Start Docker Desktop when you sign in** in Docker Desktop's settings.
- Inside Docker, `127.0.0.1` means the container itself, not your PC.
- Always open NetTrack through `http://localhost:8080`. PHP's own `php -S` server ignores `.htaccess`, so it would show the private folders.

| Command | Does |
|---|---|
| `docker compose down` | Stop NetTrack (your data is kept) |
| `docker compose down -v` | Stop and **delete all data**, so the next start is fresh |
| `docker compose logs -f monitor` | Watch the automatic status checks |
| `docker compose logs -f app` | See PHP errors |
| `docker compose up -d --build` | Start again after changing a file in `docker/` |
| `docker compose run --rm tests` | Run the automated tests (see Automated tests) |
| `docker compose exec app php backend/scripts/set-password.php admin` | Give an account a new password (forgot it?) |

> Want different settings on your computer (for example a longer ping wait)? Create `backend/config/config.local.php`:
> ```php
> <?php
> return ['monitor' => ['timeout_ms' => 2000]];
> ```
> This file is ignored by git, so each teammate can have their own.

## Automatic status

On the Add/Edit form, the **Status** field has four choices:

| Status | What happens |
|---|---|
| **Automatic (ping)** | NetTrack pings the device about once a minute and sets **Online** or **Offline** by itself |
| Online / Offline | You set it by hand; NetTrack doesn't change it |
| Maintenance | Shown as Maintenance; no ping checks |

How the checks run:

- **Right after you save** an automatic device, NetTrack pings it and the message says the result (`Ping check: Online.`).
- **While the Dashboard or Devices page is open**, the page asks `backend/api/status.php` every 30 seconds for the
  saved statuses and updates the numbers without reloading. The page doesn't ping anything itself, so it stays fast
  however many automatic devices there are.
- **Even when nobody has NetTrack open**, the `monitor` container checks the devices every minute
  (`docker compose logs -f monitor` shows it).

Good to know:

- Pings only reach devices on the **same network** as the computer running NetTrack.
- **No answer to ping?** Windows PCs and many printers block it. NetTrack then tries the device's usual ports
  (web page, SSH, Windows file sharing and Remote Desktop, printer, iPhone). If one accepts a connection, the device is Online.
  The list is `'ports'` in `backend/config/config.php`. A device that blocks both still shows Offline; use a manual status for it.
- Each device is pinged twice, so one lost packet doesn't mark it Offline.
- **Response time:** each check also saves how fast the device answered (the average of the two pings, or how
  long a port took to accept). It's shown under **Last checked** ("2 mins ago · 12 ms"), in the View popup, in
  the save message ("Ping check: Online (12 ms).") and in the Scan network results. A device that suddenly answers
  much slower than usual often points to a network problem.
- To see automatic checks working right away, add a device with the IP `127.0.0.1` (the NetTrack container itself)
  set to **Automatic (ping)**: it shows Online within a second.

### Checks paused

When NetTrack can't check some devices right now, every page shows a yellow notice under the header, and those
devices keep their last status instead of turning Offline (so no flood of "went offline" alerts):

- **"Checks paused for 192.168.1.x": it can't reach a network.** On a server (see [DEPLOY.md](DEPLOY.md)) NetTrack
  reaches each network through a computer in it. Each minute it first tries the **router of each network**:
  `'network_check'` in `backend/config/config.php`, `NETWORK_CHECK` in `deploy/.env` on the server, separated by
  commas (`192.168.100.1,192.168.1.1`). It asks each router patiently (up to 4 pings, 2 seconds each; one answer is
  enough), so a slow connection that loses a few pings doesn't pause anything. A router that doesn't answer pauses
  **only its own network**: the devices
  whose address starts with the same three numbers. All other networks are checked as usual. A network starts
  again by itself when its router answers, and Activity shows when each one paused and started again. A network
  with no router in the list is always checked. On your laptop `network_check` is empty, so this never happens there.
- **"Checks paused": the checks stopped.** The monitor hasn't run for 3 minutes (for example the `monitor` container
  is stopped), so no device is checked.

## Status history and uptime

Every status change is saved, whether it came from a ping check or from someone editing the device.
Click a device on the **Devices** page to see:

- how long it has had its current status ("Online for 3 hrs, since Today, 11:02 AM")
- its **uptime** over the last 7 days, with a colored timeline (point at a part to see when and for how long)
- its latest status changes and how long each one lasted

The same uptime is in the **Uptime** column of the Devices list. **Reports → Least reliable devices** lists the
devices that went offline in the last 7 days: how many times, for how long in total, and their uptime.

## Devices list

- **Sort:** click a column header (Device, Type, IP address, Location, Status, Last checked); click it again to
  reverse. IP addresses sort by their number, so `192.168.1.2` comes before `192.168.1.10`.
- **Rows:** show 10, 25, 50 or 100 devices per page.
- **Delete selected** (administrators only): tick devices (or the box in the header for the whole page), then
  **Delete selected** asks once, with their names, and deletes them all. If anything fails, none are deleted.

The sort and rows choice are kept in the address bar with the search, so a link shows the same list.

**Two people editing the same device:** the Edit form remembers which version of the device it opened
(`devices.edit_version`, +1 at every save). If someone else saved it in the meantime, Save doesn't overwrite their
change: the form says who changed it and when ("Ana changed this device after you opened it (Today, 3:15 PM)"),
lists and marks what they changed, and offers **Use their version** or **Save mine anyway**.

## Export (Excel) and import (CSV)

- **Export Excel** (everyone) downloads every device that matches the search and filters, in the list's order, as an
  `.xlsx` file: all the details plus the 7-day uptime, last check and response time. It opens readable in Excel and
  Google Sheets, with no columns to widen by hand: each column is as wide as its longest text (at most 60
  characters, for long notes), the bold header row stays at the top while you scroll and has filter buttons, and
  dates, percentages and response times are real dates and numbers. The file is made in `backend/src/xlsx.php`
  (no library needed: an `.xlsx` file is a zip of a few XML files).
- **Import CSV** (administrators) adds many devices at once. Columns: `name`, `type`, `ip_address`, `location`
  (needed) and `mac_address`, `manufacturer`, `notes`, `status` (`auto`, `online`, `offline` or `maintenance`;
  empty = `auto`). Up to 1000 devices. **Download a template** in the popup. **Every device as CSV** (also in the
  popup) downloads all your devices in this format, e.g. to copy them from your own NetTrack into the online one.
- Every row is checked like the Add Device form. If any row has a mistake, **nothing** is imported, and the popup
  lists the rows to fix ("Row 4: Another device already uses this IP address."). Automatic devices get their first
  ping from the monitor within a minute.
- Cells that Excel could run as a formula (starting with `=`, `+`, `-` or `@`) get a `'` in front when exported.

## Scan network

On the **Devices** page, administrators can click **Scan network** to find what's on a network:

1. NetTrack suggests your network (where most of your automatic devices are), e.g. `192.168.100.0/24`.
2. It pings every address (64 at a time), and tries the usual ports for those that block ping. It's
   patient, so sleeping phones and slower networks (like a teammate's network through Tailscale) get
   found too: 4 pings an address and 2 seconds to answer. A `/24` (254 addresses) takes about 30
   seconds, and the popup counts the seconds. To change how patient it is: `SCAN_*` in
   `backend/src/scan.php`.
3. The list shows each device that answered. Ones already in NetTrack show their name; new ones have an
   **Add** button that opens Add Device with the IP filled in.

Only private networks (`10.x`, `172.16–31.x`, `192.168.x`) from `/24` to `/30` can be scanned. The MAC address
still has to be typed in: Docker can't see it.

## Reports

- **Device status over time:** green Online, red Offline and orange Maintenance lines, one point per day. Choose
  **Last 7 days**, **30 days** or **90 days** (kept in the address bar: `/reports?days=30`). Today's numbers
  are at the end of the lines; point at any day to see its date and numbers. The scale fits your devices (0 to 5
  for 4 devices, 0 to 125 for 96), and days before NetTrack saved any numbers are grey with **No history yet**.
  On a phone the chart scrolls sideways inside its card, starting at today.
- **Devices by type:** one bar per type you have, most first, with the count and its share ("3 75%"). A bar's
  length is its share of all devices, so a full bar would mean every device is that type. Types with no devices
  are listed under the bars ("None yet: ..."). Click a type to see those devices on the Devices page.
- **Download Excel** saves the numbers per day (date, total, online, offline, maintenance) as an `.xlsx` file,
  readable without widening columns, like Export Excel.
- **Print / Save as PDF** opens the print window; choose **Save as PDF** there to get a PDF file.
- **Least reliable devices** follows the chosen range too.

## Activity page

**Activity** in the sidebar (or **View all** on the dashboard) lists every change, newest first: devices added,
edited, deleted, status changes and alerts, with who did it (a person, or NetTrack itself). Search the text,
filter by what happened or by who, and move through the pages. The search is kept in the address bar.

**When** keeps the list short: it shows the **last 24 hours** unless you choose the last 3, 7 or 30 days, or
**All time** (to find something older). The 24 hours are `ACTIVITY_DEFAULT_DAYS` in `backend/src/activity.php`
and `DEFAULT_DAYS` in `frontend/src/pages/activity.js`.

Uptime = time online ÷ (time online + time offline). **Maintenance** is planned, so that time isn't counted.
A device's history starts the day it's added. Devices from before this feature start on the day the database was updated.

## Alerts

When the ping checks find that an automatic device **went offline** or **is back online**, every signed-in page shows it:

- a message in the top right corner (red for offline, green for back online)
- a red number on the **bell** in the page header, and the same number in the browser tab title: "(2) Dashboard · NetTrack"
- the bell opens the latest alerts; click one to find that device. Opening it marks the alerts as seen (for your account)

Pages check for new alerts every 30 seconds. Changes someone makes by hand aren't alerts, and neither is a device's
first ping check right after it's added (the save message already tells you).

## Email alerts

Each person can get an email when an automatic device **goes offline** or **comes back online**, so you know even
when nobody has NetTrack open. It's **off by default**: turn it on in **Settings → Accounts → Email alerts**, and
use **Send a test email** to check it works.

Against spam:

- Each person decides for themselves with the switch, and can turn it off any time.
- At most **one email every 10 minutes** per person (`every_minutes`): alerts in between come together in one
  email ("NetTrack: 3 alerts (Office Router went offline, ...)").
- Turning it on doesn't send old alerts, only new ones.

**While testing**, emails go to **Mailpit**, a pretend inbox at <http://localhost:8025>: nothing leaves your PC.

**To send real emails** (for example from a Gmail account), create `backend/config/config.local.php`:

```php
<?php
return ['email' => [
    'host'     => 'smtp.gmail.com',
    'port'     => 587,
    'secure'   => 'tls',
    'username' => 'yourname@gmail.com',
    'password' => 'abcd efgh ijkl mnop',   // a Gmail "app password", not your normal password
    'from'     => 'yourname@gmail.com',
]];
```

For Gmail, turn on **2-Step Verification** in your Google account, then create an **App password**
(Google Account → Security → App passwords) and paste it above. `config.local.php` isn't in git, so the password
stays on your PC. The monitor sends the emails, so also set `'app_url'` if people open NetTrack at another address.

**On the online server**, `bash deploy/email-setup.sh` does this for you (DEPLOY.md, "Emails and weekend backups"):
one team Gmail sends the alerts and also receives a copy of the database backup every Saturday and Sunday.
`php backend/scripts/send-test-email.php you@example.com` sends a test email from the command line.

## Login protection

- **Too many wrong passwords:** after 5 wrong passwords within 15 minutes, that account can't sign in for
  15 minutes, even with the right password. The message says how many tries are left and how long to wait.
  Usernames that don't exist are counted the same way, so the message never tells whether an account exists.
- **Signed out when away:** after 30 minutes without clicks, typing or moving the mouse, you're signed out and the
  login page says why. The 30-second refreshes don't count as activity, so a page left open doesn't keep you signed in.
- **One sign-in per account:** signing in on another browser or device signs the older one out. Its next click
  (or the 30-second refresh) goes to the login page, which says *"You were signed out because your account signed
  in on another browser or device."* So each person needs their own account (Settings → Users), and you can't be
  signed in on your laptop and phone at the same time with the same account. If someone signs in with your
  password, you notice because you get signed out. `users.session_token` keeps the newest sign-in; signing out
  of an older browser doesn't touch it.
- **New password = signed out:** when an administrator gives someone a new password (Users tab), or the server's
  `backend/scripts/set-password.php` does, whoever was signed in as that account is signed out. Changing your own
  password keeps you signed in.
- **Back button after logging out:** the browser may show a page from its memory (the back-forward cache).
  NetTrack hides it until the server confirms someone is signed in, otherwise it goes to the login page.

The numbers are `'login'` in `backend/config/config.php`.

## Users and roles

Administrators manage the accounts in **Settings → Users**: add an account for each teammate, edit it (leave the
password empty to keep it) or delete it.

| Role | Can |
|---|---|
| **Administrator** | Everything: add, edit and delete devices and accounts |
| **Viewer** | Only look: the dashboard, devices, reports and alerts, and their own profile and password |

NetTrack always keeps at least one Administrator: the last one can't be deleted or made a Viewer. You can delete
your own account while another Administrator exists; you're signed out right away. A Viewer doesn't see the Add,
Edit and Delete buttons, and the server refuses those changes from them anyway (`403`).

## Database tables

| Table | What it stores |
|---|---|
| `users` | Accounts that can sign in, their newest sign-in (one per account), the newest alert each one has seen, and their Email alerts switch |
| `devices` | Every device: name, type, IP, MAC, location, manufacturer, notes, status, ping setting, and its edit version (for "someone else changed this device") |
| `activity_logs` | Every add / edit / delete / status change and who did it (the name stays after the account is deleted), for **Recent Activity** |
| `status_changes` | Every status change of every device, for the history and uptime in the **View** popup |
| `status_snapshots` | Device counts for each day, for the **Device status over time** chart |
| `login_attempts` | Wrong passwords of the last day, for locking the login |
| `monitor_state` | One row: when the monitor last ran (**Checks paused** when it stopped) |
| `paused_networks` | The networks whose router doesn't answer, and since when (**Checks paused for 192.168.1.x**) |

### Updating the database

When new code needs a database change, it comes as a file in `databased/migrations/`. After a `git pull`
they apply themselves: the first page you open runs the new files (`databased/.migrated-nettrack` remembers the newest
one, and isn't in git). The `monitor` container also restarts itself within a minute when the code changes, so
it always runs the newest code. To run them by hand: `docker compose exec app php backend/scripts/migrate.php`.

Adding a table or column? Put it in `databased/schema/schema.sql` (for new databases) **and** in a new numbered
file in `databased/migrations/` (for existing ones). Write it so it's safe to run twice:
`CREATE TABLE IF NOT EXISTS`, `ADD COLUMN IF NOT EXISTS`.

## Putting NetTrack online

[DEPLOY.md](DEPLOY.md) puts NetTrack on a free cloud server (Oracle Cloud or Azure for Students) at
**https://nettrack.duckdns.org**, so it stays online when your laptop is off. The server runs the same Docker
containers, with the online settings in `deploy/`:

- `deploy/docker-compose.yml`: only **Caddy** is open to the internet. It gets a free https certificate by itself.
  The website and the database aren't reachable directly, and phpMyAdmin, Mailpit and the tests don't run.
- `deploy/.env`: the address and long random passwords, made by `deploy/setup.sh`. Never in git.
- The sign-in cookie is only sent over https there (`APP_URL` starts with `https://`), and PHP errors go to the
  log instead of the page.
- **Tailscale** on one computer in your network lets the server ping your devices. While that computer is off,
  NetTrack shows **Checks paused** (see Automatic status).
- A database backup every night on the server, and on Saturdays and Sundays a copy by email
  (`deploy/backup.sh`, `deploy/email-setup.sh`).

Nothing changes for your laptop: keep using `docker compose up -d` in the main folder.

## Automated tests

```bash
docker compose run --rm tests
```

This runs every test (70 now) in about 25 seconds and ends with **All 70 tests passed**, or lists the ones that
failed and why. Run it before you push, and always before merging `test` into `main`. The first run takes a
minute longer, because Docker builds the tests container.

- The tests use **their own database**, `nettrack_test`, made fresh from `schema.sql` at every run, so your real
  devices and accounts are never touched. They sign in as `admin` / `admin123` from `schema.sql`.
- `tests/run.php` starts a small web server inside the tests container, then the tests send requests to the API
  the way the pages do and check the answers (status codes, messages, what was saved).
- Only one file: `docker compose run --rm tests php tests/run.php devices` (any part of the file name).

**GitHub runs them too**, after every push and for every pull request (`.github/workflows/tests.yml`). Next to
each commit on GitHub you'll see a green check (all tests passed) or a red X (one failed). Click it, or open the
**Actions** tab, to see which test failed and why. Before merging `test` into `main`, make sure its newest commit
has the green check.

| File | What it tests |
|---|---|
| `tests/auth-test.php` | Sign in and out, wrong passwords and the lock, one sign-in per account, a new password signs out, 401 when nobody is signed in, JSON only (CSRF) |
| `tests/devices-test.php` | Add, edit, delete, 422 for wrong data, the same IP twice, someone else's change while editing (409), search, filters, sorting, pages, the ping after saving, Excel and CSV export, import |
| `tests/reports-test.php` | Dashboard counts, alerts and the bell, Activity, Reports and its Excel file, least reliable devices |
| `tests/users-test.php` | What a Viewer can't do, the account form, the last Administrator, deleting yourself, changing your password, the Email alerts switch |
| `tests/checks-test.php` | Checks paused per network (routers asked patiently, only the unreachable one pauses, starting again, two networks, a device saved there), the monitor stopped, `set-password.php`, the https-only cookie, no emails without `MAIL_HOST` |
| `tests/units-test.php` | Small functions called directly: durations, uptime %, Scan network ranges, CSV and Excel helpers, alert emails, an email with an attached backup, migrations safe to run twice |

To add a test, put it in one of those files (or a new `tests/something-test.php`):

```php
test('A device without a name gets 422', function () {
    $response = admin()->post('devices.php', ['type' => 'Router']);
    expect_status(422, $response);
    same('Enter a device name.', $response->data['errors']['name']);
});
```

`admin()` and `viewer()` are signed-in browsers, `add_device()` and `add_account()` add test data, and the checks are
`same()`, `contains()`, `check()` and `expect_status()` (all in `tests/helpers.php`).

## Troubleshooting

- **"Cannot connect to the database"**: check that the `db` container is running and healthy with `docker compose ps`,
  and look at `docker compose logs db`.
- **Docker says port 8080 or 8081 is already in use**: change the first number in `docker-compose.yml`
  (for example `"8090:80"`) and open that port instead.
- **A page stays empty**: open the browser's developer tools (F12) → Console. The pages are ES modules,
  so they must be opened through `http://localhost:8080`, not by double-clicking the HTML file.
- **Everything shows Offline**: the devices aren't reachable from this computer, or they block ping.

## Team

Group 12: Anna Mhecaella Abante (UI/UX Web Designer), Charmine Gunio (Frontend Developer), Angielyn Ann Luable (Backend Developer).
