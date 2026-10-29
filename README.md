# NetTrack
A Web-Based Network Device Monitoring System

NetTrack helps a network administrator keep track of every network device in an organization:
add devices, view and update their details, search them, and see the whole network at a glance on a dashboard.
Device status can be set by hand or checked **automatically** with ping.

Built with plain **HTML, CSS, JavaScript, PHP 8 and MySQL** (no frameworks, no build step), so it runs on XAMPP.
The pages are plain HTML files; JavaScript asks the PHP backend for the data as JSON.

## Folder structure

```
NetTrack/
├── frontend/                  ← everything the browser loads
│   ├── public/                the pages
│   │   ├── login.html         Sign in
│   │   ├── dashboard.html     Summary cards, status chart, recent activity
│   │   ├── devices.html       Device list: search, filters, View / Delete popups
│   │   ├── device-form.html   Add Device, and Edit Device (device-form.html?id=5)
│   │   ├── reports.html       Status over time, devices by type
│   │   └── settings.html      About, Accounts, Credits (settings.html?tab=accounts)
│   └── src/                   JavaScript modules, styles and images
│       ├── pages/             one script per page (login.js, devices.js, …)
│       ├── components/        shared pieces: layout (sidebar, header, account popup), icons,
│       │                      popups, ⋯ menu, messages, cards, charts, page links, form helpers
│       ├── services/api.js    talks to backend/api/
│       ├── auth/session.js    sign in, sign out, "who is signed in?"
│       ├── context/user.js    the signed-in user, shared by the whole page
│       ├── hooks/live-status.js  refreshes numbers and statuses every 30 seconds
│       ├── validation/        form checks (device.js, account.js), same rules as the backend
│       ├── routes/index.js    links to every page
│       ├── utils/html.js      builds HTML safely (escapes text from the database)
│       ├── styles/style.css   all the styles
│       └── assets/logo.svg
├── backend/                   ← all the PHP
│   ├── api/                   the only PHP the browser can open; every answer is JSON
│   │   ├── auth.php           who is signed in, sign in, sign out
│   │   ├── devices.php        list, view, add, edit, delete devices
│   │   ├── status.php         live numbers + automatic ping checks
│   │   ├── reports.php        data for the Reports page
│   │   └── account.php        save profile, change password
│   ├── src/                   PHP code the API uses (database, login, devices, activity, ping checks)
│   ├── config/config.php      database and app settings
│   └── scripts/check-status.php  runs the ping checks from the command line
├── databased/schema/
│   ├── schema.sql             creates the database and tables (import first)
│   └── sample-data.sql        96 demo devices (optional)
├── docker/                    Dockerfile + Apache settings
├── docker-compose.yml         runs everything in Docker with one command
└── index.html                 sends you to frontend/public/login.html
```

The browser can only open `frontend/` and `backend/api/`. `backend/src`, `backend/config`, `backend/scripts`,
`databased` and `docker` each have an `.htaccess` with `Require all denied`.

**Where do I change things?**

| I want to change… | Edit |
|---|---|
| Colors, spacing, fonts | `frontend/src/styles/style.css` (colors are at the top) |
| What a page shows | the page in `frontend/public/` and its script in `frontend/src/pages/` |
| The sidebar, page header or account popup | `frontend/src/components/layout.js` |
| How devices are saved or searched | `backend/src/devices.php` and `backend/api/devices.php` |
| Device types (Router, Switch…) | `DEVICE_TYPES` in `backend/src/devices.php` **and** `frontend/src/validation/device.js` |
| Form checks | `backend/src/` (always checked) and `frontend/src/validation/` (checked first, in the browser) |
| Database password, ping timing | `backend/config/config.php` |

## How the frontend talks to the backend

Every page loads its script as an ES module (`<script type="module">`). The script calls
`backend/api/*.php` through `frontend/src/services/api.js` and draws the answer:

| Request | Answer |
|---|---|
| `GET auth.php` | the signed-in user, or `401` (the page then goes to the login page) |
| `POST auth.php?action=login` / `?action=logout` | sign in / sign out |
| `GET devices.php?q=&status=&type=&page=` | one page of the device list, with the counts |
| `GET devices.php?id=5` | one device |
| `POST devices.php`, `PUT devices.php?id=5`, `DELETE devices.php?id=5` | add, update, delete |
| `GET status.php?ids=1,2` | counts, recent activity and the status of devices 1 and 2 (`&ping=0` skips the ping checks) |
| `GET reports.php` | the last 7 days and the counts by type |
| `POST account.php?action=profile` / `?action=password` | Settings → Accounts |

