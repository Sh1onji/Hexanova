



# Hexanova Agency - Customer & Director Portals (Tranche 4/5)

Role-separated PHP + MySQL application. Customers (rows in `traveler`) and the Director (row in `admin`) sign in through separate portals.
The database follows the team's **System Design paper v1.0 (Section C)** and the **Tranche 4 ERD**.

## 1. Requirements
- XAMPP (Apache + MySQL/MariaDB + PHP 8.1 or newer) - https://www.apachefriends.org
- A browser.

## 2. Local setup (XAMPP, Windows)
1. Copy the whole project folder (e.g. `Hexanova`) into `C:\xampp\htdocs\`.
2. In the XAMPP Control Panel **Start** both **Apache** and **MySQL**.
3. Open http://localhost/phpmyadmin -> **Import** -> choose `database/schema.sql` -> **Import**. Then import `database/seed.sql` the same way.
   (Command line: `mysql -u root < database/schema.sql` then `mysql -u root < database/seed.sql`.)
4. **Feature update (packages, booking, slot inventory):** import `database/update_hexanova_features.sql` last. It is safe on a database that already has data and safe to run twice (see section 10).
5. Open http://localhost/Hexanova/login.php (customer) or http://localhost/Hexanova/admin/login.php (Director).

**Laragon:** put the folder in `C:\laragon\www\Hexanova`, start All, then import the three SQL files with HeidiSQL/phpMyAdmin (Laragon's MySQL root password is empty, so set `DB_PASS` to `''` in `includes/config.php`, or set env var `HX_DB_PASS`). Open http://localhost/Hexanova/ (or http://hexanova.test/ with Laragon's auto virtual host).

> Open the site through `http://localhost/...`. Double-clicking a `.php` file will not run it.

## 3. Database configuration
Edit `includes/config.php` if your MySQL settings differ from the XAMPP defaults:

| Setting | Default |
|---|---|
| `DB_HOST` | 127.0.0.1 |
| `DB_NAME` | hexanova |
| `DB_USER` | root |
| `DB_PASS` | (empty) |

`BASE_URL` (the project folder name under htdocs) is detected automatically.

## 4. Test credentials
| Role | Login | Password |
|---|---|---|
| Director / Admin (`admin` table) | username: `director` | `Admin@123` |
| Customer (`traveler` table) | email: `traveler@hexanova.test` | `Traveler@123` |
| Customer (`traveler` table) | email: `kazuha@hexanova.test` | `Traveler@123` |

Seed data: 7 nations, 28 packages, 56 scheduled departures, 7 travelers, 6 bookings (with itemized lines), 11 passenger rows, 4 payments, 2 inquiries.
Expected Total Revenue on the Director dashboard: **PHP 138,000.00**.

## 5. Folder structure (new in Tranche 4)
```
database/schema.sql, seed.sql     SQL schema + sample data
includes/config.php               DB + app settings
includes/db.php                   PDO connection (prepared statements only)
includes/security.php             e() escaping, CSRF, validators (PH mobile, names), helpers
includes/auth.php                 session, login (traveler / admin tables), logout, role guard
includes/kpi.php                  KPI queries (Total Revenue from payment)
includes/layout.php               shared header/footer + menu arrays
register.php  login.php  logout.php          customer account
customer/dashboard.php                       customer home
admin/login.php  logout.php  index.php       Director login + dashboard (Total Revenue)
admin/passengers.php  passenger_edit.php  passenger_delete.php   passenger records (R/U/D)
css/portal.css
```

## 6. Security measures (Tranche 4 requirement 4)
- **Prepared statements only** - every query uses PDO placeholders with `ATTR_EMULATE_PREPARES = false`. No user value is ever concatenated into SQL. `LIKE` input is wildcard-escaped, `LIMIT/OFFSET` are bound integers, filters use whitelists that equal the ENUM values.
- **Validation (server-side)** - rules from the design paper, Section A: name 2-60 chars (letters, spaces, `.` `-` `'`), valid email (max 100), Philippine mobile `09XXXXXXXXX` / `+639XXXXXXXXX`, ENUM whitelists, password strength.
- **Output escaping** - every printed value goes through `e()` (`htmlspecialchars`, ENT_QUOTES, UTF-8).
- **Passwords** - `password_hash()` (bcrypt); one generic error message; temporary lock after 5 failed attempts.
- **Sessions** - HttpOnly + SameSite cookies, `session_regenerate_id` on login, 30-minute idle timeout, `require_role()` on every protected page.
- **CSRF** - every POST form carries a token; deletes and logouts are POST-only.
- **Card data** - the portals never store card numbers, expiry dates or CVV (design paper, Table 7).

