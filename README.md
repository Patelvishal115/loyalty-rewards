# BoxRewards: Customer Loyalty Rewards System

A complete loyalty rewards web app for a factory that sells products in boxes. Every box carries a **unique, one-time QR code / scratch code**. Customers scan or type it to earn points, then redeem points for rewards. Admins manage customers, products, codes, rewards and redemptions, and see analytics.

**Stack:** HTML, CSS, vanilla JavaScript, PHP 8 (no framework), MySQL/MariaDB. Runs on **XAMPP or WAMP** with no Composer or npm step. All JS libraries are bundled in `assets/vendor/`, so it works offline.

---

## Features

| Area | What you get |
|---|---|
| **Customers** | Register, log in, dashboard (balance, totals, progress to next reward), scan with the camera or type a code, rewards catalogue, full points history, profile and password change |
| **Codes** | Random 12-character codes (`XXXX-XXXX-XXXX`) with a built-in check character. Generated in batches per product. Printable QR label sheets and CSV export for the packaging printer |
| **Fraud protection** | DB `UNIQUE` constraint, row locking + atomic `UPDATE … WHERE status='unused'` (tested with 20 simultaneous claims), per-user and per-IP rate limits, every attempt logged, disable single codes or whole batches, block customers |
| **Rewards** | Catalogue with stock. Redemption workflow: pending → approved → fulfilled, or rejected with an automatic refund |
| **Admin** | Manage customers (search, view, block, adjust points), products, code batches, rewards, redemptions, the full ledger and the fraud log |
| **Analytics** | Points earned and redeemed (chart, 7/30/90 days), active customers, outstanding points, code usage %, scans by product, reward activity, top customers, failed claims |
| **Security** | `password_hash`/`password_verify`, PDO prepared statements everywhere, CSRF tokens on every form, output escaping, session regeneration, HttpOnly/SameSite cookies, role checks on every page, open-redirect protection |

---

## Quick start (XAMPP, about 5 minutes)

1. **Install XAMPP** (PHP 8.0 or newer) and start **Apache** and **MySQL** from the XAMPP Control Panel.
2. **Copy the project folder** to `C:\xampp\htdocs\loyalty-rewards` (on macOS: `/Applications/XAMPP/htdocs/loyalty-rewards`).
   *WAMP:* use `C:\wamp64\www\loyalty-rewards`.
3. **Create the database:** open <http://localhost/phpmyadmin> → **Import** →
   - import `database/schema.sql` (this creates the `loyalty_rewards` database and its tables)
   - then import `database/seed.sql` (demo users, products, rewards, codes and 30 days of history)
4. **Configure:** copy `.env.example` to `.env`. The defaults already match XAMPP (`root` with no password). If you skip this step, the app falls back to `.env.example`.
   If your folder name is different, update `APP_URL`, because it is printed inside every QR code.
5. **Open** <http://localhost/loyalty-rewards>

### Command-line alternative
```bash
mysql -u root < database/schema.sql
mysql -u root < database/seed.sql
cp .env.example .env
```

### Demo logins

| Role | Email | Password |
|---|---|---|
| Admin | `admin@boxrewards.test` | `Admin@123` |
| Customer | `customer@boxrewards.test` | `Customer@123` |

Other demo customers (`rahul@`, `anita@`, `vikram@`, `meera@` at boxrewards.test) use `Customer@123`.

### Demo codes to try (unused in a fresh seed)
```
84KJ-9J9S-RLSN   NM89-ZLBM-AA95   E4HF-WFQ2-YLGT   KCUZ-RPDP-ZCJS   N5SA-CQPB-R8DH   (Premium Tea, 20 pts each)
6NJC-QKN9-2VH9   → already used by another customer (shows the duplicate protection)
R9Z6-SPN6-MMSX   → disabled by admin
```
Or log in as admin → **Codes** → **Print QR** to get a sheet of real, scannable labels.

> **Camera scanning** works on `http://localhost` and on HTTPS sites (a browser rule). To test with a phone on your Wi-Fi, either type the code, or scan a printed label with the phone's normal camera app: the QR opens the claim page directly. For this, set `APP_URL` to your PC's LAN IP, e.g. `http://192.168.1.10/loyalty-rewards`, then generate or print the labels again.

---

## Running the tests

```bash
# From the project folder. Windows/XAMPP: C:\xampp\php\php.exe tests\run_tests.php
php tests/run_tests.php
```
- 34 automated tests: code generation and validation, duplicate and race-condition protection, rate limiting, redemptions and refunds, ledger integrity, login.
- Uses a **separate** `loyalty_rewards_test` database, so your data is never touched.

End-to-end HTTP test (needs the app running with seed data):
```bash
php tests/http_smoke_test.php http://localhost/loyalty-rewards
```
This runs 31 checks that click through the real pages. The manual test plan is in [`docs/TEST_PLAN.md`](docs/TEST_PLAN.md).

---

## Project structure

```
loyalty-rewards/
├── index.php, login.php, register.php, logout.php   ← public pages
├── customer/      dashboard, claim (scan), rewards, history, profile
├── admin/         analytics (index), customers, products, codes, print_codes,
│                  export_codes, rewards, redemptions, transactions
├── api/claim.php  JSON endpoint used by the scanner
├── includes/      db.php (PDO), auth.php (sessions/roles), functions.php (all
│                  business logic), header.php / footer.php (layout)
├── config/        config.php (loads .env)
├── assets/        css/style.css, js/ (app, scanner, admin-charts), vendor/ (bundled libs)
├── database/      schema.sql, seed.sql
├── tests/         run_tests.php, claim_worker.php, http_smoke_test.php
├── docs/          TEST_PLAN.md
├── README.md, ASSUMPTIONS.md, ARCHITECTURE.md, AI_LOG.md, .env.example
```

**Where to look first:** `includes/functions.php` holds all the important logic (`claim_code`, `redeem_reward`, `create_code_batch`, …). The pages are thin: they validate input, call a function, and show the result.

## Troubleshooting

| Problem | Fix |
|---|---|
| "Database connection failed" | Is MySQL started in XAMPP? Did you import `schema.sql`? Do the `.env` DB settings match? |
| CSS missing or links broken | `APP_URL` in `.env` must match the folder URL exactly |
| "Session expired" on submit | The form was open too long or cookies are blocked. Refresh and try again |
| Camera won't start | Use `localhost` or HTTPS and allow camera permission, or just type the code |
| "Too many invalid attempts" | Wait 15 minutes, or run `DELETE FROM claim_attempts;` in phpMyAdmin |

## Third-party libraries (bundled, MIT/Apache licences)
- [html5-qrcode](https://github.com/mebjas/html5-qrcode) for camera QR scanning
- [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) for drawing QR labels
- [Chart.js 4](https://www.chartjs.org/) for analytics charts
