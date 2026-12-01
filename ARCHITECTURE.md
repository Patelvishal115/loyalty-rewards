# Architecture

## 1. Overview

BoxRewards is a classic **server-rendered PHP application** (no framework) backed by MySQL. Each page is a PHP file that:

1. includes `includes/auth.php` (session, config, DB, helpers),
2. checks the user's role (`require_customer()` / `require_admin()`),
3. on POST: checks the CSRF token → calls a business function in `includes/functions.php` → stores a flash message → redirects (Post/Redirect/Get),
4. on GET: queries the data it needs and renders HTML with the shared header and footer.

JavaScript only adds conveniences (camera scanning, AJAX claim, charts, confirm dialogs). Every core action also works without JS.

```mermaid
flowchart LR
    subgraph Browser
        C[Customer pages<br/>dashboard · claim · rewards · history]
        A[Admin pages<br/>analytics · customers · products<br/>codes · rewards · redemptions]
        S[scanner.js<br/>html5-qrcode]
        CH[admin-charts.js<br/>Chart.js]
        P[Phone camera app]
    end

    subgraph "Apache + PHP (XAMPP/WAMP)"
        AU[includes/auth.php<br/>sessions · roles · CSRF]
        F[includes/functions.php<br/>claim_code · redeem_reward<br/>create_code_batch · adjust_points<br/>update_redemption_status]
        API[api/claim.php<br/>JSON]
        CFG[config/config.php<br/>.env loader]
        DB[includes/db.php<br/>PDO prepared statements]
    end

    M[(MySQL<br/>loyalty_rewards)]

    P -- "QR URL ?code=…" --> C
    S -- "fetch POST" --> API
    C --> AU
    A --> AU
    API --> AU
    AU --> F
    F --> DB
    CFG --> DB
    DB --> M
    CH -. "JSON embedded in page" .- A
```

### Code-claim sequence (the critical path)

```mermaid
sequenceDiagram
    actor Cust as Customer
    participant UI as claim.php / scanner.js
    participant API as api/claim.php
    participant F as claim_code()
    participant DB as MySQL

    Cust->>UI: scan QR or type code
    UI->>API: POST code + csrf_token
    API->>API: logged-in customer? CSRF valid?
    API->>F: claim_code(user, input, ip)
    F->>DB: count recent failed attempts (user / IP)
    alt rate limited
        F-->>API: "Too many attempts"
    end
    F->>F: normalize_code() + check character
    F->>DB: BEGIN
    F->>DB: SELECT … FROM product_codes WHERE code=? FOR UPDATE
    F->>DB: SELECT status FROM users WHERE id=? FOR UPDATE
    alt not found / used / disabled / blocked
        F->>DB: ROLLBACK
        F->>DB: INSERT claim_attempts (fail, reason)
        F-->>API: error message
    else valid
        F->>DB: UPDATE product_codes SET status='used' WHERE id=? AND status='unused'
        F->>DB: UPDATE users SET points_balance = points_balance + pts
        F->>DB: INSERT point_transactions (earn)
        F->>DB: COMMIT
        F->>DB: INSERT claim_attempts (success)
        F-->>API: success, points, new balance
    end
    API-->>UI: JSON
    UI-->>Cust: message + updated balance
```

## 2. Database design

### Entity-relationship diagram

```mermaid
erDiagram
    users ||--o{ point_transactions : has
    users ||--o{ redemptions : makes
    users ||--o{ claim_attempts : makes
    users ||--o{ product_codes : "claims (used_by)"
    users ||--o{ code_batches : "creates (admin)"
    products ||--o{ code_batches : "printed in"
    products ||--o{ product_codes : "identifies"
    code_batches ||--o{ product_codes : contains
    rewards ||--o{ redemptions : "redeemed as"
    product_codes ||--o| point_transactions : "earns"
    redemptions ||--o{ point_transactions : "spends / refunds"

    users {
        int id PK
        varchar name
        varchar email UK
        varchar phone
        varchar password_hash
        enum role "customer|admin"
        enum status "active|blocked"
        int points_balance "cached ledger sum"
        datetime created_at
        datetime last_login_at
    }
    products {
        int id PK
        varchar name
        varchar sku UK
        text description
        int points_value
        bool is_active
    }
    code_batches {
        int id PK
        int product_id FK
        int quantity
        int points_each
        varchar note
        int created_by FK
    }
    product_codes {
        int id PK
        char code UK "XXXX-XXXX-XXXX"
        int product_id FK
        int batch_id FK
        int points
        enum status "unused|used|disabled"
        int used_by FK
        datetime used_at
    }
    rewards {
        int id PK
        varchar name
        text description
        int points_cost
        int stock
        bool is_active
    }
    redemptions {
        int id PK
        int user_id FK
        int reward_id FK
        int points_spent
        enum status "pending|approved|fulfilled|rejected"
        varchar admin_note
    }
    point_transactions {
        int id PK
        int user_id FK
        enum type "earn|redeem|refund|adjust"
        int points "+/-"
        int balance_after
        int code_id FK
        int redemption_id FK
        varchar description
    }
    claim_attempts {
        int id PK
        int user_id FK
        varchar ip_address
        varchar code_entered
        bool success
        varchar reason
    }
```

