# Putting NetTrack online

This guide puts NetTrack on a free cloud server, so it's open at **https://nettrack.duckdns.org** from anywhere,
day and night, even when your laptop is off. It takes about an hour the first time.

```
Anyone, anywhere (browser) ──https──►  Cloud server (Azure, East Asia)
                                         ├─ caddy     https certificate, the front door
                                         ├─ app       the NetTrack website
                                         ├─ db        the database (all NetTrack data)
                                         ├─ duckdns   keeps nettrack.duckdns.org pointing at the server
                                         └─ monitor ──Tailscale──► a computer in your network ──► your devices

GitHub (the code) ──download / update──► Cloud server
```

- The server runs the same Docker containers as your laptop, with the online settings in `deploy/`.
  Your laptop's setup (`docker-compose.yml`) doesn't change.
- Only https is open to the internet. The database, phpMyAdmin and Mailpit are not (phpMyAdmin and Mailpit
  don't even run on the server).
- A cloud server can't see your own network (192.168.100.x) by itself. **Tailscale** on one computer in your network
  lets it in. While that computer is off, NetTrack shows **Checks paused** and devices keep their last status,
  instead of all turning Offline. Everything else keeps working.

## What you need

- A **server account**, one of:
  - **Oracle Cloud Always Free**: free forever, 2 CPUs and 12 GB of memory. Needs a card to check who you are
    (the free server isn't charged).
  - **Azure for Students**: free for 12 months, no card. You verify with your school email or the GitHub Student
    Developer Pack. 1 GB of memory (enough). **This is what NetTrack runs on now.**
- A **DuckDNS** account (free): [duckdns.org](https://www.duckdns.org), sign in with GitHub or Google.
- A **Tailscale** account (free): [tailscale.com](https://tailscale.com), for your group.
- Someone with **admin rights on the GitHub repository**, for step 4.
- The code you want online **pushed to GitHub**. The server downloads it from there.

Commands in grey boxes are typed in a terminal. Steps 1 and 2 happen in the browser, step 3 in PowerShell on your
laptop, steps 4 and 5 on the server.

## Step 1: Create the server

### Oracle Cloud

1. Sign up at [oracle.com/cloud/free](https://www.oracle.com/cloud/free/). **Home region: Singapore.** You can't
   change it later, and the free server can only be in your home region.
2. Menu → **Compute → Instances → Create instance**:
   - **Image:** Canonical Ubuntu **24.04**
   - **Shape:** Ampere **VM.Standard.A1.Flex**, 2 OCPUs, 12 GB memory (marked *Always Free-eligible*).
     "Out of capacity"? Try again later, or choose 1 OCPU and 6 GB.
   - **Networking:** keep *Assign a public IPv4 address* on.
   - **SSH keys:** *Generate a key pair for me* → **Save private key**. Keep this file safe: it's the key to the server.
3. Open the web ports: on the instance page click the **subnet** → **Default Security List** → **Add Ingress Rules**:
   source CIDR `0.0.0.0/0`, IP protocol **TCP**, destination port range `80,443` (or one rule for `80` and one
   for `443`).
4. Write down the **Public IP address**. The user name is **ubuntu**.

> Oracle says it can stop Always Free servers that stay almost idle for 7 days. Upgrading the account to
> *Pay As You Go* avoids that, and free resources stay free. Check Oracle's current rules, and keep the backups
> (see Backups below).

### Azure for Students

1. Go to [azure.microsoft.com/free/students](https://azure.microsoft.com/free/students) → **Start free**.
   - **Your school email is refused** ("Your email domain is not currently registered")? Get the
     [GitHub Student Developer Pack](https://education.github.com/pack) first; its benefits start 3 days after
     approval. Then, in a private (InPrivate) window: **Start free** → on the Microsoft sign-in page **Sign-in options →
     Sign in with GitHub** → at **Academic verification** choose **GitHub** as the verification method.
   - Fill in your profile (country, phone for a text code). No card is asked.
2. **Virtual machines → + Create → Virtual machine**:
   - **Resource group:** new, `nettrack`. **Name:** `nettrack`.
   - **Region:** **(Asia Pacific) East Asia**. Student accounts don't get every size everywhere: Southeast Asia said
     *Size not available* for the free size, East Asia (Hong Kong) worked.
   - **Availability options:** **No infrastructure redundancy required** (zones can make sizes unavailable).
   - **Image:** Ubuntu Server **24.04** LTS - x64 Gen2
   - **Size:** **See all sizes** → search `B2ats` → **Standard_B2ats_v2** (2 vCPUs, 1 GiB). Don't keep the size Azure
     picks by itself: Standard_D2s_v3 costs about $90 a month and would use up the credit.
   - **Authentication:** SSH public key, username `azureuser`, *Generate new key pair*, name `nettrack_key`.
   - **Public inbound ports:** **HTTP (80), HTTPS (443) and SSH (22)**.
   - **Disks tab:** OS disk size **64 GiB (P6)**, Premium SSD (the free plan covers this size).
   - **Networking tab:** tick *Delete public IP and NIC when VM is deleted*.
   - **Management tab:** **untick Enable auto-shutdown**. It's on by default (7 PM) and would turn NetTrack off every
     evening.
3. **Review + create**: check that the ports say HTTP, HTTPS and SSH and auto-shutdown says Off → **Create** →
   **Download private key and create resource** (`nettrack_key.pem`, keep it safe).
4. **Go to resource** and write down the **Public IP address**. The user name is **azureuser**.

## Step 2: Get nettrack.duckdns.org

1. Sign in at [duckdns.org](https://www.duckdns.org).
2. Type `nettrack` next to *sub domain* → **add domain**. (Taken? Pick another name and use it everywhere instead.)
3. In **current ip**, put the server's public IP address → **update ip**.
4. Keep the page open: you need the **token** at the top in step 5. Don't share it.

## Step 3: Connect to the server

In PowerShell on your laptop (use your key file, IP address and user name):

```powershell
ssh -i C:\Users\you\Downloads\nettrack.key ubuntu@203.0.113.10
```

(On Azure: `ssh -i C:\Users\you\Downloads\nettrack_key.pem azureuser@203.0.113.10`.)

Type `yes` the first time. Windows says the key file is "unprotected"? Allow only yourself to read it, then try again:

```powershell
icacls C:\Users\you\Downloads\nettrack.key /inheritance:r /grant:r "$($env:USERNAME):R"
```

You're on the server when the prompt shows something like `ubuntu@nettrack:~$`.

## Step 4: Let the server download NetTrack

The repository is private, so the server gets its own **read-only key** for it. On the server:

```bash
ssh-keygen -t ed25519 -f ~/.ssh/github_nettrack -N "" -C nettrack-server
cat ~/.ssh/github_nettrack.pub
```

Copy the line it shows (`ssh-ed25519 AAAA... nettrack-server`). On GitHub: the repository → **Settings → Deploy keys →
Add deploy key**. Title `NetTrack server`, paste the line, leave **Allow write access** off, **Add key**.

Back on the server:

```bash
printf 'Host github.com\n  IdentityFile ~/.ssh/github_nettrack\n' >> ~/.ssh/config
git clone --branch deploy git@github.com:ShenhaCoding/NetTrack.git ~/NetTrack
```

Type `yes` when it asks about github.com. (`--branch deploy` is where the online setup is now; use `--branch main`
once it's merged.)

## Step 5: Run the setup

```bash
cd ~/NetTrack
sudo bash deploy/setup.sh
```

It asks you a few things:

| It asks | Type |
|---|---|
| Website address | just Enter (`nettrack.duckdns.org`) |
| DuckDNS token | the **whole** token from step 2: **triple-click** it on duckdns.org (a double-click only takes the part before the first dash), copy, then paste with **right-click** or **Ctrl+Shift+V**. Nothing shows while you paste; it then says *Token received (ends with …)*. |
| Router address | your router, e.g. `192.168.100.1` (for **Checks paused**). Don't leave it empty. More networks: their routers too, separated by commas (`192.168.100.1,192.168.1.1`). |
| Admin password (twice) | a new, strong password for the `admin` account (typing is safer than pasting) |
| Install Tailscale? | Enter (yes), then open the link it shows and sign in with your group's Tailscale account |

Stopped halfway, or an error? Run the same command again. It keeps what's already done (Docker, `deploy/.env`, the
database) and still asks for the admin password while it's `admin123`.

What it does: installs Docker, makes `deploy/.env` (the address, your DuckDNS token and long random database
passwords, readable only by you), starts NetTrack with https, sets the admin password, and turns on a nightly
database backup.

Open **https://nettrack.duckdns.org** and sign in as `admin`. The very first visit can take a minute while the
certificate is made. Until step 6 is done, NetTrack shows **Checks paused**: that's expected.

## Step 6: Let the server reach your network

Pick a computer in your network that's on whenever you want the checks to run (your laptop works; an always-on PC
is better).

1. Install Tailscale from [tailscale.com/download](https://tailscale.com/download) and sign in with the **same**
   account as the server.
2. Share your network through it. In **PowerShell as administrator** (Start → PowerShell → right-click → *Run as
   administrator*), with your network (the first three numbers of your devices' IP addresses, then `.0/24`):
   ```
   tailscale set --advertise-routes=192.168.100.0/24
   ```
3. At [login.tailscale.com/admin/machines](https://login.tailscale.com/admin/machines): that computer → **⋯ → Edit
   route settings** → tick `192.168.100.0/24` → **Save**.
4. Same page: **nettrack-server → ⋯ → Disable key expiry**, so the server stays connected. Do the same for the
   computer from step 1, or it's signed out of Tailscale after 180 days and its network pauses.

Check it on the server: `ping -c 2 192.168.100.1` should get replies. Within a minute **Checks paused** goes away and
the devices show their real status.

Good to know:

- Response times are now longer: the trip to the server and back, often 100–200 ms.
- The computer only shares the network it's connected to: a laptop at home shares your home network, not the school's.
- On a laptop, turn on **Run unattended** in the Tailscale menu (tray icon by the clock), so it keeps sharing while
  you're signed out or the screen is locked. It can't while the laptop is off or asleep.
- Another computer on the same network can share it too (same steps), so the checks keep running when one is off.

### More networks (a teammate's house, the school lab)

Step by step, with who does what, inviting the teammate to Tailscale and what to check when it doesn't work:
**[docs/ADD-A-NETWORK.md](docs/ADD-A-NETWORK.md)**. In short:

Each network needs **one computer inside it** doing step 6 with **its own** network (for example `192.168.1.0/24`);
invite its owner first at **login.tailscale.com/admin/users → Invite users**. Every network must use different
numbers. Then add **its router** to `NETWORK_CHECK` on the server, separated by commas, so only that network
pauses when its computer is off:

```bash
cd ~/NetTrack/deploy
nano .env        # NETWORK_CHECK=192.168.100.1,192.168.1.1   (Ctrl+O, Enter, Ctrl+X to save)
docker compose up -d
```

The notice then says which network is paused, for example **Checks paused for 192.168.1.x**, and all other
networks keep being checked.

## Step 7: Fill it in

- **Settings → Users**: add an account for each teammate (Administrator or Viewer).
- **Devices**: add them, use **Scan network** (type your network, e.g. `192.168.100.0/24`), or copy them from your
  laptop: **Export CSV** on your laptop's NetTrack, then **Import CSV** on the online one.

## Every day

| When... | NetTrack... |
|---|---|
| your laptop is off, or Docker on it is stopped | stays online: sign-in, devices, history, Reports, Activity all work |
| the computer from step 6 is off | shows **Checks paused for** its network (e.g. 192.168.100.x) and keeps those statuses; other networks are still checked; it starts again by itself |
| the server restarts | starts everything again by itself |
| the server's IP address changes | the `duckdns` container updates nettrack.duckdns.org within 5 minutes |

All commands below run on the server, in the deploy folder: `cd ~/NetTrack/deploy`.

| Command | Does |
|---|---|
| `bash update.sh` | Get the newest code from GitHub (push it first) and restart what changed |
| `docker compose ps` | See which containers run |
| `docker compose logs -f monitor` | Watch the automatic checks (Ctrl+C to stop watching) |
| `docker compose logs -f caddy` | See https problems |
| `docker compose restart` | Restart everything |
| `docker compose exec app php backend/scripts/set-password.php admin` | New password for an account (forgot it?) |
| `bash backup.sh` | Back up the database now |
| `bash backup.sh --email` | Back up the database now and email the copy |
| `bash email-setup.sh` | Turn on emails, or change the Gmail account or where backups go |

### Backups

Every day at 2:30 server time (the server uses UTC: 10:30 AM in the Philippines) a copy of the database goes to
`deploy/backups/` (the newest 14 are kept). On **Saturdays and Sundays** that copy is also emailed to `BACKUP_EMAIL`
(set up below), so a copy is safe even if the server is lost. `deploy/backups/backup.log` shows what happened each
day. You can also copy one to your laptop, in PowerShell on your laptop:

```powershell
scp -i C:\Users\you\Downloads\nettrack.key ubuntu@203.0.113.10:NetTrack/deploy/backups/nettrack-2026-11-14-0230.sql.gz .
```

To put a backup back (this replaces the current data), copy the file into `deploy/backups/` (from the email: save
the attachment, then `scp` it the other way), and in the deploy folder:

```bash
gunzip -c backups/nettrack-2026-11-14-0230.sql.gz | docker compose exec -T db sh -c 'mariadb -u root -p"$MARIADB_ROOT_PASSWORD" nettrack'
```

### Emails and weekend backups

One Gmail account for the group sends the alert emails and receives the weekend backups (for example
`nettrack.group12@gmail.com`). Gmail needs an **app password** for it, not the normal password:

1. Create the Gmail account (or use one the group already has) and sign in to it.
2. Turn on **2-Step Verification**: myaccount.google.com → Security.
3. Make an app password: myaccount.google.com/apppasswords → name it `NetTrack` → **Create**. Google shows 16
   letters; copy them.
4. On the server, in the NetTrack folder: `bash deploy/email-setup.sh`. It asks for the Gmail address, the app
   password (paste it; it isn't shown) and where the backups go (the same address unless you type another), sends a
   test email, and can email tonight's backup right away.
5. In NetTrack, **each person** in their own account: **Settings → Accounts**, put a real email address (the admin
   account starts with `admin@nettrack.local`), save, then turn on **Email alerts**. **Send a test email** there
   checks it.

Without this (`MAIL_HOST` empty in `deploy/.env`) no emails are sent. A backup bigger than 18 MB can't be emailed
(Gmail's limit); `backup.log` then says so.

## Later: Cloudflare Tunnel with your own domain

If your group gets a domain (for example from the GitHub Student Developer Pack), Cloudflare can be the front door
instead of Caddy and DuckDNS. The server then needs no open web ports at all.

1. Add the domain to a free Cloudflare account (Cloudflare tells you which nameservers to set at your registrar).
2. Cloudflare dashboard → **Zero Trust → Networks → Tunnels → Create a tunnel** (Cloudflared). Copy the **token**.
3. In the tunnel, add a **public hostname**: your domain → service type **HTTP**, URL `app:80`.
4. On the server, in the deploy folder: `docker compose down` (stops the containers, keeps the data). In `.env` set
   `DOMAIN=` your domain, `COMPOSE_PROFILES=cloudflare` and `CLOUDFLARE_TUNNEL_TOKEN=` the token. Then
   `docker compose up -d`.
5. Remove the 80/443 rules from the cloud firewall (step 1).

(Cloudflare's menus move around sometimes; the names may differ a little.)

## If something doesn't work

- **The site doesn't open:** does duckdns.org show the server's IP address? Are ports 80 and 443 open in the
  cloud firewall (step 1)? Does `docker compose ps` show caddy and app running?
- **A certificate warning, or "connection not private":** Caddy couldn't get the certificate yet, usually because
  of the two points above. `docker compose logs caddy` says why; it tries again by itself.
- **Checks paused doesn't go away:** is the computer from step 6 on and signed in to Tailscale? Is its route
  approved (step 6.3)? Does `ping -c 2 192.168.100.1` work on the server? Is `NETWORK_CHECK` in `deploy/.env`
  your router's address?
- **A network's devices turn Offline instead of "Checks paused":** its router isn't in `NETWORK_CHECK` in
  `deploy/.env`. Add it (separated by commas), then `docker compose up -d`.
- **"permission denied" with docker:** sign out of the server and in again (the setup gave you access), or put
  `sudo` in front.
- **Forgot the admin password:** `docker compose exec app php backend/scripts/set-password.php admin`.
