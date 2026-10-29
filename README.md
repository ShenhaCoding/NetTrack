# NetTrack
A Web-Based Network Device Monitoring System

NetTrack helps a network administrator keep track of every network device in an organization:
add devices, view and update their details, search them, and see the whole network at a glance on a dashboard.
Device status can be set by hand or checked **automatically** with ping.

Built with plain **HTML, CSS, JavaScript, PHP 8 and MySQL** (no frameworks), so it runs on XAMPP.

## Folder structure

```
NetTrack/
├── public/                  ← the website (the only folder the browser can open)
│   ├── login.php            Sign in
│   ├── dashboard.php        Summary cards, status chart, recent activity
│   ├── devices.php          Device list: search, filters, View / Delete popups
│   ├── device-form.php      Add Device and Edit Device form
│   ├── device-delete.php    Deletes a device (called by the Delete popup)
│   ├── reports.php          Status over time, devices by type
│   ├── settings.php         About, Accounts, Credits
│   ├── logout.php
│   ├── api/status.php       Live updates for the dashboard (JSON)
│   └── assets/              css/, js/, img/
├── app/                     ← PHP code shared by the pages
│   ├── bootstrap.php        Loaded first by every page
│   ├── db.php               Database connection
│   ├── auth.php             Login, logout, account settings
│   ├── devices.php          Device queries and form checks
│   ├── activity.php         Recent Activity log
│   ├── monitor.php          Automatic ping checks and status history
│   ├── helpers.php          Small helpers (escaping, messages, CSRF)
│   └── views/               Page layout, sidebar, icons, charts
├── config/config.php        Database and app settings
├── database/
│   ├── schema.sql           Creates the database and tables (import first)
│   └── sample-data.sql      96 demo devices (optional)
├── scripts/check-status.php Runs the ping checks from the command line
├── docker/Dockerfile        PHP + Apache image for Docker
└── docker-compose.yml       Runs everything in Docker with one command
```

**Where do I change things?**

| I want to change… | Edit |
|---|---|
| Colors, spacing, fonts | `public/assets/css/style.css` (colors are at the top) |
| What a page shows | the page in `public/` |
| How devices are saved or searched | `app/devices.php` |
| The sidebar or page header | `app/views/layout-top.php` |
| Device types (Router, Switch…) | `DEVICE_TYPES` in `app/devices.php` |
| Database password, ping timing | `config/config.php` |

## Setup with XAMPP

1. Put this folder in `C:\xampp\htdocs\NetTrack`.
2. Open the XAMPP Control Panel and start **Apache** and **MySQL**.
3. Go to <http://localhost/phpmyadmin> → **Import** → choose `database/schema.sql` → **Go**.
4. Optional: import `database/sample-data.sql` the same way to get 96 demo devices.
5. Open <http://localhost/NetTrack>.

**Default login:** username `admin`, password `admin123`.
Change the password right away in **Settings → Accounts**.

> Your MySQL has a password, or uses a different port? Create `config/config.local.php`:
> ```php
> <?php
> return ['db' => ['password' => 'your-password', 'port' => 3306]];
> ```
> This file is ignored by git, so each teammate can have their own.

**Without XAMPP's Apache** you can also run `php -S localhost:8000 -t public` and open <http://localhost:8000>.

## Setup with Docker (instead of XAMPP)

Install [Docker Desktop](https://www.docker.com/products/docker-desktop/), then in this folder run:

```
docker compose up -d
```

| Open | What |
|---|---|
| <http://localhost:8080> | NetTrack (same default login as above) |
| <http://localhost:8081> | phpMyAdmin (user `nettrack`, password `nettrack`) |

- The database and the 96 sample devices are created automatically the first time.
- Code changes show up right away; just refresh the browser.
- Automatic ping checks run every minute in the background (the `monitor` container).
- Inside Docker, `127.0.0.1` means the container itself, not your PC.

| Command | Does |
|---|---|
| `docker compose down` | Stop NetTrack (your data is kept) |
| `docker compose down -v` | Stop and **delete all data**, so the next start is fresh |
| `docker compose logs -f monitor` | Watch the automatic status checks |

## Automatic status

On the Add/Edit form, the **Status** field has four choices:

| Status | What happens |
|---|---|
| **Automatic (ping)** | NetTrack pings the device about once a minute and sets **Online** or **Offline** by itself |
| Online / Offline | You set it by hand; NetTrack doesn't change it |
| Maintenance | Shown as Maintenance; no ping checks |

How the checks run:

- **While the Dashboard or Devices page is open**, the page asks `api/status.php` every 30 seconds.
  That pings the devices that are due and updates the numbers without reloading.
- **To check even when nobody has NetTrack open**, run the script with Windows Task Scheduler every minute:
  ```
  schtasks /create /sc minute /mo 1 /tn "NetTrack Check" /tr "C:\xampp\php\php.exe C:\xampp\htdocs\NetTrack\scripts\check-status.php"
  ```
  Or keep it running in a terminal: `C:\xampp\php\php.exe scripts\check-status.php --watch`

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

- **"Cannot connect to the database"**: start MySQL in XAMPP, import `database/schema.sql`, and check `config/config.php`.
- **MySQL won't start in XAMPP**: another program is using port 3306 (often Docker or a separate MySQL install).
  Stop that program, or change the port in XAMPP and in `config/config.local.php`.
- **Docker says port 8080 or 8081 is already in use**: change the first number in `docker-compose.yml`
  (for example `"8090:80"`) and open that port instead.
- **Everything shows Offline**: the devices aren't reachable from this computer, or they block ping.

## Team

Group 12: Anna Mhecaella Abante (UI/UX Web Designer), Charmine Gunio (Frontend Developer), Angielyn Ann Luable (Backend Developer).