### Table purposes

| Table | Purpose | Key constraints / indexes |
|---|---|---|
| `users` | Customers and admins | `UNIQUE(email)`, `CHECK(points_balance >= 0)` |
| `products` | Boxed products and points per box | `UNIQUE(sku)` |
| `code_batches` | One print run: which product, how many, who generated it | FK → products, users |
| `product_codes` | **One row per physical box** | `UNIQUE(code)` (no duplicates possible), index on `status`, `used_at` |
| `rewards` | Redeemable catalogue with stock | n/a |
| `redemptions` | Customer redemption requests and workflow status | index on `status` |
| `point_transactions` | **Append-only ledger**: every balance change, with `balance_after` | index `(type, created_at)` for analytics |
| `claim_attempts` | Every claim try (success or failure, with reason) for rate limiting and fraud review | indexes `(user_id, success, created_at)`, `(ip_address, success, created_at)` |

### Design decisions
- **Ledger + cached balance:** `point_transactions` is the source of truth and the audit trail. `users.points_balance` is updated in the *same transaction*, so dashboards don't need to sum the ledger on every page load. A test verifies they always match.
- **Points copied onto each code:** printed boxes keep their promised value even if the product's points change later.
- **Status enums instead of deleting rows:** codes, redemptions and users are never deleted by the app, which keeps the history intact for analytics and dispute resolution.
- **InnoDB everywhere:** needed for transactions, row locks and foreign keys.

## 3. Fraud and duplicate prevention: the layers

| # | Layer | Stops |
|---|---|---|
| 1 | Cryptographically random codes (`random_int`), 32¹¹ space | Guessing codes |
| 2 | Check character validated before any DB query | Typos, random guesses (31 of 32 are rejected for free) |
| 3 | `UNIQUE(code)` in MySQL | Duplicate codes being generated or inserted |
| 4 | `SELECT … FOR UPDATE` + `UPDATE … WHERE status='unused'` + `rowCount()==1` inside a transaction | Two people claiming the same box at the same moment (**tested with 20 parallel processes**) |
| 5 | Rate limit: 5 fails per user / 20 per IP in 15 min | Brute force, bot farms |
| 6 | Every attempt logged with IP and reason; "suspicious accounts" report | Lets admins investigate |
| 7 | Disable code / disable whole batch / block customer | Stolen stock, abusive accounts |
| 8 | Login required, CSRF tokens, session regeneration | Claims made on behalf of others, session hijacking |

Redemptions use the same pattern: the user row and the reward row are locked, so the balance and the stock can't go negative from double-clicks.

## 4. Security checklist
- Passwords: `password_hash()` (bcrypt) and `password_verify()`. Login gives the same error for an unknown email and a wrong password, plus a small delay.
- SQL injection: PDO **prepared statements** with `ATTR_EMULATE_PREPARES = false`. The only interpolated values are integers that have been cast in PHP.
- XSS: every output goes through `e()` (`htmlspecialchars`). Chart data is embedded with `JSON_HEX_TAG`.
- CSRF: per-session token on every POST form and the API, compared with `hash_equals`.
- Sessions: `session_regenerate_id()` on login, logout and password change. Cookies are `HttpOnly` and `SameSite=Lax`, and `Secure` on HTTPS.
- Authorization: role check at the top of every page. Blocked users are rejected on their next request.
- Open redirect: the post-login return URL must be a local path.
- Config: secrets live in `.env`, which is git-ignored. `display_errors` is turned off when `APP_ENV=production`.

## 5. Possible future improvements
Email verification and password reset (PHPMailer + SMTP), points expiry, product images and reward images, multi-language support, a customer referral bonus, a REST API for a mobile app, CAPTCHA after repeated failures, and moving `public/` to a separate web root for production hosting.
