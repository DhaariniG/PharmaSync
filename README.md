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

### Step 5. Import the migrations 001 to 022, in this order

`001_schema`, `001a_seed_demo_users`, `002_add_cart_tables`,
`003_add_customer_profile_tables`, `004_link_prescriptions_to_family_members`,
`005_demo_data`, `006_add_password_resets_table`,
`007_add_customer_settings_table`, `008_online_prescriptions_insertions`,
`009_step1a_schema_additions`, `010_seed_step1a_demo_data`,
`011_step1b_followup`, `012_fix_demo_data`, `013_system_settings`,
`014_deliveries_nullable_partner`, `015_prescription_customer_notes`,
`016_payment_notes`, `017_min_shelf_life_setting`, `018_notification_link`,
`019_nic_users_columns`, `020_otp_codes_and_sms_outbox`,
`021_counter_prescriptions`, `022_walk_in_customer`.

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
         '020_otp_codes_and_sms_outbox', '021_counter_prescriptions', '022_walk_in_customer'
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
         020_otp_codes_and_sms_outbox 021_counter_prescriptions 022_walk_in_customer
do
    mysql -u root < "$f.sql" || { echo "STOPPED: $f.sql failed"; break; }
    echo "ok  $f.sql"
done
cd ..
```
You should see 23 `ok` lines. 019-022 (the NIC login change) are safe to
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
