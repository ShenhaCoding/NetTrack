# NetTrack to-do list

NetTrack runs in Docker only (`docker compose up -d --build`, then http://localhost:8080/).
Tick a box (`- [x]`) when an item is done. Size: 🟢 small (an hour or two), 🟡 medium (a day), 🔴 large (several days).

## 1. Fix

- [x] 🟢 **NetTrack stays down after the PC restarts.** All four containers now have `restart: unless-stopped`, so everything comes back when Docker Desktop starts.
- [x] 🟢 **The browser keeps old CSS/JS after an edit.** Apache's headers module is on and `.htaccess` sends `Cache-Control: no-cache`, so a normal refresh shows changes.
- [x] 🟡 **Windows PCs and some printers show Offline even when they're on**, because they block ping. If ping fails, NetTrack now tries the usual ports (`'ports'` in `backend/config/config.php`).
- [ ] 🟢 **A device that gets a new IP from the router shows Offline.** Set a DHCP reservation in the router for each monitored device so its IP never changes. (NetTrack can't find the new IP by MAC address, because Docker can't see MAC addresses.)
- [x] 🟡 **Pages get slower as automatic devices are added.** `status.php` now only reads the saved statuses; the monitor container does all the pinging.
- [x] 🟢 **After logging out, the Back button showed the old dashboard** (from the browser's back-forward cache). The page now checks the session first and goes to the login page.
- [x] 🟢 **A deleted account's changes showed as "System"** (and a manual "marked offline" could look like an alert). Each activity entry now keeps the person's name.
- [x] 🟢 **The sample data was made up.** It's removed: new databases start with no devices, and `backend/scripts/remove-sample-data.php` cleans an older database (your own devices stay). Add your real devices (router, laptop, phone) set to Automatic (ping).

## 2. Test (not checked yet)

- [ ] Add **real devices** on your Wi-Fi with Automatic (ping): the router (`192.168.100.1`), your phone, another laptop. Turn one off and check that it goes Offline within about a minute.
- [ ] Open NetTrack **from your phone** on the same Wi-Fi: `http://192.168.100.162:8080` (allow port 8080 in Windows Firewall if it doesn't load).
- [ ] **Restart the PC** and check that NetTrack comes back by itself (after the restart fix above).
- [ ] Check the **monitor container** is pinging: `docker compose logs -f monitor`.
- [ ] The **Print report** button on Reports.
- [ ] What the pages show when **the database is stopped** (`docker compose stop db`, then `docker compose start db`).
- [ ] **Firefox** (and Safari if someone has a Mac or iPhone).

## 3. Add — most important

- [x] 🔴 **Per-device history and uptime %.** Every status change is saved in `status_changes`. The View popup shows "Online for 3 hrs", the 7-day uptime with a timeline, and the latest changes.
- [x] 🟡 **Uptime in more places:** an Uptime column on the Devices list, and "Least reliable devices" on Reports.
- [x] 🟡 **Offline alerts.** A toast on every page, a red count on the bell in the header (and in the tab title), and an alerts popup.
- [x] 🟡 **Email alerts** when a device goes offline or comes back: each person's own switch in Settings (off by default), at most one email every 10 minutes, and a Mailpit test inbox.
- [x] 🔴 **More than one user.** Settings → Users lists every account with Add, Edit and Delete. Administrators can do everything, Viewers can only look, and the last Administrator can't be deleted.
- [x] 🟡 **Login protection.** 5 wrong passwords lock the login for 15 minutes, 30 minutes without activity signs you out, and only one sign-in per account works (signing in elsewhere signs the older one out, so everyone needs their own account).

## 4. Add — good improvements

- [x] 🟢 **"Phone" and "Laptop" device types**, with their own colours on Reports and Apple, Samsung, Xiaomi and Asus in the Manufacturer suggestions.
- [x] 🔴 **"Scan network" button.** On the Devices page: finds every device that answers on a network and adds new ones with one click. It's patient (4 pings an address, 2 seconds to answer), so sleeping phones and slower networks are found too: a /24 takes about 30 seconds, with a seconds counter. MAC addresses are still typed in by hand.
- [x] 🟢 **Ping response time** (ms) for each device, shown in the list, the View popup, the save message and Scan network.
- [x] 🟡 **Full activity log page.** Activity in the sidebar: every change with search, filters (what, who) and pages.
- [x] 🟡 **Devices list extras:** sort by clicking a column header, choose 10/25/50/100 rows per page, and Delete selected.
- [x] 🟡 **Import and export devices:** Export Excel (the filtered list as an .xlsx file that opens readable, with sized columns, a frozen bold header and filters), Import CSV (all or nothing, with a template) and "Every device as CSV" to copy devices into another NetTrack.
- [x] 🟡 **Reports extras:** 7/30/90-day range, Online/Offline/Maintenance lines with a legend, Download Excel and Print / Save as PDF.

## 5. Clean-up

- [x] 🟢 **Remove the XAMPP leftovers** from `README.md` and the code comments.
- [x] 🟢 **Device types were written in three places.** They're now only in `frontend/src/validation/device-types.json`, which the backend reads too.
- [x] 🟢 **Hide `README.md` and `TODO.md` from the browser.** The root `.htaccess` blocks every `.md` file.
- [x] 🟡 **Automated tests**: 67 tests of the API and the helper functions, with their own database: `docker compose run --rm tests`. GitHub runs them after every push too (green check or red X on each commit).
- [x] 🟡 **Ready for a real server** (`deploy` branch, see `DEPLOY.md`): https with Caddy at nettrack.duckdns.org, long random passwords in `deploy/.env`, only https open to the internet, the https-only sign-in cookie, no version numbers or frames, a nightly database backup, and **Checks paused per network** when the server can't reach a network (only that network pauses).
- [ ] 🟢 **Put it online**: create the server (Oracle or Azure), DuckDNS and Tailscale, then follow `DEPLOY.md`.
- [x] 🟢 **Short page addresses:** `/login`, `/devices`, `/reports`, ... instead of `/frontend/public/devices.html`. The old long addresses jump to the short ones. After pulling it, rebuild once: `docker compose up -d --build`.
- [ ] 🟢 **Maybe later:** a custom 404 page.

## Suggested order

1. **Test** with real devices first, so you know what really happens on your network.
2. ~~The quick fixes: restart policy, cache header, XAMPP clean-up, Phone/Laptop types and the port check.~~ Done.
3. ~~History and uptime %, then offline alerts~~ Done.
4. ~~Login protection, then more than one user~~ Done.
5. Everything else, as time allows.
