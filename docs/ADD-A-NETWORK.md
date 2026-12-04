# Add a network with Tailscale

NetTrack runs on a server in the cloud, so it can't see the devices in a home network by itself. One computer in
that home shares the network through **Tailscale** (a private, encrypted connection between that computer and the
server), and the server pings the devices through it.

This guide adds a new network, such as a teammate's home or the school lab, and gives that person their own
Tailscale account. The networks already added are `192.168.100.x` and `192.168.1.x`.

![How NetTrack fits together: the cloud server reaches each home network through Tailscale and one computer there](images/how-it-works.svg)

## Who does what

| Who | Steps |
|---|---|
| **The admin**: signed in to the group's Tailscale account, and can sign in to the server ([DEPLOY.md](../DEPLOY.md), step 3) | 1, 4, 5, 6 |
| **The teammate** at the new place, on a Windows computer there | 2, 3 |

It takes about 20 minutes and costs nothing: Tailscale's free plan allows up to 6 people and any number of computers.

## Before you start: the network's numbers

On the computer at the new place, open PowerShell and type `ipconfig`. Under **Wireless LAN adapter Wi-Fi** (or
**Ethernet adapter**) it shows something like:

```
IPv4 Address. . . . . . . . . . . : 192.168.20.35
Subnet Mask . . . . . . . . . . . : 255.255.255.0
Default Gateway . . . . . . . . . : 192.168.20.1
```

- **The network**: the first three numbers, then `.0/24`. Here: `192.168.20.0/24`.
- **The router**: the Default Gateway. Here: `192.168.20.1`.

This guide uses `192.168.20.x` as the example. Use your own numbers everywhere you see it.

- The network must be **different from the ones already added**. If it's also `192.168.1.x` or `192.168.100.x`, change
  the router's LAN address in its admin page (for example to `192.168.20.1`; the devices then get new addresses), or
  share from another place.
- The Subnet Mask should be `255.255.255.0`. Almost every home router uses it. NetTrack counts a network as the first
  three numbers.
- Pick a computer that **stays at that place** and is on whenever the checks should run. A PC that's always on is
  best; a laptop that stays plugged in at home works too.

## Step 1 (admin): Invite the teammate to Tailscale

