# AI Development Log

This project was built with an AI assistant (Claude) in one session. It started from the assignment brief and worked step by step: plan, code, test, inspect, fix. Below are the main prompts and interactions, followed by the **mistakes the AI made and how each one was caught and fixed**. Every mistake listed really happened during this build and was caught by the tests or the screenshots described.

---

## Prompts / interactions

### 1. Project brief and plan
**Prompt:** *"Build a complete, modern Customer Loyalty Rewards System for a factory that sells physical products in boxes… HTML, CSS, JavaScript, PHP, MySQL… runs locally on XAMPP/WAMP… beginner-friendly, don't overcomplicate."*
**AI output:** A folder layout (public pages / `customer/` / `admin/` / `includes/` / `database/` / `tests/`), the decision to use **no framework and no Composer** so it runs by copying into `htdocs`, and to **bundle JS libraries locally** instead of using CDNs so it works offline.
**Kept as is.**

### 2. Database design
**Prompt:** *"Design the MySQL schema. Codes must be one-time-use and duplicates impossible; we need an audit trail of points."*
**AI output:** 8 InnoDB tables, `UNIQUE(code)`, a status enum on codes, an append-only `point_transactions` ledger with `balance_after`, a cached `users.points_balance`, and `claim_attempts` for rate limiting and fraud review.
**Kept.** The ledger-vs-balance consistency check was added later as an automated test.

### 3. Unique code format
**Prompt:** *"How should codes look so they're easy to type from a box but impossible to guess?"*
**AI output:** 12 characters from a 32-character alphabet without 0/O/1/I, grouped `XXXX-XXXX-XXXX`, generated with `random_int()`. The 12th character is a weighted check character, so typos are rejected before touching the DB. `normalize_code()` accepts lowercase input, spaces, or the full QR URL.
**Kept.** Unit tests cover the format, 10,000-code uniqueness, typo rejection and URL extraction.

### 4. Claiming logic and race conditions
**Prompt:** *"Make sure two people scanning the same box at the same moment can't both get points."*
**AI output:** `claim_code()` inside a transaction: `SELECT … FOR UPDATE`, then `UPDATE … WHERE status='unused'`, check `rowCount() === 1`, then update the balance and ledger and commit. Failures are logged *after* the rollback, so the log isn't rolled back with them.
**Kept.** Proven with a 20-process concurrency test (see Mistake 2).

### 5. QR codes and scanning
**Prompt:** *"Customers should be able to scan with their phone, even without our app."*
**AI output:** Each QR contains a URL `APP_URL/customer/claim.php?code=…`. A phone camera opens it, login is enforced with a return-to-URL, and the code is auto-claimed. The in-page scanner (html5-qrcode) extracts the code from the same URL. Labels are drawn in the browser with qrcode-generator and printed or saved as PDF.
**Verified** by decoding a rendered label with OpenCV. It returned the exact claim URL.

### 6. Admin analytics
**Prompt:** *"Admin dashboard showing points earned, redeemed, active customers and reward activity."*
**AI output:** 8 KPI cards (including outstanding points liability and failed claims in 24h), a Chart.js line chart of earned vs redeemed with a 7/30/90-day toggle (missing days filled with 0 in PHP), scans by product, reward activity, top customers and latest redemptions.
**Adjusted** after the screenshot review (Mistake 5).

### 7. Automated tests
**Prompt:** *"Write tests a beginner can run without installing PHPUnit."*
**AI output:** `tests/run_tests.php`, a 30-line home-made harness plus 34 tests against a separate `loyalty_rewards_test` database. Also `tests/http_smoke_test.php`, which drives the real pages with cURL (31 checks), and a manual test plan.
**Kept.**

### 8. Visual review
**Prompt:** *"Take screenshots of every main page at desktop and mobile size and check for layout bugs and JS console errors."*
**AI output:** Headless Chrome screenshots of 12 pages. This review found Mistakes 4 and 5 and a missing favicon 404, and all three were fixed.

---

## AI mistakes and fixes

