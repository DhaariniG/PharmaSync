# PharmaSync

PharmaSync is a web-based pharmacy management system built for the UCSC
group project (SCS2202 / IS2102, CS Group 46). Five kinds of user work in
one system on one MySQL database:

| Role | What they do |
|---|---|
| Customer | browse medicines, upload prescriptions, order online (pickup or home delivery), pay cash or with PayHere sandbox, track orders |
| Pharmacist | review prescriptions, review and prepare online orders (FEFO stock), hand over pickups, sell at the counter (POS), view delivery issues, sales report |
| Inventory Manager | medicines, batches, suppliers, purchase orders, returns, stock alerts, inventory reports |
| Admin | staff accounts, purchase order approvals, assign deliveries, view prescriptions, audit logs, reports, settings |
| Delivery Partner | accept and deliver assigned orders, collect Cash on Delivery, report delivery issues |

Plain PHP + MySQL (PDO) + HTML + CSS + basic JavaScript. No framework.
Approved exceptions only: PayHere sandbox, PHPMailer (`lib/PHPMailer`) and
the Lucide icon file (`public/assets/js/lucide.min.js`). See `CLAUDE.md`
for the coding rules and `SPEC.md` for what is built.

---

## Folder map (MVC)

Every request: `public/index.php` -> `app/core/Router.php` -> a controller
method -> a model (all SQL) -> a view (display only).

| Folder / file | What is in it |
|---|---|
| `public/index.php` | the front controller: the only PHP file the browser opens |
| `public/assets/` | CSS (one folder per role), JS, images |
| `config/config.php` | constants (database, paths, store details, tax) |
| `config/helpers.php` | small functions used in views: `e()`, `url()`, `money()`, `dt()`, `csrf_field()`, ... |
| `config/routes/<module>.php` | the routes of one module (`config/routes.php` loads them all) |
| `app/core/` | framework-free base classes: `Router`, `Controller`, `Model`, `Database`, `Session`, `Status` (all status values), `Mailer`, `PrescriptionFile`, `PayHere`, `Nic`, `Mobile` |
| `app/controllers/` | one class per screen group, named `<Module><Feature>Controller` |
| `app/models/` | all SQL, named `<Module><Thing>`; shared ones: `User`, `Notification`, `AuditLog`, `SystemSetting`, `OtpCode`, `SmsOutbox` |
| `app/views/<module>/` | the HTML of each screen, plus `partials/` (header, sidebar, footer) |
| `database/` | the SQL files to import (in number order) and the placeholder-image script |
| `docs/SCHEMA.md` | every table and column of the live database |
| `docs/modules/<Module>.md` | how each module works, with viva questions |
| `storage/prescriptions/` | uploaded prescription files (outside `public/`, git-ignored) |
| `lib/PHPMailer/` | the approved mail library (kept, but unused since the NIC change: forgot password uses a simulated SMS code) |

---

## Setup

Two ways are shown for every command: **Windows with XAMPP (PowerShell)**
and **Linux or macOS (bash/zsh)**. Run every command from the project
folder unless the step says otherwise.

> [!WARNING]
> **The SQL files overwrite data.** Every file in `database/` starts with
> `USE pharmasync;` and `001_schema.sql` drops and re-creates the tables.
> Importing them again on a computer that already has a `pharmasync`
> database **deletes everything in it** and puts the demo data back.
> Do not re-import on a database you want to keep. Back it up first:
>
> Windows (PowerShell):
> ```powershell
> New-Item -ItemType Directory -Force backups | Out-Null
> & C:\xampp\mysql\bin\mysqldump.exe -u root --databases pharmasync --result-file=backups\pharmasync_backup.sql
> ```
> Linux / macOS:
> ```bash
> mkdir -p backups
> mysqldump -u root --databases pharmasync --result-file=backups/pharmasync_backup.sql
> ```
> `backups/` is git-ignored. To restore later:
> `mysql -u root -e "source backups/pharmasync_backup.sql"`
> (on Windows: `& C:\xampp\mysql\bin\mysql.exe -u root -e "source backups/pharmasync_backup.sql"`).

### Step 1. Requirements