1. Open [login.tailscale.com/admin](https://login.tailscale.com/admin) and go to **Users**.
2. Click **Invite external users**.
3. Open the **Copy invite link** tab, choose the role **Member**, then click **Generate & copy invite link**.
4. Send the link to the teammate. It works for 30 days.

If your Tailscale asks you to approve new people, the teammate shows at the top of **Users** with **Needs approval**
once they've joined. Approve them there.

Each person gets their own Tailscale account, so nobody shares the group's password, and a person can be removed later
without changing it. Adding a computer of your own instead? Skip this step and sign in with the group's account in
step 2.

## Step 2 (teammate): Install Tailscale and join

1. Open the invite link, sign in with your own Google, Microsoft or GitHub account, and accept the invite.
2. Install Tailscale from [tailscale.com/download](https://tailscale.com/download) (Windows).
3. Click the **Tailscale icon** by the clock (it may be hidden under **^**) → **Log in**, with the same account as in
   step 1. When it's done, the menu shows your account and **Connected**.

## Step 3 (teammate): Share your network

1. Open **PowerShell as administrator**: Start → type `PowerShell` → right-click **Windows PowerShell** → **Run as
   administrator** → **Yes**.
2. Share your network (use your own numbers from "Before you start"):
   ```powershell
   tailscale set --advertise-routes=192.168.20.0/24
   ```
   No message means it worked. "tailscale is not recognized"? Close PowerShell and open it again, or restart the
   computer once.
3. Keep Tailscale running while you're signed out of Windows or the screen is locked:
   ```powershell
   tailscale set --unattended=true
   ```
   (The same thing in the menu: Tailscale icon → **Preferences** → **Run unattended** → **Yes**.)
4. Keep the computer awake. In **Settings → System → Power & sleep** (Windows 11: **Power & battery → Screen and
   sleep**), set sleep when plugged in to **Never**. On a laptop also: Control Panel → **Power Options** → **Choose
   what closing the lid does** → when plugged in: **Do nothing**. Leave it plugged in.
5. Tell the admin it's done, with your network (`192.168.20.0/24`) and router (`192.168.20.1`).

The computer can still be used normally. Tailscale only passes the server's pings on; nothing in your network is
opened to the internet.

## Step 4 (admin): Approve it in Tailscale

1. At [login.tailscale.com/admin](https://login.tailscale.com/admin), go to **Machines**. The teammate's computer
   shows a **Subnets** badge.
2. Click **⋯** at the end of its row → **Edit route settings** → tick `192.168.20.0/24` → **Save**.
3. Click **⋯** again → **Disable key expiry**. Otherwise the computer is signed out of Tailscale after 180 days, and
   that network pauses until someone signs in again.

## Step 5 (admin): Tell NetTrack about the network

Sign in to the server ([DEPLOY.md](../DEPLOY.md), step 3), then check that it reaches the new network:

```bash
ping -c 2 192.168.20.1
```

Lines like `64 bytes from 192.168.20.1` mean it works. No reply? See "If something doesn't work" below.

Then add the router to `NETWORK_CHECK`, so that only this network pauses when the teammate's computer is off. The
`sed` line adds `,192.168.20.1` to the end of that line in `deploy/.env`; run it **once**:

```bash
cd ~/NetTrack/deploy
sed -i '/^NETWORK_CHECK=/s/$/,192.168.20.1/' .env
grep NETWORK_CHECK .env
docker compose up -d
```

`grep` should now show all the routers, for example `NETWORK_CHECK=192.168.100.1,192.168.1.1,192.168.20.1`.
(`nano .env` lets you fix it by hand: Ctrl+O, Enter, Ctrl+X to save.)

When the teammate's computer is off, NetTrack then shows **Checks paused for 192.168.20.x** and keeps those devices'
statuses, instead of marking them all Offline. The other networks keep being checked.

## Step 6 (admin): Add the devices and a NetTrack account

1. At https://nettrack.duckdns.org: **Devices → Scan network**, type `192.168.20.0/24`, then click **Scan**. After about 30
   seconds it lists every address that answered. Click **Add** for each device you want, and give it a name, type and
   location.
2. **Settings → Users → Add user** for the teammate: **Viewer** (can only look) or **Administrator** (can change
   everything). Everyone needs their own NetTrack account, because only one sign-in per account works.

Done. Within a minute the new devices show their real status. Response times are longer than at home (often
100–200 ms), because each ping travels to the cloud server and back.

Phones change address and sleep at night: give them a fixed address in the router (a DHCP reservation) and turn off
"private MAC" for that Wi-Fi ([USER-GUIDE.md](USER-GUIDE.md), "Questions people often ask").

## When a teammate leaves, or a network isn't needed anymore

1. **NetTrack**: tick that network's devices → **Delete selected**, and delete the person in **Settings → Users**.
2. **Server**: in `~/NetTrack/deploy`, run `nano .env`, delete `,192.168.20.1` from the `NETWORK_CHECK` line, save
   (Ctrl+O, Enter, Ctrl+X), then `docker compose up -d`.
3. **Tailscale admin**: remove the computer in **Machines** (**⋯**) and the person in **Users**.

## If something doesn't work

| Problem | What to check |
|---|---|
| `ping` from the server gets no reply | Is the computer on, awake and **Connected** in Tailscale? Is the route ticked (step 4)? On the server, `tailscale status` should list the computer, not "offline". |
| **Edit route settings** doesn't show the network | Step 3.2 isn't done or has a typo. Run it again in PowerShell **as administrator**. |
| The route is approved, but the server still can't ping | On the server: `sudo tailscale set --accept-routes` (the setup normally did this). |
| **Checks paused for 192.168.20.x** doesn't go away | The same as the first row. Also check that the router in `NETWORK_CHECK` is the computer's Default Gateway. |
| The network's devices turn **Offline** instead of "Checks paused" when the computer is off | Its router isn't in `NETWORK_CHECK` (step 5). |
| The router answers, but one device stays Offline | Windows PCs and some printers block ping; NetTrack then tries their usual ports. Phones sleep and stop answering. |
| The new network has the same numbers as another one | Change the router's LAN address ("Before you start"). |
| Checks pause when the laptop leaves home | That's expected: it only shares the network it's in. If it joins another network with the **same** numbers (a school that also uses `192.168.1.x`), the statuses can be wrong, so share from a computer that stays at home. |
| The network paused after about 6 months | Key expiry wasn't disabled (step 4.3). Sign in to Tailscale on that computer again, then disable it. |
