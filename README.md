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

## Demo accounts

Everyone logs in with their **NIC** and password (since the NIC change, SPEC
decision 34). All demo passwords are **`Demo@1234`**. The old 9-digit form
(e.g. `831030003V`) works too.

> **The NICs below are demo placeholders** made by `database/backfill_nic.php`
> from the user id. They only pass the format checks; any match with a real
> person's NIC is chance. Replace them (Admin > Accounts > Correct NIC) before
> any real use.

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

Full list with the old forms and emails: `docs/SCHEMA.md` section 1.
Forgot password sends a code by (simulated) SMS: log in as Admin and open
**SMS Inbox (demo)** to read it.

---

## Setup (Windows + XAMPP)

1. Install XAMPP and start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Copy the project folder to `C:\xampp\htdocs\PharmaSync`.
3. Create the database `pharmasync`. `001_schema.sql` does this itself
   (`CREATE DATABASE IF NOT EXISTS pharmasync`), so step 4 is enough; in
   phpMyAdmin you may also create it first.
4. Import the files in `database/` in this exact order (phpMyAdmin > Import,
   or the command line below):
   1. `001_schema.sql`
   2. `001a_seed_demo_users.sql`
   3. `002_add_cart_tables.sql`
   4. `003_add_customer_profile_tables.sql`
   5. `004_link_prescriptions_to_family_members.sql`
   6. `005_demo_data.sql`
   7. `006_add_password_resets_table.sql`
   8. `007_add_customer_settings_table.sql`
   9. `008_online_prescriptions_insertions.sql`
   10. `009_step1a_schema_additions.sql`
   11. `010_seed_step1a_demo_data.sql`
   12. `011_step1b_followup.sql`
   13. `012_fix_demo_data.sql`
   14. `013_system_settings.sql`
   15. `014_deliveries_nullable_partner.sql`
   16. `015_prescription_customer_notes.sql`
   17. `016_payment_notes.sql`
   18. `017_min_shelf_life_setting.sql`
   19. `018_notification_link.sql`
   20. `019_nic_users_columns.sql`
   21. `020_otp_codes_and_sms_outbox.sql`
   22. `021_counter_prescriptions.sql`
   23. `022_walk_in_customer.sql`

   From the `database` folder in a terminal:
   ```
   for %f in (001_schema 001a_seed_demo_users 002_add_cart_tables 003_add_customer_profile_tables 004_link_prescriptions_to_family_members 005_demo_data 006_add_password_resets_table 007_add_customer_settings_table 008_online_prescriptions_insertions 009_step1a_schema_additions 010_seed_step1a_demo_data 011_step1b_followup 012_fix_demo_data 013_system_settings 014_deliveries_nullable_partner 015_prescription_customer_notes 016_payment_notes 017_min_shelf_life_setting 018_notification_link 019_nic_users_columns 020_otp_codes_and_sms_outbox 021_counter_prescriptions 022_walk_in_customer) do "C:\xampp\mysql\bin\mysql.exe" -u root < %f.sql
   ```
   To reset the demo data later, import again from `001_schema.sql`.
   019-022 (NIC login change) add the NIC columns, the one-time-code and demo
   SMS tables, the counter prescription table and the one "Walk-in Customer"
   row; each is safe to run twice.
   Then give every existing user a NIC (one-time backfill, safe to run twice:
   a second run reports "0 users updated"):
   ```
   C:\xampp\php\php.exe database\backfill_nic.php
   ```
   The NICs it makes are **demo placeholders** built from the user id (they
   only pass the format, year and day checks); any match with a real
   person's NIC is pure chance. It keeps every password, email and phone and
   saves the table user -> NIC to `backups/nic/backfill_table.txt`
   (git-ignored).
   The Admin's Settings screen holds "Minimum shelf life (days)" (default 7):
   a batch with fewer days left before expiry cannot be sold.
5. Make the demo prescription images (they are git-ignored), from the
   project folder:
   ```
   C:\xampp\php\php.exe -d extension=gd database\make_placeholder_prescriptions.php
   ```
   (`-d extension=gd` switches on PHP's image library just for this run.)
6. Email (optional, not needed): forgot password now uses NIC + mobile + a
   one-time SMS code (simulated, read it in Admin > SMS Inbox (demo)), so no
   mail server is needed. PHPMailer is kept but unused; if you ever switch it
   back on, copy `config/local.example.php` to `config/local.php` (git-ignored)
   with your own Mailtrap sandbox SMTP settings.
7. Online payment: copy `config/payhere.local.example.php` to
   `config/payhere.local.php`. Leave the placeholders for cash only (the
   checkout then says "Online payment is not configured"), or put in your
   own PayHere **sandbox** Merchant ID and Secret. This file is git-ignored.
8. Open **http://localhost/PharmaSync/public** and log in with a demo account.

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