| What | Version | Why |
|---|---|---|
| PHP | **8.0 or newer** (tested on 8.2) | the code uses `str_starts_with()` (PHP 8) |
| PHP extensions | `pdo_mysql`, `mbstring`, `fileinfo` (required); `gd` (only for step 7) | database access; text functions; checking uploaded files; drawing the demo prescription images |
| Database | **MariaDB 10.4 or newer** (XAMPP ships MariaDB) | the migrations use `ADD COLUMN IF NOT EXISTS`, which **MySQL does not support** |
| Web server | Apache with `mod_rewrite` (XAMPP), **or** the PHP built-in server | Apache uses the two `.htaccess` files; the built-in server needs nothing |
| Git | any | to clone |

Install:

- **Windows:** install XAMPP (PHP 8.x). Start **Apache** and **MySQL** in the
  XAMPP Control Panel. `pdo_mysql`, `mbstring` and `fileinfo` are on by
  default; `gd` is switched on only for one command in step 7.
- **Ubuntu / Debian:**
  ```bash
  sudo apt install php-cli php-mysql php-mbstring php-gd mariadb-server git
  sudo systemctl start mariadb
  ```
- **macOS (Homebrew):**
  ```bash
  brew install php mariadb git
  brew services start mariadb
  ```

**Linux / macOS only - database login.** The app connects as `root` with an
empty password (`config/config.php`, the XAMPP default). A fresh MariaDB on
Linux lets `root` in only through `sudo`. On your own development computer,
give `root` an empty password once:
```bash
sudo mysql -e "ALTER USER 'root'@'localhost' IDENTIFIED VIA mysql_native_password USING PASSWORD(''); FLUSH PRIVILEGES;"
```
(Development only. Never do this on a shared or public server.)

Check:
```bash
php -v
php -m        # the list must contain pdo_mysql, mbstring, fileinfo
mysql -u root -e "SELECT VERSION();"
```
On Windows use `C:\xampp\php\php.exe -v`, `C:\xampp\php\php.exe -m` and
`& C:\xampp\mysql\bin\mysql.exe -u root -e "SELECT VERSION();"`.

### Step 2. Clone

Windows (PowerShell) - inside XAMPP's web folder, so Apache can serve it:
```powershell
cd C:\xampp\htdocs
git clone <repository-url> PharmaSync
cd PharmaSync
```
Linux / macOS - any folder:
```bash
git clone <repository-url> PharmaSync
cd PharmaSync
```

### Step 3. Copy the example config files

Both copies are git-ignored, so your own values never reach GitHub.

Windows (PowerShell):
```powershell
Copy-Item config\payhere.local.example.php config\payhere.local.php
Copy-Item config\local.example.php config\local.php
```
Linux / macOS:
```bash
cp config/payhere.local.example.php config/payhere.local.php
cp config/local.example.php config/local.php
```
- `payhere.local.php`: with the placeholders, checkout offers cash only
  ("Online payment is not configured"). Step 8 turns on online payment.
- `local.php`: mail settings for PHPMailer. Optional; mail is not used any
  more (forgot password sends a simulated SMS code), so you can skip it.

### Step 4. Create the database

`001_schema.sql` also creates it, but creating it first makes a
database login problem (step 1) show up now instead of halfway through
the import.
Read the warning at the top of this section if `pharmasync` already exists.

