# NetTrack to-do list

NetTrack runs in Docker only (`docker compose up -d --build`, then http://localhost:8080/).
Tick a box (`- [x]`) when an item is done. Size: 🟢 small (an hour or two), 🟡 medium (a day), 🔴 large (several days).

## 1. Fix

- [x] 🟢 **NetTrack stays down after the PC restarts.** All four containers now have `restart: unless-stopped`, so everything comes back when Docker Desktop starts.
- [x] 🟢 **The browser keeps old CSS/JS after an edit.** Apache's headers module is on and `.htaccess` sends `Cache-Control: no-cache`, so a normal refresh shows changes.
- [x] 🟡 **Windows PCs and some printers show Offline even when they're on**, because they block ping. If ping fails, NetTrack now tries the usual ports (`'ports'` in `backend/config/config.php`).
- [ ] 🟢 **A device that gets a new IP from the router shows Offline.** Set a DHCP reservation in the router for each monitored device so its IP never changes. (NetTrack can't find the new IP by MAC address, because Docker can't see MAC addresses.)
- [ ] 🟡 **Pages get slower as automatic devices are added**, because `backend/api/status.php` pings while a page is open. The monitor container already pings every minute, so `status.php` should just read the saved statuses.
- [ ] 🟢 **The sample data is made up.** 95 of the 96 sample devices have fixed, fake statuses. Replace them with your real devices (router, laptop, phone) set to Automatic (ping).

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
- [ ] 🟡 **Uptime in more places:** an Uptime column on the Devices list, and a "least reliable devices" list on Reports.
- [x] 🟡 **Offline alerts.** A toast on every page, a red count on the bell in the header (and in the tab title), and an alerts popup.
- [ ] 🟡 **Email alerts** when a device goes offline, for when nobody has NetTrack open.
- [ ] 🔴 **More than one user.** An Accounts page to add, edit and remove users, and make the Role field mean something (for example, an admin can change devices and a viewer can only look).
- [ ] 🟡 **Login protection.** Lock the login for a few minutes after 5 wrong passwords, make the admin change `admin123` on first login, and sign out automatically after 30 minutes of no activity.

## 4. Add — good improvements

- [x] 🟢 **"Phone" and "Laptop" device types**, with their own colours on Reports and Apple, Samsung, Xiaomi and Asus in the Manufacturer suggestions.
- [ ] 🔴 **"Scan network" button.** Ping every address on your Wi-Fi (for example `192.168.100.1`–`254`), list the ones that answer, and add any of them with one click. It finds IP addresses only; the MAC address is still typed in by hand, because Docker can't see it.
- [ ] 🟢 **Ping response time** (ms) for each device, shown in the list and the View popup.
- [ ] 🟡 **Full activity log page.** The dashboard only shows the last 6 changes. Add a page with all of them, plus search and pages.
- [ ] 🟡 **Devices list extras:** sort by clicking a column header, choose rows per page, and delete several devices at once.
- [ ] 🟡 **Import and export devices** as a CSV file (Excel can open it).
- [ ] 🟡 **Reports extras:** choose a date range, export to CSV/PDF, and draw the Offline and Maintenance lines on the chart too.

## 5. Clean-up

- [x] 🟢 **Remove the XAMPP leftovers** from `README.md` and the code comments.
- [ ] 🟢 **Device types are written in two places** (`backend/src/devices.php` and `frontend/src/validation/device.js`). Send the list from the API so it lives in one place.
- [ ] 🟢 **Hide `README.md` and `TODO.md` from the browser** with a `<Files>` rule in the root `.htaccess` (they're readable at `/README.md` now).
- [ ] 🟡 **Automated tests**, at least for the API: sign in, add a device, wrong data gets a 422, delete a device.
- [ ] 🟢 **Only if you put it on a real server:** HTTPS, a custom 404 page, the right `timezone` in `backend/config/config.local.php` (it's `Asia/Manila` now), and real database passwords instead of the ones in `docker-compose.yml`.

## Suggested order

1. **Test** with real devices first, so you know what really happens on your network.
2. ~~The quick fixes: restart policy, cache header, XAMPP clean-up, Phone/Laptop types and the port check.~~ Done.
3. ~~History and uptime %, then offline alerts~~ Done.
4. **Users and login protection.**
5. Everything else, as time allows.