Known limit: the login lock is per browser session; production would track IP/account in the database.

## 7. Business rules implemented (from the design paper)
- **Total Revenue** = sum of `payment.amount` where `payment_status = 'paid'` (failed / pending excluded).
- **Deleting a passenger** (admin) keeps the data consistent in one transaction: removes the `booking_traveler` row, lowers `booking.number_of_travelers`, recalculates `total_amount = rate_per_night x travelers x nights`, gives the slot back to `package_schedule.available_slots` (marks a `full` departure `open` again), and removes the `traveler` row if it was only a companion with no account and no other bookings. The lead booker cannot be deleted (cancel the booking instead). If the new total is lower than the amount already paid, billing is flagged for review.
- **Registering** reuses an existing `traveler` row with the same email (design paper, workflow step 6): a companion listed on someone's booking can claim their record by setting a password.
- Email and mobile are required for the lead booker and optional for other travelers. An account holder's email cannot be changed from the passenger page.

## 8. For teammates - how to add your page
```php
<?php
require_once __DIR__ . '/../includes/layout.php';   // loads db(), e(), csrf_*, auth
$user = require_role('admin');                       // or 'customer'; $user['id'] = admin_id / traveler_id

$stmt = db()->prepare('SELECT * FROM `package` WHERE nation_id = :n');   // ALWAYS prepared
$stmt->execute([':n' => $nationId]);

page_header('Packages', 'admin');                    // 'admin' or 'customer'
echo e($row['package_name']);                        // ALWAYS escape output
page_footer();
```
- Every `<form method="post">` needs `<?= csrf_field() ?>` and `csrf_check();` at the top of its POST handler.
- Add your menu link in `nav_items()` in `includes/layout.php` (commented lines show where).
- KPI cards: add `<article class="kpi">...</article>` inside `.kpis` in `admin/index.php`.
- A booking (MJ) = one transaction: check `available_slots`, INSERT `booking` (lead = `current_user()['id']`), one `booking_traveler` per traveler (`passenger_status` = confirmed), reduce `available_slots` (set `full` at 0), INSERT `payment`. Table `package` must be written with backticks.
- `package.package_status = 'inactive'` packages must be hidden from the customer catalog.

## 9. Schema changes since the Tranche 2/3 design paper (for the Systems Analyst)
| Change | Why |
|---|---|
| `traveler.password_hash` (nullable) | customer login; NULL for people who only appear on someone else's booking |
| `booking.payment_deadline` | invoice payment countdown / deadline |
| `package.package_status` (active / inactive) | lets the Director hide a package (FR-14) without deleting it |
| `admin` stays a separate table | Director login is by username; customers and the Director never share a table |
| **Proposed:** `booking_item` | itemized invoice lines (Tranche 4). Not in the ERD yet - agree as a team, or drop it |

The paper's "Won't have: user accounts for travelers" is superseded by Tranche 4, and "online payment processing" remains out of scope (payment rows are records only).


## 10. Package catalog, booking & slot inventory (feature update)
| Page / file | What it does |
|---|---|
| `packages.php` | Public catalog read from the database. Filters: search, nation, price range (per person per night), availability (available / fully booked). Active packages only. |
| `nation_packages.php` + `js/catalog.js` | The 7 `nations/*.html` pages now load their cards from the database through this endpoint (same card design), so price, availability and "inactive = hidden" always match the admin. |
| `forms_payment.php` | Checkout (replaces the old JS-only mock; the old `.html` pages just redirect). Login required. Pick a departure, travelers, payment method; live itemized summary. Saved by `create_booking()`. |
| `confirmation.php?ref=HXN-XXXXXX` | Invoice read from the database: customer, package, persons, price per person, subtotal, total, travelers, payment status. Owner only. |
| `admin/packages.php` | All packages (also inactive; archived under a filter): price, capacity, total / occupied / remaining slots, status. Add, Edit, Slots, Activate/Deactivate, Delete. |
| `admin/package_edit.php` | Create / edit a package (nation, name, description, price, slot capacity, status, picture). |
| `admin/package_slots.php` | Departures of a package: add, close/reopen, delete (only if never booked). |
| `admin/package_status.php`, `admin/package_delete.php` | POST-only handlers (CSRF). |
| `includes/catalog.php`, `includes/inventory.php` | Shared queries, the card renderer, and ALL booking / inventory transactions. |

