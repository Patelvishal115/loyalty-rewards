# Assumptions

These decisions were made where the brief left room for interpretation. Each one can be changed easily.

## Business rules
1. **One code = one box = one claim.** A code can be claimed exactly once, by one customer, ever. Used codes are never reset.
2. **Points per box are set per product** (e.g. Premium Tea = 20 pts). The value is copied onto each code when the batch is generated, so changing a product's points later does not change codes that are already printed.
3. **Points do not expire.** Expiry was not requested, and it adds complexity. The ledger keeps dates, so it could be added later.
4. **Redemptions need admin handling.** Rewards are physical items or vouchers, so a redemption starts as *pending*. The admin approves it, marks it *fulfilled* (shipped or handed over), or *rejects* it. Rejecting refunds the points and returns the stock automatically. Points are deducted at request time, so a customer can't spend the same points twice while waiting.
5. **Rewards have limited stock.** A reward with 0 stock is shown as out of stock and can't be redeemed.
6. **Customers must log in to claim.** This keeps every point tied to an account (needed for fraud control). Scanning a QR while logged out leads to login or registration, then returns to the claim automatically.
7. **Admins are created in the database.** There is no public admin sign-up, for security. The seed creates one admin. To add more, register a normal account and run `UPDATE users SET role='admin' WHERE email='…'`.
8. Customers can't change their own email address. This avoids account-takeover tricks without email verification.
9. Currency in the sample data is INR (₹), and the demo names are Indian. Both are just sample data.

## Codes & fraud
10. **Code format:** 12 characters from a 32-character alphabet without the look-alike characters 0/O/1/I, shown as `XXXX-XXXX-XXXX`. The 12th character is a check character, so typos are rejected instantly. With 11 random characters there are about 3.6 × 10¹⁶ possibilities, so guessing a valid code is practically impossible, and the rate limit makes it even harder.
11. **The QR code contains a URL** (`APP_URL/customer/claim.php?code=…`), so any phone camera can open it, not only the in-app scanner. The printed text code is the "scratch code" fallback. Printing an actual scratch-off layer is the packaging supplier's job. The app provides a CSV export for them.
12. **Rate limit:** 5 failed attempts per user, or 20 per IP address, within 15 minutes, blocks further claims temporarily. The IP limit is looser because many honest customers can share one IP (office Wi-Fi, mobile carrier NAT, or everyone on `localhost` during testing). Both values are configurable in `.env`.
13. **Disabling:** admins can disable unused codes individually or per batch (e.g. a pallet was stolen). Used codes can't be disabled, because they are history.
14. Codes are stored in plain text, not hashed, so admins can search and reprint them. They are not secrets once printed on a box.
15. **Blocking a customer** logs them out on their next request and stops claims and redemptions. Their history is kept.

## Technical
16. **No framework, no Composer.** Plain PHP with PDO keeps it beginner-friendly and copy-and-run on XAMPP. JS libraries are bundled locally instead of loaded from a CDN, so the app works without internet.
17. **PHP 8.0+ and MySQL 5.7+ / MariaDB 10.3+** (what current XAMPP and WAMP ship). The `CHECK` constraint on the balance is enforced by MySQL 8.0.16+ and MariaDB. On older versions it is ignored, but the PHP code also prevents negative balances.
18. **All times are stored in UTC.** The PDO session is set to `+00:00`. Display formatting is simple and shows UTC.
19. Customers and admins share one `users` table with a `role` column. This is simpler than two tables, and both use the same login.
20. `users.points_balance` is a **cached total** of the `point_transactions` ledger. It is updated in the same database transaction as each ledger row, and a test checks that they always match.
21. Email verification, password reset by email, and SMS are **out of scope**. XAMPP has no mail server by default, and they weren't requested. These are listed as future improvements in ARCHITECTURE.md.
22. Code batches are capped at 1,000 codes per click to keep requests fast on a laptop. Generate several batches for bigger print runs.
