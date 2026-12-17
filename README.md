# QueueLess — Smart Canteen Pre-Order System
Team V Square · M. Kumarasamy College of Engineering (MKCE)

PHP 8 + MySQL/MariaDB (PDO) · Bootstrap 5 · Fetch polling. **No subscriptions.** Payments are **demo only**.

## Setup (XAMPP)
1. Copy this folder to `C:\xampp\htdocs\queueless\`.
2. XAMPP Control Panel → **Start Apache** and **Start MySQL**.
3. Open http://localhost/phpmyadmin → **Import** → choose `database/queueless.sql` → Go. (It drops/recreates the QueueLess tables; remove the DROP section before using real data.)
4. DB connection: edit `config/database.php` (`DB_HOST`, `DB_NAME=queueless_db`, `DB_USER=root`, `DB_PASS=''` are the XAMPP defaults).
5. Open http://localhost/queueless/ and the TV screen at http://localhost/queueless/display/
6. The `config/secret.key` file (OTP HMAC secret) is auto-created on first use. Keep it private.

## Optional staff/admin account
The public admin dashboard does not require an account. A staff/admin account is still needed for the protected staff queue and counter-order pages. Open a terminal in the project folder:
```
C:\xampp\php\php.exe tools\create_admin.php "Your Name" you@college.edu
```
You are prompted for the password (min 10 chars); it is stored with `password_hash()`. The script refuses to run from a browser.

Open `/admin/` directly to use the public admin dashboard. Admin changes are not protected by a login: anyone who can reach this site can manage menu, pricing, offers, pickup slots and token calls. Do not expose this demo system to an untrusted network or the public internet.

## Ordering and preorders
- **On-campus OTP orders:** students scan the canteen QR or enter the rotating display code before checkout. Verified orders have no daily order limit; OTP requests themselves remain rate-limited.
- **Off-site preorder:** a student can place one preorder per local calendar day without scanning a QR. Admin → Dashboard can open/close preorders globally and enable up to two pickup slots at a time (50 places by default); extra existing slots are disabled, not deleted. Preorders require the active refund/missed-pickup policy, include a ₹10 service fee, and reserve one place in the chosen slot. Existing databases should run `database/upgrade_preorder_controls.sql` once.
- **Preorder management:** `/admin/preorders.php` lists upcoming preorder tokens, student, items, amount, payment state and pickup slot, with a printable digital bill for each preorder. A preorder joins the live token queue on its pickup date.
- **Existing database upgrade:** run `database/upgrade_preorder_workflow.sql` once on an existing database. New installations use the updated `database/queueless.sql`.

## What to test
- **OTP/QR:** open the TV display; on the student phone go Menu → checkout after verification → enter the 6-digit code (or scan the QR). Codes rotate every 30s, are stored hashed, single-use per order, rate-limited, and re-validated by the server inside the order transaction.
- **Student login + voice order:** students sign in from `/login.php`; this page only accepts student accounts. On Menu, choose English/Thanglish or Tamil before pressing the microphone. Recognized menu items are added to cart; continue with an OTP order or an available preorder.
- **Counter order + unified queue:** staff → Counter Order creates a token from the same sequence; it never touches a student's allowance. Staff → Queue moves orders accepted → preparing → ready → collected; the TV updates every 2.5s and can announce ready tokens twice after voice is enabled.
- **Admin token calls and paper orders:** open `/admin/calls.php` to review ready tokens with item names, quantities, line/total amounts and payment mode; click Call token to announce it on the TV. If a student does not collect, use **Not received** to move the ready token immediately to **Not collected** on the display. Admin can also select menu items/quantities to create and print a paper counter token; the server prices it, records cash or demo payment, adjusts stock, adds it to the live board immediately, and provides a printable digital bill.
- **Manual token-call test data:** a fresh database includes ten clearly labelled, zero-value `TEST TOKEN CALL` orders (tokens #2–#11). They are ready immediately, consume no stock, and are excluded from sales/profit reports. Use `/admin/calls.php` to call them; they remain available to call again until their test date ends.
- **Existing database test tokens:** run `database/upgrade_test_token_samples.sql` once to add ten zero-value ready test tokens without re-importing the full database. It safely skips adding duplicates if today's test tokens already exist.
- **Existing database upgrade for token calls:** run `database/upgrade_token_announcements.sql` once before using the token call panel on an existing database.
- **Missed pickup:** from Admin → Token calls, confirm **Not received** on a ready token when the student does not collect it. The token immediately moves to the TV board's **Not collected** section. Staff Queue retains its deadline-and-grace-period check for the separate overdue workflow; orders are never marked missed automatically.
- **Admin menu & offers:** admin → Menu & offers can add/edit food, price, cost, stock, availability and image URL/path; create/pause item/category offers. Admin → Sales report shows online orders, paid revenue, item sales and cost-tracked gross profit.
- **Existing database upgrade:** run `database/upgrade_admin_analytics.sql` once on an existing database. Existing orders have unknown historical food costs; profit is tracked for orders placed after item costs are entered.

## Demo-mode payments
On-campus orders require a verified QR/OTP, then receive a token and a printable digital bill after the demo payment is recorded. Online orders record a clearly labelled **demo** payment (`demo_paid`); no actual charge or gateway transaction occurs. Counter orders record pending cash, marked paid when collected. Configure a payment provider before treating online orders as paid or accepting real money.

## Not built yet
Student cart is on the menu page (no separate cart.php) and profile page; food reassignment and staff/policy management pages. Login throttling is session-based (a determined attacker can clear cookies); add IP-based throttling before real use. The TV display and QR scanner load libraries from CDNs, so they need internet access. TV voice announcements use the browser's speech synthesis and require the display operator to enable voice once.