**Slot model (unchanged from the design paper):** capacity per departure = `package.max_group_size`; `package_schedule.available_slots` is what is left; occupied = capacity - available = travelers on pending/confirmed bookings. `package_status` (active/inactive) is a separate switch from availability:
active + slots left = bookable; active + no slots = visible as "Fully booked", not bookable; inactive = hidden from customers and refused by the booking code, but still managed in the admin and its bookings are kept.

**Booking = one transaction.** The departure row is locked (`FOR UPDATE`), the package must be active, the slots are checked, then booking + booking_traveler rows + `booking_item` line + pending `payment` row are written and the slots are taken (`available_slots >= n` guard, UNSIGNED column). Any failure rolls everything back, so a failed booking never reduces inventory. Prices come from `package.rate_per_night x nights x travelers` in the database; nothing numeric from the browser is trusted. The invoice reference is `booking.booking_reference` (`HXN-` + 6 characters, UNIQUE). A single-use form token (plus redirect-after-post) prevents duplicate submissions.

**Duplicate booking rule:** one customer cannot create another pending or confirmed booking for the same package and departure date. A different date or a different customer is allowed, as long as slots remain. Cancelled/completed bookings do not block a new booking.

**Payments:** there is no payment gateway (out of scope). A new booking is `pending` with a `pending` payment row, so it does not count as revenue until its payment is marked paid. The Director can mark a pending payment paid from the bookings list; the transaction changes the payment to `paid` and confirms the booking. When Card is selected, the checkout requires a 16-digit card number, valid MM/YY expiry and 3-4 digit CVV. Card inputs have no `name` attribute and are never sent to the server.

**Deleting a package:** never booked -> really deleted (with its empty departures). Any booking history -> **archived** (`package.deleted_at` set, status inactive): hidden from customers and the default admin list, bookings/payments/passengers untouched. Use the Archived filter to Restore.

**New columns:** `package.image_path` (card picture) and `package.deleted_at` (archive marker). Prices in the old hardcoded nation pages differed from the database in places; the database prices are now the only prices.


## 11. Running on Linux (Arch example)
1. Install: `sudo pacman -S php mariadb git` (Debian/Ubuntu: `sudo apt install php php-mysql mariadb-server git`).
2. Start MariaDB: `sudo mariadb-install-db --user=mysql --basedir=/usr --datadir=/var/lib/mysql` then `sudo systemctl enable --now mariadb`.
3. Enable `extension=mysqli` and `extension=pdo_mysql` in `/etc/php/php.ini`.
4. Import `database/schema.sql`, `seed.sql`, then `update_hexanova_features.sql` with `sudo mariadb < file.sql`.
5. Create a database user (MariaDB's `root` cannot log in over TCP without a password on Linux):
   `CREATE USER 'hexanova'@'localhost' IDENTIFIED BY '<password>'; GRANT ALL PRIVILEGES ON hexanova.* TO 'hexanova'@'localhost';`
6. Give the app its login through environment variables, so no password is written in the repo:
   `export HX_DB_USER=hexanova HX_DB_PASS=<password>` (also `HX_DB_HOST`, `HX_DB_PORT`, `HX_DB_NAME`).
7. Run from the project folder: `php -S 0.0.0.0:8000`, then open http://localhost:8000/login.php.

Never commit a real password or edit `includes/config.php` with one.

## 12. Inquiries (public form + Director inbox)
| Page / file | What it does |
|---|---|
| `inquire.php` | Public form. Server-side validation (name, email, 10-2000 char message), CSRF token, hidden spam-trap field. Saves to `inquiry` (status `Pending`). `inquire.html` redirects here. |
| `admin/inquiries.php` | Director inbox: filter by status (Pending / Responded / Closed), read each message, write a reply and set the status. The reply is stored on the inquiry; nothing is emailed (no mail server is in scope). |

## 13. Customer bookings and cancellation
| Page / file | What it does |
|---|---|
| `customer/dashboard.php` | Lists the customer's own bookings (reference, package, dates, travelers, total, status, payment) with a Cancel button. Shows the count of active vs cancelled bookings. |
| `customer/booking_cancel.php` | POST-only handler (CSRF). |
| `includes/bookings_cancel.php` | `cancel_booking()`: one transaction. |

**Cancellation rules:** only the customer who made the booking can cancel it; only `pending` or `confirmed` bookings, and only before the departure date. In one transaction it sets the booking and its passengers to `cancelled`, returns the slots to `package_schedule.available_slots` (capped at the package capacity, reopening a `full` departure), and updates the payment: `paid` becomes `refunded` (excluded from Total Revenue), `pending` becomes `failed`. No money moves, since there is no payment gateway. Any failure rolls everything back. The Director sees the result in `admin/bookings.php` and `admin/passengers.php` (read-only).