Windows (PowerShell):
```powershell
& C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS pharmasync CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```
Linux / macOS:
```bash
mysql -u root -e "CREATE DATABASE IF NOT EXISTS pharmasync CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

### Step 5. Import the migrations 001 to 029, in this order

`001_schema`, `001a_seed_demo_users`, `002_add_cart_tables`,
`003_add_customer_profile_tables`, `004_link_prescriptions_to_family_members`,
`005_demo_data`, `006_add_password_resets_table`,
`007_add_customer_settings_table`, `008_online_prescriptions_insertions`,
`009_step1a_schema_additions`, `010_seed_step1a_demo_data`,
`011_step1b_followup`, `012_fix_demo_data`, `013_system_settings`,
`014_deliveries_nullable_partner`, `015_prescription_customer_notes`,
`016_payment_notes`, `017_min_shelf_life_setting`, `018_notification_link`,
`019_nic_users_columns`, `020_otp_codes_and_sms_outbox`,
`021_counter_prescriptions`, `022_walk_in_customer`, `023_promotions_and_pickup`,
`024_promo_management`, `025_customer_pickup_enhancements`, `026_delivery_preferences`, `027_delivery_proposal_approval`,
`028_remove_delivery_scheduling`, `029_order_payment_safety`.

The loops below stop at the first file that fails and print its name.

Windows (PowerShell):
```powershell
cd database
$mysql = 'C:\xampp\mysql\bin\mysql.exe'
$files = '001_schema', '001a_seed_demo_users', '002_add_cart_tables',
         '003_add_customer_profile_tables', '004_link_prescriptions_to_family_members',
         '005_demo_data', '006_add_password_resets_table', '007_add_customer_settings_table',
         '008_online_prescriptions_insertions', '009_step1a_schema_additions',
         '010_seed_step1a_demo_data', '011_step1b_followup', '012_fix_demo_data',
         '013_system_settings', '014_deliveries_nullable_partner',
         '015_prescription_customer_notes', '016_payment_notes',
         '017_min_shelf_life_setting', '018_notification_link', '019_nic_users_columns',
         '020_otp_codes_and_sms_outbox', '021_counter_prescriptions', '022_walk_in_customer', '023_promotions_and_pickup', '024_promo_management', '025_customer_pickup_enhancements', '026_delivery_preferences', '027_delivery_proposal_approval', '028_remove_delivery_scheduling', '029_order_payment_safety'
foreach ($f in $files) {
    & $mysql -u root --abort-source-on-error -e "source $f.sql"
    if ($LASTEXITCODE -ne 0) { Write-Host "STOPPED: $f.sql failed"; break }
    Write-Host "ok  $f.sql"
}
cd ..
```
Linux / macOS:
```bash
cd database
for f in 001_schema 001a_seed_demo_users 002_add_cart_tables \
         003_add_customer_profile_tables 004_link_prescriptions_to_family_members \
         005_demo_data 006_add_password_resets_table 007_add_customer_settings_table \
         008_online_prescriptions_insertions 009_step1a_schema_additions \
         010_seed_step1a_demo_data 011_step1b_followup 012_fix_demo_data \
         013_system_settings 014_deliveries_nullable_partner \
         015_prescription_customer_notes 016_payment_notes \
         017_min_shelf_life_setting 018_notification_link 019_nic_users_columns \
         020_otp_codes_and_sms_outbox 021_counter_prescriptions 022_walk_in_customer 023_promotions_and_pickup 024_promo_management 025_customer_pickup_enhancements 026_delivery_preferences 027_delivery_proposal_approval 028_remove_delivery_scheduling 029_order_payment_safety
do
    mysql -u root < "$f.sql" || { echo "STOPPED: $f.sql failed"; break; }
    echo "ok  $f.sql"
