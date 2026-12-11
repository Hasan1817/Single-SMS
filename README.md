# SMS MONSTER (Single-SMS)

Multi-provider IPRN / SMS receiving platform. PHP 8.2+ with the `pdo_sqlite`
extension. **The database is SQLite and sets itself up automatically** — no
database server, name, username, password or manual import, ever.
Mobile-first UI with white background by default (dark navy optional per account), Bootstrap 5.3 vendored locally (no CDN).

Roles: Super Admin (secret admin path), Agent (email + password, own users only),
User (Username/Email + Password; old Login Key still works). 24-hour number reservation, real-time OTP via SSE with
polling fallback, one billing per SMS with immutable ledger, provider REST API
sync (server-side token header), masked Global Terminal, payout -> approval ->
PDF invoice flow.

## Fresh install

The project works both at a domain root and in a subfolder of the web root
(for example `http://127.0.0.1/SMS1/` on a localhost setup) — URLs and assets
adjust automatically.

### First-run setup page (the only setup there is)

1. Copy the project files to your web root (or a subfolder of it). The
   project folder and its `storage/` folder must be writable by the web
   server.
2. Open the site in your browser. The database file
   (`storage/database.sqlite`, all 31 tables and the 5 standard payment
   methods included) is **created automatically** — there is no database
   name, host, username, password or import step. The setup page only asks
   for the first Super Admin account, then writes `.env` for you (encryption
   key, secret admin path, webhook secret). After that, setup is locked
   automatically. There is no default admin password.
3. Log in to the admin panel at `/<ADMIN_SECRET_PATH>` and add providers,
   countries, operators, and numbers. Provider API keys are stored encrypted.

Notes:

- The included `.htaccess` provides clean URLs and blocks web access to
  `config/`, `app/`, `storage/` (including the `.sqlite` database file),
  `cron/`, `database/`, and `.env`.
- **Backup = copy one file:** `storage/database.sqlite` (plus `.env`).
  Keep both somewhere safe and never commit them to Git.
- Coming from the old MySQL version? Your old `.env` still works (its
  `DB_*` lines are simply ignored), but the SQLite database starts empty —
  old MySQL data does not carry over. The setup page will appear once so
  you can create the Super Admin in the new database.

## Upgrading an existing install

Just replace the code files (keep `.env` and `storage/`). On the next page
load the system adds any missing tables/columns to the SQLite file by
itself and keeps all existing data. There is nothing to import.
Back up `storage/database.sqlite` before upgrading, as with any database
change.

## Numbers: CLI Range stock, one-time use

- In **Admin → Numbers (TXT Upload)**, numbers are added under a **CLI
  Range** of the same country; only numbers matching the range prefix are
  imported, and each number is stored with its range.
- A User picks **Country → CLI Range** and clicks GET to take **one number
  at a time** (click GET again / refresh for the next one).
- Numbers are **one-time use**: once a user takes a number it is never shown
  to or given to any other user. After its 24-hour reservation ends it
  becomes `used` forever — it never returns to the available pool.
- An SMS received on a number shows only in that number's user's account,
  and only that SMS credits the User and Agent balances at their range
  rates.
- The **Agent account contains no numbers and no number features** (no
  Terminal). An Agent only creates and controls his own user accounts:
  create, edit, set rates, **block / unblock**, **delete**, and **reset the
  Login Key** when a user forgets it, plus billing/payment control.

## Payment system: methods with fields + minimum withdrawals

- In **Admin → Payment Configuration**, each payment method has a **type**
  (Mobile Wallet / Crypto Currency / Bank / Other) and **custom field
  boxes** the Admin can build (label, text or dropdown, options, required).
  With no custom boxes, standard fields apply: Mobile Wallet asks for the
  **operator (bKash, Nagad, Rocket, ...) + mobile number**; Crypto asks for
  **coin/network + wallet address**; Bank asks for bank/account details.
- **Agents** save their own payout accounts from their own account
  (Agent → My Withdrawals → My Payment Accounts) and withdraw to a saved
  account or by entering the method fields; the Admin approves and the
  amount is adjusted from the Agent's balance.
- **Users** save payment accounts the same way (Bank page, email-OTP
  verified) and request payment; their Agent approves.
- **Minimum withdrawals:** the Admin sets the minimum Agent withdrawal
  (Admin → Payment Configuration); each Agent sets the minimum User
  withdrawal for his own users (Agent → Profile). Nobody can withdraw
  below their minimum.

## Logo & Icon (Admin)

Admin → Settings → **Logo & Icon**: upload the site logo and favicon
(PNG/JPG/WEBP/GIF, icon also ICO, max 2 MB) or remove them. They show
on the login page, setup page and every dashboard; files are stored in
`uploads/branding/`, settings in the database (`site_logo`,
`site_favicon`).