### Mistake 1: SQL string literals written with double quotes
**What happened:** The first version of `functions.php` had queries like `UPDATE product_codes SET status = "used" … WHERE status = "unused"`. This works in MySQL's default mode, but in `ANSI_QUOTES` mode (common on managed hosting and some MariaDB setups) double quotes mean *column names*, so the query would fail or match nothing.
**How it was caught:** The AI's own review of the SQL right after writing the file.
**Fix:** All SQL string literals were changed to standard single quotes (`'used'`). The rule from then on was single quotes for SQL values only.

### Mistake 2: The race-condition test used `pcntl_fork()` with a shared DB connection
**What happened:** The first concurrency test forked 20 child processes. Each child inherited the parent's open MySQL connection, and when a child exited, PHP closed that *shared* socket. Result: `SQLSTATE[HY000] 2006 MySQL server has gone away`, which crashed the rest of the suite. `pcntl` also doesn't exist on Windows, where most XAMPP users are.
**How it was caught:** Running `php tests/run_tests.php`. 21 tests passed, then the race test failed and a fatal error stopped everything.
**Fix:** A small `tests/claim_worker.php` script was added. The test now starts 20 **separate PHP processes** with `proc_open()`, each with its own connection, just like 20 real web requests. It works on Windows, macOS and Linux, and confirms that **exactly 1 of 20** simultaneous claims succeeds.

### Mistake 3: The IP rate limit would lock out honest customers
**What happened:** The first rate limit counted failed attempts by `user_id OR ip_address` against the same threshold of 5. On XAMPP every user is `127.0.0.1`, and in real life a whole office or a mobile carrier NAT shares one IP. One person mistyping 5 times would have blocked *everyone* on that network.
**How it was caught:** Reviewing the rule while thinking through how the app would be tested on localhost.
**Fix:** `is_rate_limited()` now keeps a strict per-user limit (5) and a looser per-IP limit (5 × 4 = 20). Two new tests cover this: an honest user on a shared IP is *not* blocked, and an IP spraying guesses across 20 accounts *is* blocked.

### Mistake 4: "₹500 Gift Voucher" showed as "â‚¹500 Gift Voucher"
**What happened:** `seed.sql` contains UTF-8 text (₹), but the file didn't say which character set it uses. When imported through a client defaulting to latin1, the bytes were stored double-encoded. phpMyAdmin usually gets this right, but the command-line import did not.
**How it was caught:** The admin analytics screenshot showed the garbled text.
**Fix:** `SET NAMES utf8mb4;` was added to the top of both `schema.sql` and `seed.sql`. This was verified by re-importing with `--default-character-set=latin1` (the worst case). The value now reads `₹500` correctly.

### Mistake 5: The "Stop" button was visible although it had the `hidden` attribute
**What happened:** On the scan page, both "Start camera" and "Stop" were shown. The `.btn { display: inline-flex }` rule overrides the browser's built-in `[hidden] { display: none }`, so `hidden` had no effect.
**How it was caught:** Screenshot review of `customer/claim.php`.
**Fix:** A global `[hidden] { display: none !important; }` rule was added. In the same review, the KPI cards wrapped unevenly (5 + 3), so `.grid-4` was changed to a fixed 4-column grid that becomes 2 columns, then 1, on smaller screens.

### Mistake 6 (minor): Undefined array key warning on the analytics page
**What happened:** `$days = in_array((int)($_GET['days'] ?? 30), …) ? (int)$_GET['days'] : 30;` reads `$_GET['days']` a second time *without* the `??` fallback, so visiting `admin/index.php` with no query string logged `Warning: Undefined array key "days"`.
**How it was caught:** The PHP built-in server log during the HTTP smoke test.
**Fix:** The value is read once into `$days`, then validated against `[7, 30, 90]`.

---

## Final verification
- `php tests/run_tests.php` → **34 passed, 0 failed**
- `php tests/http_smoke_test.php` → **31 passed, 0 failed**
- 12 headless-Chrome screenshots (desktop and mobile) → no JS console errors
- Printed QR label decoded with OpenCV → correct claim URL