When a form has mistakes the answer is `422` with a message per field: `{"error": "...", "errors": {"ip_address": "..."}}`.
Changes (`POST`, `PUT`, `DELETE`) must be sent as JSON. Together with the `SameSite=Lax` session cookie, this stops
other websites from making changes in NetTrack (CSRF).

## Setup with XAMPP

1. Put this folder in `C:\xampp\htdocs\NetTrack`.
2. Open the XAMPP Control Panel and start **Apache** and **MySQL**.
3. Go to <http://localhost/phpmyadmin> → **Import** → choose `databased/schema/schema.sql` → **Go**.
4. Optional: import `databased/schema/sample-data.sql` the same way to get 96 demo devices.
5. Open <http://localhost/NetTrack>.

**Default login:** username `admin`, password `admin123`.
Change the password right away in **Settings → Accounts**.

> Your MySQL has a password, or uses a different port? Create `backend/config/config.local.php`:
> ```php
> <?php
> return ['db' => ['password' => 'your-password', 'port' => 3306]];
> ```
> This file is ignored by git, so each teammate can have their own.

Use Apache (XAMPP or Docker). PHP's own `php -S` server ignores `.htaccess`, so it would show the private folders.

## Setup with Docker (instead of XAMPP)

Install [Docker Desktop](https://www.docker.com/products/docker-desktop/), then in this folder run:

```
docker compose up -d --build
```

| Open | What |
|---|---|
| <http://localhost:8080> | NetTrack (same default login as above) |
| <http://localhost:8081> | phpMyAdmin (user `nettrack`, password `nettrack`) |

- The database and the 96 sample devices are created automatically the first time (from `databased/schema/`).
- Code changes show up right away; just refresh the browser.
- Automatic ping checks run every minute in the background (the `monitor` container).
- Inside Docker, `127.0.0.1` means the container itself, not your PC.

| Command | Does |
|---|---|
| `docker compose down` | Stop NetTrack (your data is kept) |
| `docker compose down -v` | Stop and **delete all data**, so the next start is fresh |
| `docker compose logs -f monitor` | Watch the automatic status checks |
| `docker compose logs -f app` | See PHP errors |

## Automatic status

On the Add/Edit form, the **Status** field has four choices:

| Status | What happens |
|---|---|
| **Automatic (ping)** | NetTrack pings the device about once a minute and sets **Online** or **Offline** by itself |
| Online / Offline | You set it by hand; NetTrack doesn't change it |
| Maintenance | Shown as Maintenance; no ping checks |

How the checks run:

- **Right after you save** an automatic device, NetTrack pings it and the message says the result (`Ping check: Online.`).
- **While the Dashboard or Devices page is open**, the page asks `backend/api/status.php` every 30 seconds.
  That pings the devices that are due and updates the numbers without reloading.
- **To check even when nobody has NetTrack open**, run the script with Windows Task Scheduler every minute:
  ```
  schtasks /create /sc minute /mo 1 /tn "NetTrack Check" /tr "C:\xampp\php\php.exe C:\xampp\htdocs\NetTrack\backend\scripts\check-status.php"
  ```
  Or keep it running in a terminal: `C:\xampp\php\php.exe backend\scripts\check-status.php --watch`

Good to know:

- Pings only reach devices on the **same network** as the computer running NetTrack.
- **Windows PCs block ping** by default (firewall), so they show Offline. Use a manual status for those.
- Each device is pinged twice, so one lost packet doesn't mark it Offline.
- The sample device **NetTrack Host (this PC)** points to `127.0.0.1`, so you can see automatic checks working right away.

## Database tables

| Table | What it stores |
|---|---|
| `users` | Accounts that can sign in |
| `devices` | Every device: name, type, IP, MAC, location, manufacturer, notes, status, ping setting |
| `activity_logs` | Every add / edit / delete / status change, for **Recent Activity** |
| `status_snapshots` | Device counts for each day, for the **Device status over time** chart |

## Troubleshooting

- **"Cannot connect to the database"**: start MySQL in XAMPP, import `databased/schema/schema.sql`, and check `backend/config/config.php`.
- **MySQL won't start in XAMPP**: another program is using port 3306 (often Docker or a separate MySQL install).
  Stop that program, or change the port in XAMPP and in `backend/config/config.local.php`.
- **Docker says port 8080 or 8081 is already in use**: change the first number in `docker-compose.yml`
  (for example `"8090:80"`) and open that port instead.
- **A page stays empty**: open the browser's developer tools (F12) → Console. The pages are ES modules,
  so they must be opened through Apache (`http://…`), not by double-clicking the HTML file.
- **Everything shows Offline**: the devices aren't reachable from this computer, or they block ping.

## Team

Group 12: Anna Mhecaella Abante (UI/UX Web Designer), Charmine Gunio (Frontend Developer), Angielyn Ann Luable (Backend Developer).
