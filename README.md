# SMS MONSTER (Single-SMS)

Multi-provider IPRN / SMS receiving platform. PHP 8.2+ / MySQL 8+ (MariaDB compatible).
Mobile-first UI with white background by default (dark navy optional per account), Bootstrap 5.3 vendored locally (no CDN).

Roles: Super Admin (secret admin path), Agent (email + password, own users only),
User (Login Key only). 24-hour number reservation, real-time OTP via SSE with
polling fallback, one billing per SMS with immutable ledger, provider REST API
sync (server-side token header), masked Global Terminal, payout -> approval ->
PDF invoice flow.

## Fresh install

The project works both at a domain root and in a subfolder of the web root
(for example `http://127.0.0.1/SMS1/` on a localhost setup) — URLs and assets
adjust automatically.

### Easy way: first-run setup page (recommended)

1. Copy the project files to your web root (or a subfolder of it).
2. Open the site in your browser. While no `.env` file exists, a setup page
   appears where you set the database name yourself (plus host, username and
   password). The database is created automatically if it does not exist,
   all tables are imported, the first Super Admin is created, and `.env` is
   written for you. After that, setup is locked automatically.
   (The project folder and `storage/` must be writable by the web server so
   setup can write `.env` and the app can write logs/uploads.)

### Manual way

1. Copy the project to your web root. Point the document root at the project root
   (the included `.htaccess` provides clean URLs and blocks web access to
   `config/`, `app/`, `storage/`, `cron/`, `database/`, and `.env`).
2. Create an empty MySQL database (utf8mb4), then import the **one** database
   file:
   - `database/database.sql` — this single file creates all 31 tables and
     adds the 5 standard payment methods. There are no other database files
     to import.
3. Copy `.env.example` to `.env` and fill in real values:
   - `APP_ENV=production` on the live server
   - `APP_ENC_KEY` — random 32-character string (encrypts stored API/login keys)
   - `ADMIN_SECRET_PATH` — e.g. `admin/<random-string>`; the folder on disk under
     `admin/` must match the last segment of this value
   - `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
   - `WEBHOOK_SECRET` — shared secret for `POST /webhook/provider`
     (header `X-Webhook-Secret`); leave the provider to send it server-to-server
4. Create the first Super Admin manually. There is no default password.
   Generate a bcrypt hash locally with your own strong password, for example:
   `php -r "echo password_hash('YOUR_STRONG_PASSWORD', PASSWORD_BCRYPT), PHP_EOL;"`
   Then run this SQL once (replace the email and the hash with yours):
   ```sql
   INSERT INTO admins (name, email, password_hash, status)
   VALUES ('Super Admin', 'admin@example.com', '<bcrypt-hash>', 'active');
   ```
   Never commit the real password or hash to Git.
5. Log in to the admin panel at `/<ADMIN_SECRET_PATH>` and add providers,
   countries, operators, and numbers. Provider API keys are stored encrypted.

## Upgrading an existing install

Import the same single file again: `database/database.sql`. It is safe to run
more than once — it adds any missing tables, columns and indexes (guarded by
information_schema checks), keeps all existing data, and never duplicates the
payment methods. Fresh and upgraded installs end with the same schema.
Back up your database before upgrading, as with any database change.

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
only need to re-import `database/database.sql` once to add the column —
no data is lost.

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

- Import `database/database.sql` into a local throwaway database, then create
  your own local test accounts manually (same SQL as the first Super Admin
  above). No test seed or demo data is shipped.
- Run locally with `php -S 127.0.0.1:8080 index.php` after creating a local
  `.env` (using `index.php` as the router matches the clean-URL behaviour of
  the included `.htaccess`).

## Security notes

- Secrets live only in `.env` (git-ignored). Never commit `.env`, logs, or
  uploaded files.
- Provider API calls verify TLS and run server-side; API keys never reach the
  browser.
- Login is rate-limited in the database (`login_attempts`); Login Keys are
  looked up by an indexed SHA-256 fingerprint, never stored in plain text as
  identifiers.
- Money columns use `DECIMAL`; timestamps are stored in UTC.
- `mail()` is used for bank-account email OTP — make sure server mail works
  before relying on it.

## Project layout

- `index.php` — single entry point, clean-URL routing
- `app/` — controllers and services (allocation, billing, sync, CDR,
  reconciliation, PDF invoices)
- `views/` — user, agent, and auth screens
- `admin/<segment>/file/` — Super Admin screens (folder matches `ADMIN_SECRET_PATH`)
- `assets/` — vendored Bootstrap 5.3, `css/app.css`, `js/app.js`
- `database/` — one single file, `database.sql` (plus `.htaccess` blocking web
  access to the folder)
- `cron/` — CLI-only background jobs
- `storage/` — logs and uploads (web access blocked)
