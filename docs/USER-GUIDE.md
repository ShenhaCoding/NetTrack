# NetTrack user guide

NetTrack keeps track of the devices on your networks (routers, laptops, phones, printers, ...), checks every minute
whether each one is **online**, and tells you when one goes **offline**.

Open it at **https://nettrack.duckdns.org** on any laptop or phone. (On your own PC while developing:
http://localhost:8080.) The screenshots below use demo devices.

## How it fits together

![How NetTrack fits together: people's browsers reach the cloud server over https; the server reaches the two home networks through Tailscale and the laptops](images/how-it-works.svg)

1. **People** open `nettrack.duckdns.org`. **DuckDNS** is a free name that points to the cloud server.
2. The **cloud server** (Azure for Students) runs NetTrack 24/7 in Docker. **Caddy** is its only open door: it gives
   the site https (the padlock) and passes visits to the **NetTrack website**, which keeps everything in the
   **database**.
3. The **monitor** pings every automatic device once a minute and saves Online or Offline, with the time.
4. The devices are in **home networks** (`192.168.100.x` and `192.168.1.x`), which the internet can't reach.
   **Tailscale** solves that: a private, encrypted network between the server and one laptop in each home. That
   laptop is a *subnet router*: it passes the server's pings on to its home network. To add another network, see
   [ADD-A-NETWORK.md](ADD-A-NETWORK.md).
5. A **team Gmail** sends the alert emails, and every Saturday and Sunday it receives a copy of the database
   backup, so the data is safe even if the server is lost.

If a laptop from step 4 is off, the server can't reach that home network. NetTrack then shows **Checks paused for
192.168.1.x** and keeps those devices' statuses instead of marking them all Offline. The other network, and the
website itself, keep working.

## Sign in

![Sign-in page](images/login.png)

Sign in with your username or email. Each person needs their **own account**:

- Only one sign-in per account works. Signing in somewhere else signs the older one out.
- 5 wrong passwords lock that login for 15 minutes.
- 30 minutes without using NetTrack signs you out.

## Dashboard

![Dashboard](images/dashboard.png)

The counts at the top (all devices, Online, Offline, Maintenance), the same as a chart, and the latest changes.
Everything refreshes by itself every 30 seconds.

## Alerts

![Alerts popup](images/alerts.png)

When an automatic device goes offline or comes back, every page shows a message, and the **bell** gets a red count
(the browser tab title too). Click the bell to see the alerts. To get them **by email** as well, turn on Email alerts
in Settings → Accounts.

## Devices

![Devices list](images/devices.png)

- **Search** by name, IP address or location; filter by status and type; click a column header to sort.
- **Add device**, or **Scan network** to find devices for you.
- **Export Excel** downloads the list as a readable spreadsheet. **Import CSV** adds many devices at once.
- Tick devices to **Delete selected**.
- The **Uptime** column is the share of the last 7 days the device was online.

Click a device to **view** it:

![View Device popup with the status history](images/device-view.png)

How long it has been online or offline, its uptime over 7 days as a timeline (green online, red offline), and its
latest status changes. This phone is offline every night because it sleeps.

## Add or edit a device

![Add Device form](images/device-form.png)

Name, type, IP address and location are needed. **Status**:

- **Automatic (ping)**: NetTrack checks it every minute and sets Online or Offline. If ping is blocked (Windows
  PCs, some printers), it tries the device's usual ports.
- **Online**, **Offline** or **Maintenance**: set by hand, for devices NetTrack can't reach, or one being repaired.

Saving pings an automatic device right away, so you see its real status at once.

### When two people edit the same device

![Warning: someone else changed this device](images/conflict.png)

If someone saved the device after you opened the form, Save doesn't overwrite their change. NetTrack says **who**
changed it and **when**, lists and marks **what** they changed, and lets you choose:

- **Use their version**: the form shows the saved device; make your change again if you still need it.
- **Save mine anyway**: what's in your form replaces their version.

## Scan network

![Scan network results](images/scan.png)

Type a network (for example `192.168.100.0/24`) and press **Scan**. In about 30 seconds NetTrack lists every address
that answered, how fast, and whether it's already in NetTrack. **Add** opens the form with that IP filled in.

## Reports

![Reports](images/reports.png)

Devices online, offline and in maintenance per day (7, 30 or 90 days), devices by type, and the **least reliable
devices** (most time offline). **Download Excel** saves the numbers; **Print / Save as PDF** prints a clean copy
without the menu and buttons.

## Activity

![Activity log](images/activity.png)

Every change and who made it: devices added, edited, deleted, marked offline, and the alerts. Search it, filter it by
what happened or by person.

## Settings

![Settings, Accounts tab](images/settings.png)

**Accounts**: your name, **email address** and password, and the **Email alerts** switch (at most one email every
10 minutes; **Send a test email** checks it).

![Settings, Users tab](images/users.png)

**Users** (Administrators only): add an account for each teammate. **Administrators** can change everything;
**Viewers** can only look.

## Questions people often ask

**Does NetTrack work when my laptop is off?**
Yes. It runs on the cloud server. Only the checks of the home network behind that laptop pause until it's back.

**How can a server in the cloud ping a phone in my house?**
Through Tailscale (the diagram above). The laptop at home passes the server's pings on, encrypted. Nothing in the
home network is opened to the internet.

**Why does a phone show Offline at night?**
Phones sleep and stop answering pings. Many phones also use a different random address (a "private MAC") on each
Wi-Fi, so their IP can change. Turn that off for your home Wi-Fi, or give the phone a fixed IP in the router
(a DHCP reservation).

**Is it secure?**
https everywhere, and only one open door (Caddy). The database can't be reached from the internet. Passwords are
stored scrambled (hashed), wrong passwords lock the login, Viewers can't change anything, and each person has their
own account. The server backs up the database every night and emails a copy every weekend.

**What if the database stops?**
Pages say NetTrack can't reach its database and to try again in a minute. When it's back, everything works again,
and nobody has to sign in again.

**What does it cost?**
Nothing: Azure for Students, DuckDNS, Tailscale's free plan and a Gmail account.