done
cd ..
```
You should see 29 `ok` lines. 019-022 (the NIC login change) are safe to
run twice.

### Step 6. Give every user a NIC (one-time backfill)

Everyone logs in with a NIC, but the seed users have none until this runs.
Safe to run twice: the second run says "0 users updated".

Windows (PowerShell):
```powershell
C:\xampp\php\php.exe database\backfill_nic.php
```
Linux / macOS:
```bash
php database/backfill_nic.php
```
Expected: `NIC backfill: 8 users updated.` It keeps every password, email
and phone, and saves the user -> NIC table to
`backups/nic/backfill_table.txt` (git-ignored). The NICs are **demo
placeholders** built from the user id; any match with a real person's NIC
is chance.

### Step 7. Make the demo prescription images

The seeded prescriptions point to `rx_101.jpg` ... `rx_108.jpg` in
`storage/prescriptions/` (git-ignored). This draws them. Needs `gd`.

Windows (PowerShell) - `-d extension=gd` turns GD on for this one run:
```powershell
C:\xampp\php\php.exe -d extension=gd database\make_placeholder_prescriptions.php
```
Linux / macOS:
```bash
php database/make_placeholder_prescriptions.php
```
Expected: `Done: 8 new image(s)` (`0 new` if they already exist).

### Step 8. PayHere sandbox (optional)

Skip this for cash only. For online payment, sign up at
https://sandbox.payhere.lk, add your domain (e.g. `localhost`) under
Settings > Domains & Credentials, and put the sandbox **Merchant ID** and
**Merchant Secret** into `config/payhere.local.php` (made in step 3).
Keep `'sandbox' => true`. Never commit this file.

### Step 9. Start the app

**Windows with XAMPP (Apache):** with Apache running, open
http://localhost/PharmaSync/public

**Any system, PHP built-in server** (no Apache needed). From the project
folder:
```bash
php -S localhost:8000 -t public
```
(Windows: `C:\xampp\php\php.exe -S localhost:8000 -t public`)
Then open http://localhost:8000. Stop it with Ctrl+C.

### Step 10. Log in with a demo account (by NIC)

Everyone logs in with their **NIC** and password (since the NIC change, SPEC
decision 34). All demo passwords are **`Demo@1234`**. The old 9-digit form
(e.g. `831030003V`) works too.

| Role | NIC (login) | Name |
|---|---|---|
| Customer | `198110100001` | Nadeesha Perera |
| Pharmacist | `198210200002` | Dhaariniii |
| Admin | `198310300003` | System Admin |
| Inventory Manager | `198410400004` | Tharindu Jayasuriya |
| Delivery Partner | `198510500005` | Kasun Bandara |
| Customer | `199011000010` | Dilani Silva |
| Customer | `199111100011` | Kavinda Perera |
| Customer | `199211200012` | Anusha Fernando |

> **The NICs above are demo placeholders** made by `database/backfill_nic.php`
> (step 6) from the user id. They only pass the format checks; any match with
> a real person's NIC is chance. Replace them (Admin > Accounts > Correct NIC)
> before any real use.

Full list with the old forms and emails: `docs/SCHEMA.md` section 1.
Forgot password sends a code by (simulated) SMS: log in as Admin and open
**SMS Inbox (demo)** to read it. The Admin's Settings screen holds
"Minimum shelf life (days)" (default 7): a batch with fewer days left before
expiry cannot be sold.

### Before the final demo: switch off error display

`config/config.php` has `define('APP_ENV', 'dev');`. In `dev`, PHP errors
and database error details are shown on the page, which is useful while
building. Change it to `'prod'` for the final demo: errors then go to the
PHP error log only and users see a plain message.

---

## Who owns which module

| Module | Owner | Controllers (`app/controllers/`) | Models (`app/models/`) | Views | Routes | Doc |
|---|---|---|---|---|---|---|
| Pharmacist + Auth | Gowrienathan | `Pharmacist*` (Base, Customer, Dashboard, DeliveryIssue, History, Medicine, Notification, Order, Prescription, Report, Sale, Settings), `AuthenticationController`, `HomeController` | `Pharmacist*` (Customer, Dashboard, DeliveryIssue, Medicine, Notification, Order, Prescription, Profile, Report), `PhysicalSale` | `app/views/pharmacist/`, `app/views/authentication/` | `config/routes/pharmacist.php`, `authentication.php`, `shared.php` | `docs/modules/Pharmacist.md` |
| Customer | Majika | `Customer*` (Cart, Catalog, Checkout, Dashboard, Feedback, GuestAccess trait, Home, Notification, Order, Payment, Prescription, Product, Profile, Settings, StockRequest) | `Customer*` (Address, Cart, CounterPurchase, FamilyMember, Feedback, Medicine, Notification, Order, Payment, Prescription, Settings, StockRequest); `app/core/PayHere.php` | `app/views/customer/` | `config/routes/customer.php` | `docs/modules/Customer.md` |
| Admin + Delivery Partner | Daluwaththa | `Admin*` (Account, AuditLog, Base, Dashboard, Delivery, Feedback, Inventory, Notification, Order, Prescription, Profile, PurchaseOrder, Report, Settings, Sms, Supplier), `DeliveryPartner*` (Base, Dashboard, Delivery, Notification, Profile) | `Admin*` (Account, AuditLog, Delivery, Feedback, Inventory, Notification, Order, Prescription, PurchaseOrder, Report), `DeliveryPartner*` (Delivery, Notification, Profile) | `app/views/admin/`, `app/views/deliveryPartner/` | `config/routes/admin.php`, `deliveryPartner.php` | `docs/modules/Admin.md`, `docs/modules/DeliveryPartner.md` |
| Inventory Manager | Zaidh | `InventoryManager*` (Alert, Base, Batch, Dashboard, Medicine, Notification, Profile, PurchaseOrder, Report, StockMovement, StockRequest, Supplier, SupplierReturn) | `Inventory*` (Batch, Medicine, Notification, PurchaseOrder, Report, StockMovement, StockRequest, Supplier, SupplierReturn) | `app/views/InventoryManager/` | `config/routes/inventoryManager.php` | `docs/modules/InventoryManager.md` |

**Shared by everyone** (agree before changing): `app/core/*`, `config/*`,
`public/index.php`, the shared models `User`, `Notification`, `AuditLog`,
`SystemSetting`, the stock rule `InventoryBatch::sellableSql()` /
`medicineStockSql()`, `app/views/errors/`, and `docs/SCHEMA.md`.

---

## Rules in one breath

Thin controllers (`requireRole()` first, then `verifyCsrf()` on POST), all
SQL in models with prepared statements, views only print through `e()`,
every form has `csrf_field()`, status words come from `app/core/Status.php`,
soft delete only (Inactive), and every schema change is a NEW numbered file
in `database/`. Details: `CLAUDE.md`.

## Promo codes and scheduled pickup (migrations 023–024)

Existing installations: back up the database. Import any missing migrations 023 through 029 in sequence (028 needs 026 and 027 first; it removes what they added). Do not rerun the initial schema or demo data. Fresh installations: apply migrations in the order above.

- Admin → Promo Codes: create, edit discount/date/limit/activation settings, activate/deactivate, delete (permanently retire) and inspect usage history. All writes require the Admin role and CSRF protection; changes are recorded in the Order audit module.
- Dates are optional and inclusive in Asia/Colombo time. Usage limits are optional and apply globally to all customers; each successfully placed order consumes one use, including orders later cancelled, rejected or left unpaid. Applying a code to a cart does not reserve a use. Checkout locks and revalidates the promotion in its transaction. A failed transaction does not consume a use.
- Existing usage is backfilled from order snapshots. Deletion is soft, code text cannot be renamed or reused, and old orders retain their discounts. Usage history includes order status and the current recorded order discount after any pharmacist adjustments, not necessarily paid revenue.
- Enter `HEALTH30` in the cart for 30% off the medicine subtotal before tax. Codes are stored in `promo_codes`; the applied code is stored on the customer's cart and snapshotted on the order. Adjusting quantities preserves the order's original percentage. No delivery fee is added.
- Select store pickup and choose a **mandatory** date/time at checkout. Slots cover today and the next six days, 9 AM–7 PM Mon–Sat and 9 AM–4 PM Sunday, with two hours of lead time (Asia/Colombo). A slot is a requested pickup time; staff still review and prepare orders through the original workflow. No automatic recurring orders or new order statuses. Pickup slots have no capacity limit.
- Old orders retain their existing prices and have no scheduled pickup.
- Run `php tests/promo_pickup_test.php` for a database-free check of the pricing, promo validation, and pickup-slot logic.

## Customer and pickup enhancements (migration 025)

After backing up your database, import `database/025_customer_pickup_enhancements.sql` once you have applied 024. Do not reimport the base schema. If you rerun 025, rerun 028 afterwards (025 would bring the removed capacity setting back). It adds collection-verification fields to `online_orders`; its original capacity setting and booking index are removed by migration 026. Existing records are retained.

- **Available offers:** signed-in customers see all currently available promo codes on Dashboard and Cart; apply directly from Cart. Inactive, scheduled, expired, deleted or exhausted codes are hidden. Existing checkout validation remains authoritative.
- **Prescription expiry warnings:** Dashboard and My Prescriptions show approved prescriptions expiring within 72 hours. This is an on-screen warning, not a background notification or an extension of validity.
- **Reschedule pickup:** My Orders > order details allows owners of pending-review, approved, preparing or ready-for-pickup orders to choose another slot. The same seven-day window and two-hour lead time apply. Pharmacists receive an in-app notification. No delivery or terminal orders can be rescheduled. Existing legacy pickup orders can also choose a valid slot if still active.
- **Collection verification:** When staff mark a pickup order ready, a six-digit collection code becomes visible only to its owner on My Orders > order details. Older ready orders and expired codes have a Generate collection code button. Codes expire seven days after the later of readiness and scheduled collection; valid codes may be extended on rescheduling. Five incorrect attempts lock verification for 15 minutes. Staff must verify the code and check the customer's photo ID before handing over. Successful collection invalidates the code and records `pickup_verified_at`. The code is never written to order notes, audit logs or notifications. Home delivery does not require a collection code.
- **Local key:** `storage/pickup-code.key` is generated automatically on first use and is ignored by Git. PHP/Apache must be able to write in `storage/`, which is outside public/ and denied by `.htaccess`. Keep this key private and preserve it together with database and prescription backups when updating the project. If lost, previously generated codes will need regeneration by their owners. Never commit or distribute this key.
- Store pickup scheduling remains **mandatory**.

### Verification before demo

Run `php tests/promo_pickup_test.php` and `php tests/pickup_enhancements_test.php` for database-free checks. For live testing, see `docs/PICKUP_ENHANCEMENTS_TEST_PLAN.md`.

## Scheduled home delivery removed (migration 028)

Migrations 026 and 027 added a preferred delivery date/time window and pharmacist rescheduling proposals. That feature has been removed: home delivery is always "as soon as possible" again, exactly as before 026. Back up the database, then apply `database/028_remove_delivery_scheduling.sql` after 027. It drops the ten scheduling columns and their indexes from `online_orders` (orders, payments and deliveries are kept) and clears the old pickup-capacity setting/index again. The checkout, My Orders, Pharmacist dashboard/order pages, Admin assignment and Delivery Partner steps no longer read or show any delivery preference, and `tools/expire_delivery_proposals.php` and its scheduled task are gone (delete the Windows Task Scheduler / cron entry if you created one). Store pickup scheduling is unchanged.

## Order and payment safety (migration 029)

Apply `database/029_order_payment_safety.sql` after 028. It adds two tables and one ENUM value; no existing row changes.

- **Packed stock is checked at pickup too.** Handover runs the same check as a delivery dispatch: every packed batch must still meet the minimum shelf life and match the stock ledger. A customer cannot reschedule a packed pickup beyond the day its medicines are still safe to hand over.
- **Return packed medicines.** On a packed order still in the pharmacy (Preparing, Ready for pickup, Ready for dispatch) the Pharmacist can **Return medicines and re-pick** (back to Approved, then Start preparing again) or **Cancel order** (e.g. never collected). Stock goes back to its batch with a `Return` ledger row, or is written off when "damaged" is ticked. An online payment becomes a refund to settle (below). A delivery not yet on the road is reset (re-pick) or marked `Cancelled` (cancel).
- **Damaged parcels are never re-sent.** When a Delivery Partner reports `Package damaged`, the pack is written off and the order goes back to Approved for a fresh FEFO pick.
- **No stray delivery records.** If an order that went back to Approved (re-pick or damaged parcel) is then cancelled by the customer or rejected by the Pharmacist, its delivery record is marked `Cancelled`, so it no longer counts as an open delivery.
- **Admin > Payment Issues.** Money the pharmacy must settle by hand is now a row instead of a note: refunds owed after a cancel/reject/reduction, a PayHere payment that arrived for a cancelled order, a second PayHere charge, the extra paid when the pharmacist reduced the order during payment, and cash-on-delivery differences. The Admin marks each one resolved with a note (e.g. the bank reference). PayHere money is never thrown away any more; the same PayHere message twice is recorded once. Chargebacks notify every Admin.
- **Cash on Delivery** must be more than 0; a shortfall or overpayment opens a payment issue instead of only a note.
- **Counter sales**: cancelling or editing a sale locks it, so a double click can no longer return the stock twice.
- **Login**: 5 wrong passwords for an account (or 20 from one computer) within 15 minutes pause logging in for 15 minutes. The message is the same for every failed login.
- **Settings**: `DB_*`, `APP_ENV` and `BASE_URL` can now be set in `config/local.php` (see `config/local.example.php`). Use `APP_ENV = 'prod'` and a non-root database user on any server other people can reach. The PayHere sandbox "trust the return page" demo switch now only works for a browser on the same computer as XAMPP.

Run `php tests/order_safety_test.php` for the database-free checks of 028/029.