## One login for everyone

There is a **single login page** (`/login`, also the home page).
Super Admin, Agent and User all sign in there with Username/Email +
Password and land on their own dashboard by role. Old separate login
addresses (`/agent/login`, the admin path) redirect to the one login.
Old user Login Keys (SM-...) still work on the same page.

## User accounts: Username / Email + Password

- The **Agent creates each User's account** (Agent → User Management):
  Name, Email, **Username** and **Password** (at least 8 characters).
  The user logs in with the **Username (or Email) + Password** the Agent
  gave them. The Agent can change a user's username or set a new password
  from Edit, and the user can change their own password from My Profile.
- Old accounts created before passwords still log in with their
  **Login Key (SM-...)**: enter the key in the username field and leave
  the password empty. The Login Key is shown in the Agent's user list
  as before.

## Taking numbers: one at a time, 20 second wait

- On the User Dashboard: pick **Country → CLI Range**, choose
  National (+Code) or Remove Plus, then **GET** — one number at a time.
- After taking a number, the next one needs a **20 second wait**:
  the server refuses an earlier claim (and says how many seconds are
  left) and the GET button counts down. The rule is enforced server-side,
  so refreshing or re-clicking cannot skip it.
- **My Numbers & Live OTP** shows every taken number in a table like
  the reference panel: Number (click to copy), OTP in green with a Copy
  button, Country / Range, when the SMS arrived ("a few seconds ago",
  "a minute ago", ...), and the reservation status. The list is
  paginated, 20 per page, with "Showing X to Y of Z records."

## Live Terminal + Danger SMS (Admin)

- **Live Terminal** (Admin, Agent and User dashboards, plus the User/Agent
  Live Terminal page): the latest **10 SMS** received into user accounts
  across the whole panel, updating in real time every few seconds. Each
  line shows the **platform** (sender, e.g. WhatsApp), the number and OTP
  with the **last two digits masked** (`+9921789693**`, `6692**` — masking
  happens on the server, so full numbers/OTPs never reach another
  account), and the **country / CLI Range**. When no SMS has been received
  yet, the terminal stays empty.
- **Danger SMS** (Admin → Danger SMS): an SMS that arrives on a number no
  user had collected (still in Admin stock, or its reservation had already
  ended), or on an unknown number, never goes to a User or Agent account.
  It appears only in the Admin Danger section, and when the number is
  ours the **full provider rate is credited to the Admin balance only**
  (no Agent/User share; recorded in the financial ledger as
  `danger_sms`). Unknown-number SMS are listed with no amount. The Admin
  dashboard shows the Danger SMS count and Danger Balance. Existing
  quarantined/unmatched SMS are converted and credited automatically on
  upgrade.

## SMPP connection (other companies connect to this system)

This is how another company's SMS connection is taken into the system:

1. **Admin → SMPP Connections**: set the public host/server IP and port
   (default **2775**), then create a connection for the company — select
   the provider, write a name, and create the **System ID (username) +
   password** (password auto-generates if left blank). An allowed-IP
   whitelist for the company's server is optional.
2. **Give the company the connection information** shown on that page:
   Host, Port, System ID, Password, Bind Receiver/Transceiver, SMPP v3.4.
   The company connects their system to yours with it — nothing else to
   set up.
3. From then on, every SMS that arrives on the allocated numbers in the
   company's system is forwarded here automatically and enters the normal
   pipeline by itself: the collecting user's account + OTP, billing
   margins, Danger SMS for uncollected numbers, and the Live Terminal.

**The SMPP server program must stay running** on the server:

```bash
php smpp/smpp_server.php            # port from Admin settings
php smpp/smpp_server.php --port=2775
```

- **VPS (recommended)**: on AlmaLinux run the ready installer once as
  root — it creates the systemd service (auto-start on boot, auto-restart),
  opens the port in firewalld and labels it for SELinux:
  `bash deploy/install-smpp-service.sh /www/wwwroot/your-domain.com 2775`.
  On other systems keep it alive with systemd or supervisor, e.g.
  a systemd unit with `ExecStart=/usr/bin/php /path/to/smpp/smpp_server.php`,
  `Restart=always`, and open the port in the firewall. The Admin SMPP page
  shows whether the server is running, each connection's last connect
  time and SMS count, and recent connection sessions.
- **Windows/XAMPP (local test)**: run the command in a terminal window and
  keep the window open.
- **Shared hosting**: usually cannot run a permanent program or open a
  port, so SMPP will not work there — a VPS is needed for live SMPP.

Supported: SMPP v3.4 `bind_receiver` / `bind_transmitter` /
`bind_transceiver`, `deliver_sm` and `submit_sm` (both treated as
incoming SMS), `enquire_link`, `unbind`; GSM 7-bit, Latin-1 and UCS2
text, `message_payload` long messages. Wrong username/password, disabled
connections and non-whitelisted IPs are rejected at bind.

