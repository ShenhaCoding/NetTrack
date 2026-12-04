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

## 2. Test

- [x] **Real devices** with Automatic (ping). On the online site, phone1 (a real phone on `192.168.100.x`) is checked every minute: it goes Offline when it sleeps and Online when it wakes, with the alerts in Activity. A device that stopped answering was marked Offline at the next round (9 seconds later; a round runs every minute).
- [ ] Open NetTrack **from your phone**: https://nettrack.duckdns.org (Wi-Fi or mobile data). Sign in, open the menu, Devices and a device's View. (The phone-sized layout works in a phone-sized browser window, but the server logs show no visit from a real phone yet.)
- [ ] **Restart the PC** and check that NetTrack comes back by itself. The containers restart by themselves (`restart: unless-stopped`), but on the laptop that was checked, Docker Desktop's **Start Docker Desktop when you sign in** is off: turn it on (Docker Desktop → Settings → General), then restart and check.
- [x] The **monitor container** is pinging: the server's `docker compose logs monitor` shows a round every minute ("Checked 1 device(s)").
- [x] The **Print report** button on Reports opens the print window, and Save as PDF gives a clean report: no sidebar or buttons, and no card cut in half.
- [x] **The database stopped** (`docker compose stop db`): every page shows "NetTrack can't reach its database right now ... Try again in a minute" (it showed a technical MySQL message before; the details now go to the log). After `docker compose start db` everything works again, still signed in.
- [ ] **Firefox** (and Safari if someone has a Mac or iPhone). Not installed on the laptop that was checked; Edge and Chrome work.

## 3. Add — most important

- [x] 🔴 **Per-device history and uptime %.** Every status change is saved in `status_changes`. The View popup shows "Online for 3 hrs", the 7-day uptime with a timeline, and the latest changes.
- [x] 🟡 **Uptime in more places:** an Uptime column on the Devices list, and "Least reliable devices" on Reports.
- [x] 🟡 **Offline alerts.** A toast on every page, a red count on the bell in the header (and in the tab title), and an alerts popup.
- [x] 🟡 **Email alerts** when a device goes offline or comes back: each person's own switch in Settings (off by default), at most one email every 10 minutes, and a Mailpit test inbox.
- [x] 🔴 **More than one user.** Settings → Users lists every account with Add, Edit and Delete. Administrators can do everything, Viewers can only look, and the last Administrator can't be deleted.
- [x] 🟡 **Login protection.** 5 wrong passwords lock the login for 15 minutes, 30 minutes without activity signs you out, and only one sign-in per account works (signing in elsewhere signs the older one out, so everyone needs their own account).
- [x] 🟢 **"Someone else changed this device" warning.** If a device was saved after you opened its Edit form, Save says who changed it and when, marks what they changed, and offers **Use their version** or **Save mine anyway** (nothing is overwritten by accident).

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
- [x] 🟡 **Automated tests**: 70 tests of the API and the helper functions, with their own database: `docker compose run --rm tests`. GitHub runs them after every push too (green check or red X on each commit).
- [x] 🟡 **Ready for a real server** (`deploy` branch, see `DEPLOY.md`): https with Caddy at nettrack.duckdns.org, long random passwords in `deploy/.env`, only https open to the internet, the https-only sign-in cookie, no version numbers or frames, a nightly database backup, and **Checks paused per network** when the server can't reach a network (only that network pauses).
- [x] 🟢 **Put it online**: https://nettrack.duckdns.org on an Azure for Students server, with DuckDNS, Caddy (https) and Tailscale to both home networks (`DEPLOY.md`).
- [x] 🟡 **Emails and off-server backups:** `deploy/email-setup.sh` sets up one team Gmail that sends the alert emails and receives a copy of the database backup every **Saturday and Sunday** (`deploy/backup.sh`; `bash deploy/backup.sh --email` sends one now). What happened each night is in `deploy/backups/backup.log`.
- [x] 🟢 **Turn the emails on online:** the team Gmail (2-Step Verification and an app password) is set up on the server with `bash deploy/email-setup.sh`, and the first backup was emailed on Dec 4, 2026. Weekend backups go out on their own from now on. For alert emails, each person still sets a real email and turns on **Email alerts** in Settings → Accounts.
- [x] 🟢 **User guide** for the panel: `docs/USER-GUIDE.md`, every page with a screenshot and a diagram of how the online site reaches the home networks.
- [x] 🟢 **Patient router check:** a slow network through Tailscale lost a third of its pings, so its "Checks paused" notice came and went every few minutes. Routers now get up to 4 pings of 2 seconds each (one answer is enough); a computer that's really off still pauses its network at once.
- [x] 🟢 **Add-a-network guide:** `docs/ADD-A-NETWORK.md`, step by step: find the network's numbers, invite the teammate to Tailscale, share and approve the network, add its router to `NETWORK_CHECK`, scan its devices, and what to check when it doesn't work.
- [x] 🟢 **Short page addresses:** `/login`, `/devices`, `/reports`, ... instead of `/frontend/public/devices.html`. The old long addresses jump to the short ones. After pulling it, rebuild once: `docker compose up -d --build`.
- [ ] 🟢 **Maybe later:** a custom 404 page.

## Suggested order

1. ~~**Test** with real devices first~~ Done, except a real phone, restarting the PC and Firefox.
2. ~~The quick fixes: restart policy, cache header, XAMPP clean-up, Phone/Laptop types and the port check.~~ Done.
3. ~~History and uptime %, then offline alerts~~ Done.
4. ~~Login protection, then more than one user~~ Done.
5. Everything else, as time allows.