## Running on a bare IP (no domain) + free SSL

The system runs fine on a server IP with a port, no domain needed.
For HTTPS on the IP itself, Let's Encrypt issues free IP-address
certificates (short-lived profile, ~6 days, auto-renewed). On
AlmaLinux, once the site opens on `http://YOUR-IP`, run as root:

```bash
bash deploy/setup-free-ssl.sh YOUR-IP /www/wwwroot/YOUR-IP
```

It installs a current Certbot, obtains the certificate (HTTP
validation on port 80), copies it to `/etc/sms-monster-ssl/`
(and into panel certificate folders when present), reloads the web
server, and installs twice-daily auto-renewal so the short-lived
certificate never expires. Then enable Force HTTPS / the certificate
in the panel site's SSL settings.

## Roles: who sees what

- **Super Admin** sees NO user information — no user lists, no total user
  counts, no user earnings. The Admin account manages providers, countries,
  operators, numbers, **CLI Ranges**, agents, and **agent withdrawals** only.
- **Agent** sees everything about his own users: total users, user earnings,
  user accounts and rates, and pays user withdrawals himself.
- **User** sees only his own numbers, OTPs, earnings and payments.

## CLI Ranges and pricing

- In **Admin → CLI Ranges**, the Super Admin creates a range per country with
  a custom name and a number prefix (for example `88017`), selects a currency
  symbol ($, €, £, … or a custom symbol), and sets the **Agent price rate**
  paid per billable SMS received on a number in that range.
- In **Agent → CLI Range Rates**, each Agent sets the **User rate** per range
  (same currency, never higher than his Agent rate) for his own users.
- When an SMS is billed, the number's prefix is matched to the longest active
  CLI Range: the Agent earns the range rate, the User earns the Agent's range
  rate, and the range + currency are stored on the billing event. Numbers
  outside every range keep the previous operator/user rates.
- Agents withdraw their earnings from **Agent → My Withdrawals** (balance is
  tracked per currency); the Super Admin approves or rejects each request in
  **Admin → Agent Withdrawals**.

## Background theme (white default, dark optional)

Every dashboard (User, Agent, Super Admin) starts with a **white background**
by default. Each user can click the **White/Dark** button in the dashboard
header to switch to the original dark navy background (or back). The choice
is saved to that user's own account (`theme_preference` column) and in a
cookie, so it stays on the next login and on other devices. Existing installs
the column is added automatically on the next page load — no data is lost.

## Cron jobs (CLI only)

Add to crontab (adjust paths and schedule to your server):

```cron
* * * * * php /path/to/project/cron/sms_sync.php
*/5 * * * * php /path/to/project/cron/number_sync.php
*/5 * * * * php /path/to/project/cron/cdr_sync.php
* * * * * php /path/to/project/cron/number_expiry.php
0 * * * * php /path/to/project/cron/financial_reconciliation.php
*/10 * * * * php /path/to/project/cron/invoice_generation.php
```

All cron scripts refuse web access (403) and log to `storage/logs/`.

## Local development / testing

- Just open the site: the SQLite database creates itself and the setup page
  asks for the first Super Admin. No test seed or demo data is shipped.
- Run locally with `php -S 127.0.0.1:8080 index.php` (using `index.php` as
  the router matches the clean-URL behaviour of the included `.htaccess`).

## Security notes

- Secrets live only in `.env` (git-ignored). Never commit `.env`, logs, or
  uploaded files.
- Provider API calls verify TLS and run server-side; API keys never reach the
  browser.
- Login is rate-limited in the database (`login_attempts`); Login Keys are
  looked up by an indexed SHA-256 fingerprint, never stored in plain text as
  identifiers.
- Money columns use `NUMERIC` and the application rounds money to 6 decimal
  places; timestamps are stored in UTC.
- `mail()` is used for bank-account email OTP — make sure server mail works
  before relying on it.

## Project layout

- `index.php` — single entry point, clean-URL routing
- `app/` — controllers and services (allocation, billing, sync, CDR,
  reconciliation, PDF invoices)
- `views/` — user, agent, and auth screens
- `admin/<segment>/file/` — Super Admin screens (folder matches `ADMIN_SECRET_PATH`)
- `assets/` — vendored Bootstrap 5.3, `css/app.css`, `js/app.js`
- `database/` — one single schema file, `database.sql`, which the system
  runs by itself (plus `.htaccess` blocking web access to the folder)
- `storage/` — runtime files; `storage/database.sqlite` is the whole
  database (auto-created, web-blocked, never committed)
- `cron/` — CLI-only background jobs
- `storage/` — logs and uploads (web access blocked)
