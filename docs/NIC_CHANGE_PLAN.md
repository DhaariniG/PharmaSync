# NIC Login Change – Change record (branch `fix/nic-login`)

**Final status: DONE.** This file is the record of the whole change (SPEC
decision 34). Each stage's report is in `backups/nic/stageN/REPORT.md`
(git-ignored).

| Stage | What | Status |
|---|---|---|
| 1 | Inspection, design, plan, baseline | DONE |
| 2 | Migrations 019-022 (NIC columns, OTP + SMS tables, counter prescriptions, Walk-in row) | DONE |
| 3 | Helpers: `Nic`, `Mobile`, `OtpCode`, `SmsOutbox` (117 tests) | DONE |
| 4 | One-time NIC backfill (`database/backfill_nic.php`) | DONE |
| 5A | NIC login, one failure message, forced password change | DONE |
| 5B | Register + claim, forgot password with OTP, Admin SMS inbox | DONE |
| 5C | Admin staff + NIC correction, profile rules, email optional, PayHere email rule | DONE |
| 6 | Counter sale NIC link, counter prescriptions, Pharmacist Customers page, Walk-in guards | DONE |
| 7 | Customer counter history, masked NICs on staff screens, Walk-in out of counts | DONE |
| 8 | Fresh-import test, end-to-end regression, security sweep, docs | DONE |
| 6B (follow-up) | "Give online access" in the same step as a counter sale | DONE |

Known limitations: SPEC.md section 9. Viva questions: Part F below.

**Stage 6 finding (no change made):** the sale EDIT screen only changes
quantities of existing lines (minimum 1); it cannot add or remove lines. So
"adding / removing a prescription item on edit" cannot happen, and building it
would change stock logic (forbidden in Stage 6). A sale's counter_prescriptions
row therefore cannot go out of step through edit; cancel keeps the row.

This file has six parts: the agreed design (D1-D13), what the real code
and schema look like today, the conflicts and questions that must be
answered before Stage 2, and the stage plan (files and SQL).

---

## Part A – The design (agreed with the supervisor)

**D1. NIC is the login ID for ALL five roles.** Stored as 12 digits,
unique. Accepted input: 12 digits, or the old format 9 digits + V or X
(any case). Old converts to 12 digits: `19` + the first 2 digits, then the
next 3 (day) digits, then `0`, then the last 4 digits:
`912345678V` -> `199123405678`. Trim spaces. Validation: format, year 1900
to the current year, day digits 001-366 (male) or 501-866 (female).
Nothing else is claimed (NIC authenticity cannot be verified online;
documented limitation).

**D2. One person = one record** in the existing `users` table (extended;
no separate customers table). A record has NIC, name, mobile. An ACCOUNT
is a record with a password: `users.password_hash` becomes nullable. A
record without a password can never log in.

**D3. New `users` columns** (ADD/ALTER only): `nic CHAR(12) NULL UNIQUE`,
`must_change_password TINYINT(1) NOT NULL DEFAULT 0`,
`is_walk_in TINYINT(1) NOT NULL DEFAULT 0`, and `email` becomes nullable
(optional, never used for login or reset). **"Mobile" is the EXISTING
`users.phone` column (decision C1): no new mobile column.** `phone`
becomes nullable (VARCHAR(20) kept) and the application stores it as
`07XXXXXXXX`; accepted input `+947XXXXXXXX`, `947XXXXXXXX`, `07XXXXXXXX`;
not unique, a family can share a phone. Mobile is required by the
application on registration and upgrade, not by a NOT NULL constraint
(Walk-in has none). In this file "mobile" always means `users.phone`.

**D4. One default "Walk-in Customer" row** (role Customer, nic NULL,
mobile NULL, password NULL, is_walk_in = 1). It cannot log in, be edited,
deactivated, or given a password, and it is hidden from Admin account
lists and registration checks.

**D5. Counter sale (POS):** NIC is asked for but NEVER forced.
NIC given and found: sale links to that record (show name and masked
mobile to confirm). NIC given and not found: the pharmacist may create a
record (name and mobile required) or continue as Walk-in. NIC blank or
refused: Walk-in. An invalid NIC shows a message but never blocks the
sale (clear it to continue as Walk-in). Prescription-only items CAN be
sold under Walk-in: keep the existing "I have seen the prescription" tick
and ALSO require patient name, doctor name and prescription date (not in
the future), stored in a new small table linked to the physical sale (not
in the online `prescriptions` table, so the pharmacist queue and reports
are not affected). Shown on the bill.

**D6. Online access for an existing record:**
(a) the pharmacist upgrades it on a new Pharmacist "Customers" page (find
by NIC, create record, upgrade): the system generates a temporary
password, shows it once, sets `must_change_password = 1`; the pharmacist
must tick that they checked the physical NIC; audited.
(b) the customer self-registers with NIC, name, mobile, password; if the
NIC already exists WITHOUT a password, a 6-digit OTP is sent to the mobile
ON FILE (not the typed one) and only after it is verified is the password
set (no duplicates, no direct takeover). If the NIC already has an
account, one neutral message: log in or use Forgot password.

**D7. Forced change:** while `must_change_password = 1` every route except
the change-password page and logout redirects there. Enforced in ONE
central place, not page by page.

**D8. Login failure message is always exactly:** `Invalid NIC or password.`
Same for bad format, unknown NIC, no password, wrong password and
deactivated accounts. A dummy `password_verify` runs when the user is not
found, so timing does not reveal it.

**D9. Forgot password:** NIC + mobile, then 6-digit OTP, then new
password. The OTP table stores only a hash (`password_hash`), 10 minute
expiry, maximum 5 wrong attempts (then the code is dead), one active code
per user and purpose (a new request replaces the old), 60 second cooldown
between requests, `random_int` to generate. The first step always shows
the same message whether or not the details match. Wrong, expired or used
codes show one message: `Invalid or expired code.`

**D10. SMS is simulated:** `sms_outbox` table (id, to_mobile, message,
purpose, created_at) and an Admin-only read-only "SMS inbox (demo)" page
with a visible "Demo only, no real SMS is sent" note. The message text
contains the OTP; documented as a demo limitation. Non-admin roles get 403.

**D11. Customer history:** a customer account also sees counter purchases
linked to their record (read-only, ownership enforced, 404 for other
people's). Pharmacist and Admin lists show the customer name (Walk-in
Customer) and a masked NIC (last 4 digits only).

**D12. Existing data is never deleted:** existing hashes stay. A one-time
backfill gives every existing user without a NIC a unique, VALID-looking
fake NIC (it must pass the validator so the demo accounts can still log
in) and a valid fake mobile if none exists, then prints and saves a table
old email -> new NIC -> mobile to `backups/nic/backfill_table.txt`. Safe to
run twice (only rows with NIC NULL).

**D13.** Changing a mobile number in a profile needs the current password.
A customer cannot change their own NIC; Admin can change staff NICs
(uniqueness enforced, audited). Passwords and OTP codes are never logged
in audit rows.

---

## Part B – What the real code and schema look like (Stage 1 findings)

### B1. Database
- **MariaDB 10.4.32** (XAMPP), PHP 8.2.12. Server `sql_mode` is NOT strict;
  the app's PDO connection turns strict mode on per connection
  (`Database.php`). 35 tables.
- **`users` today:**

  | Column | Type | Null | Notes |
  |---|---|---|---|
  | user_id | int unsigned | no | PK, auto (AUTO_INCREMENT = 16) |
  | full_name | varchar(150) | no | |
  | email | varchar(150) | **no** | **UNIQUE** (`email`) |
  | phone | varchar(20) | **no** | **already exists** |
  | address | varchar(255) | yes | |
  | password_hash | varchar(255) | **no** | bcrypt `$2y$10$` |
  | role | enum(Customer, Pharmacist, Admin, Inventory_Manager, Delivery_Partner) | no | index |
  | last_login | datetime | yes | |
  | status | enum(Active, Inactive, Suspended) | no | index |
  | created_at / updated_at | datetime | no | |

  Indexes: PRIMARY (user_id), UNIQUE `email`, `idx_users_role`,
  `idx_users_status`. **No `nic` and no `mobile` column. There IS a
  `phone` column (NOT NULL)**, used in about 60 places (profiles, Admin
  accounts, deliveries.contact_number is copied from it, PayHere checkout,
  pharmacist/admin order screens).
- **Live rows (8):** user 1 Customer customer@pharmasync.com, 2 Pharmacist,
  3 Admin, 4 Inventory_Manager, 5 Delivery_Partner, 10/11/12 Customers
  (gmail). All Active, all share the `Demo@1234` hash, all phones are
  already in `07XXXXXXXX` form and all different.
- **Roles and customers:** one `users` table for all five roles
  (`users.role`). Extras: `customer_profiles` (DOB, allergies),
  `pharmacist_profiles` (licence), `delivery_partner_profiles` (vehicle).
  There is no separate customers table, which matches D2.
- **"Person" tables (Self/Father...):** `family_members` (id, user_id ->
  users ON DELETE CASCADE, name, relationship ENUM Self/Father/Mother/
  Spouse/Child/Sibling/Other, DOB, notes) and `family_member_health_flags`.
  They are sub-records OWNED by one account and have no NIC.
  `online_orders.family_member_id` and `prescriptions.family_member_id`
  point at them (NULL = the account holder). The NIC change does not touch
  them (see note N3).
- **How the POS stores a customer today:** `physical_orders.customer_id`
  (nullable FK -> users, ON DELETE SET NULL) and `customer_name`
  (free text). `PhysicalSale::createSale()` NEVER sets `customer_id`; it
  stores only the typed name, default `'Walk-in Customer'`. Live data:
  order 4 has customer_id 1 (seed data); orders 14, 15, 16 have
  customer_id NULL with names "Ms.D", "Ms.D", "amal". The Rx tick is saved
  as text in `physical_orders.notes` ("Prescription seen: ...").
- **Password reset:** table `password_resets` (id, email, token UNIQUE,
  expires_at, created_at; 11 old rows). Routes
  `GET/POST /authentication/forgot-password`,
  `GET/POST /authentication/reset-password` (token in the link, sent by
  PHPMailer through `app/core/Mailer.php`; `MAIL_ENABLED` is false in dev).
- **`audit_log.user_id` is NOT NULL**, so a failed login for an unknown
  login ID cannot be audited (this is already the case today).
  `audit_log.module` has no Customer/SMS value: use `Authentication` and
  `User_management`.
- **26 foreign keys point at `users.user_id`**; none at `users.email`.
  Making email nullable breaks no foreign key.

### B2. Code
- **Login:** `AuthenticationController::login()` -> `User::findByEmail()`
  -> `password_verify()` against the row hash or `DUMMY_HASH` (the dummy
  verify for D8 already exists) -> status check (today a DIFFERENT message
  for Inactive: "Your account is suspended or inactive...") ->
  `Session::login(User::toSessionUser($row))` -> `recordLogin` -> audit.
  Today's failure message: `Invalid email or password.`
- **Register:** `AuthenticationController::register()` ->
  `User::emailExists()` / `User::registerCustomer()` (users +
  customer_profiles in one transaction). Customer only.
- **Session:** `app/core/Session.php`, one array in `$_SESSION['user']`
  with keys id, role, name, email, phone, address, dob (built by
  `User::toSessionUser()`).
- **Guards:** `Controller::requireRole()` -> `requireAuth()` ->
  `requireActiveAccount()` (one query per request: `User::currentStatus()`;
  signs out a deactivated user). All in `app/core/Controller.php`.
  **Guest pages do NOT call requireRole:** `CustomerHomeController`,
  `CustomerCatalogController`, `CustomerProductController` use
  `CustomerGuestAccess::allowGuest()`, and `HomeController` /
  `AuthenticationController` have no guard. No controller defines a
  constructor. (Important for D7, see C4.)
- **Every file that reads or writes users.email / password_hash / logs in:**
  - Auth: `AuthenticationController.php`, `User.php` (findByEmail,
    emailExists, update, registerCustomer, emailTakenByOther,
    updateProfile, changePassword, toSessionUser, createPasswordResetToken,
    findPasswordResetToken, updatePasswordByEmail), `Mailer.php`,
    views `authentication/login.php`, `forgot-password.php`,
    `reset-password.php`.
  - Admin accounts: `AdminAccountController.php` (checkContactDetails:
    email required + unique), `AdminAccount.php` (list/search by email,
    find, emailTaken, createStaff writes password_hash, updateDetails),
    views `admin/accounts/index.php`, `create.php`, `detail.php`.
  - Own profile (5 roles, all through `User::updateProfile()` /
    `changePassword()`, all REQUIRE a valid unique email today):
    `CustomerProfileController` + `customer/profile/index.php`;
    `PharmacistSettingsController` + `pharmacist/settings/index.php`;
    `AdminProfileController` + `admin/profile/index.php`;
    `InventoryManagerProfileController` + `InventoryManager/profile/index.php`;
    `DeliveryPartnerProfileController` + `deliveryPartner/profile/index.php`,
    `deliveryPartner/edit-profile/index.php`.
  - Read-only display of a customer's email: `AdminOrder.php` +
    `admin/orders/detail.php`; `AdminPrescription.php` +
    `admin/prescriptions/show.php`; `AdminDelivery.php` +
    `admin/deliveries/detail.php`; `AdminFeedback.php` +
    `admin/feedback/index.php`; `PharmacistOrder.php`,
    `PharmacistPrescription.php` (selected, shown on details).
  - PayHere: `CustomerPayment::forCheckout()` selects `u.email`;
    `PayHere::checkoutFields()` sends it to PayHere (see C3).
- **Demo accounts were seeded** by `database/001a_seed_demo_users.sql`
  (users 1-5, plus their profile rows), repeated with INSERT IGNORE in
  `003_add_customer_profile_tables.sql`, and `008_online_prescriptions_insertions.sql`
  (users 10-12). All use one bcrypt hash of `Demo@1234`.

---

## Part C – Decisions (DECIDED by the user before Stage 2)

**C1. DECIDED: "mobile" is the existing `users.phone`.** No new mobile
column. Migration 019 makes `phone` nullable (VARCHAR(20) kept); the
application stores it as `07XXXXXXXX`. Why: `phone` is already the
person's contact number in about 60 places; a second column would give
every person two numbers that can disagree. The 8 live values are
already in `07XXXXXXXX` form. (Stage 2 checked every read of
`users.phone` for NULL safety; see `backups/nic/stage2/REPORT.md`.)

**C2. DECIDED: handled in Stage 8.** SPEC decision 13 and section 4.1
("Reset-password email keeps using PHPMailer") are updated in Stage 8 to
record that D9 (NIC + mobile + OTP) replaces the email reset.
`app/core/Mailer.php` is NOT deleted (it simply has no caller after
Stage 5); PHPMailer files, mail config and `password_resets` stay.

**C3. DECIDED: "Pay online" is disabled for a customer with no email**,
with a clear message and a link to the Profile page (no fake address).
Cash still works. Built in Stage 5 (`CustomerPayment.php`,
`CustomerPaymentController.php`, the checkout/order views).

**C4. DECIDED: the forced-password-change check goes in
`Controller::__construct()`**, with `AuthenticationController` exempt
(change-password page and logout live there). It covers the guest shop
pages that never call `requireRole`. Built in Stage 5. Stage 5 must also
list every controller that defines its own constructor and confirm it
calls `parent::__construct()` (none exists in Stage 1).

**C5. DECIDED: patient name, doctor name and prescription date are
required for EVERY counter sale that has a prescription-only item**, not
only Walk-in (together with the existing "I have seen the prescription"
tick). Stored in `counter_prescriptions`. Built in Stage 6.

**C6. DECIDED: old counter sales with no customer are left unchanged**
(orders 14, 15, 16 keep `customer_id` NULL) and display as Walk-in. The
typed customer name stays as an optional field on the sale form. New sales
always get a `customer_id` (the record or the Walk-in row). Order 4
(customer_id 1) appears in Nadeesha's counter-purchase history (D11).

**C7. DECIDED:**
- IN SCOPE: Admin-created staff accounts get `must_change_password = 1`
  (the Admin's password is temporary). Stage 5.
- IN SCOPE: Admin-only, audited correction of ANY user's NIC (customers
  included), uniqueness enforced. Never on the Walk-in row. Stage 5.
  (This extends D13, where the Admin could change staff NICs only.)
- OUT OF SCOPE: NICs for `family_members` (Father, Child...). Listed as a
  limitation: a family member who comes to the counter with their own NIC
  becomes a separate record with no link to the family_members row.

**C8. Small notes (no decision needed):**
- `email` stays UNIQUE; MariaDB allows many NULLs in a UNIQUE index, so
  the code must save an empty email as NULL, never `''`.
- The database has **8** demo accounts (5 roles + 3 extra customers);
  every baseline check uses all 8.
- D8 means a deactivated user gets "Invalid NIC or password." at login.
  The separate message "Your account is no longer active" for an
  ALREADY signed-in user who is deactivated (Controller) is kept.
- D12 mobile part: every existing user already has a valid `07` phone,
  so the backfill gives NICs only.

---

## Part D – Stage plan

Every stage that changes the database starts with
`C:\xampp\mysql\bin\mysqldump.exe -u root --result-file=backups\nic\<stage>_before.sql pharmasync`.
Each stage ends with a report in `backups/nic/stageN/REPORT.md`.

### Stage 2 – Migrations 019-022 (applied and verified)
Files: `database/019_nic_users_columns.sql`,
`database/020_otp_codes_and_sms_outbox.sql`,
`database/021_counter_prescriptions.sql`,
`database/022_walk_in_customer.sql` (all new);
`app/core/Status.php` (constants for the new ENUM values `Reset_password`,
`Claim_account`); `docs/SCHEMA.md`; `README.md` (import list + command).
Login still works by email after this stage.

Proposed SQL (C1 recommendation). Tested on a throwaway copy of the schema
on MariaDB 10.4: runs twice without error, one Walk-in row after two runs.

```sql
-- 019_nic_users_columns.sql
USE pharmasync;
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS nic CHAR(12) NULL DEFAULT NULL AFTER user_id,
    ADD COLUMN IF NOT EXISTS must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER password_hash,
    ADD COLUMN IF NOT EXISTS is_walk_in TINYINT(1) NOT NULL DEFAULT 0 AFTER status;
CREATE UNIQUE INDEX IF NOT EXISTS uq_users_nic ON users (nic);
ALTER TABLE users
    MODIFY email         VARCHAR(150) NULL DEFAULT NULL,
    MODIFY phone         VARCHAR(20)  NULL DEFAULT NULL,
    MODIFY password_hash VARCHAR(255) NULL DEFAULT NULL;

-- 020_otp_codes_and_sms_outbox.sql
USE pharmasync;
CREATE TABLE IF NOT EXISTS otp_codes (
    otp_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL,
    purpose     ENUM('Reset_password','Claim_account') NOT NULL,
    code_hash   VARCHAR(255) NOT NULL,          -- password_hash() of the 6 digits
    attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at  DATETIME NOT NULL,              -- created + 10 minutes
    used_at     DATETIME NULL DEFAULT NULL,
    created_at  DATETIME NOT NULL DEFAULT current_timestamp(),   -- 60 s cooldown
    PRIMARY KEY (otp_id),
    UNIQUE KEY uq_otp_codes_user_purpose (user_id, purpose),     -- one active code
    CONSTRAINT fk_otp_codes_user FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS sms_outbox (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    to_mobile   VARCHAR(15)  NOT NULL,
    message     VARCHAR(500) NOT NULL,
    purpose     ENUM('Reset_password','Claim_account') NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (id),
    KEY idx_sms_outbox_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 021_counter_prescriptions.sql
USE pharmasync;
CREATE TABLE IF NOT EXISTS counter_prescriptions (
    counter_prescription_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    physical_order_id       INT UNSIGNED NOT NULL,
    patient_name            VARCHAR(150) NOT NULL,
    doctor_name             VARCHAR(150) NOT NULL,
    prescription_date       DATE NOT NULL,
    created_at              DATETIME NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (counter_prescription_id),
    UNIQUE KEY uq_counter_prescriptions_order (physical_order_id),
    CONSTRAINT fk_counter_prescriptions_order FOREIGN KEY (physical_order_id)
        REFERENCES physical_orders (order_id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 022_walk_in_customer.sql
USE pharmasync;
INSERT INTO users (full_name, nic, email, phone, password_hash, role, status, is_walk_in)
SELECT 'Walk-in Customer', NULL, NULL, NULL, NULL, 'Customer', 'Active', 1
  FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM users WHERE is_walk_in = 1);
```

Why each piece: one row per (user, purpose) in `otp_codes` makes "a new
request replaces the old" a single `INSERT ... ON DUPLICATE KEY UPDATE`;
`created_at` gives the 60 s cooldown; `attempts` gives the 5-try limit.
`sms_outbox.id` follows the design's column name (like `addresses.id`).
`counter_prescriptions` is UNIQUE per sale; RESTRICT because counter sales
are never deleted (cancel only marks them).

### Stage 3 – Helpers (tested by a script outside the project)
New: `app/core/Nic.php` (normalise old/new to 12 digits, validate year and
day, `mask()` = last 4 digits), `app/core/Mobile.php` (normalise
`07…`/`+947…`/`947…`/`00947…`, spaces and hyphens removed, to `07XXXXXXXX`;
mask = first 3 + last 3 digits),
`app/models/OtpCode.php` (issue with `random_int` + `password_hash`, cooldown,
verify with attempts/expiry/used), `app/models/SmsOutbox.php` (send =
insert, list for Admin). Test script in the scratchpad: old -> new
conversion, lowercase v, spaces, days 000/367/400/500/867, wrong length,
letters, mobile formats, OTP expiry, 5 attempts, cooldown.

### Stage 4 – Backfill (run once, printed table)
New: `database/backfill_nic.php` (CLI, same style as
`make_placeholder_prescriptions.php`). For every row with `nic IS NULL`
and `is_walk_in = 0`: a unique placeholder NIC that passes
`Nic::normalize()`, deterministic from user_id: year `1980 + id % 20`, day
`100 + id % 200` (male), ending = id as 5 digits (user 3 ->
`198310300003`); on a clash the day moves up by one. The existing phone is
kept (normalised to `07XXXXXXXX`); a placeholder `0700` + id only where it
is empty or unusable. Writes `backups/nic/backfill_table.txt` and ONE audit
row without personal data. Second run: "0 users updated".
**DONE (Stage 4):** 8 users updated, no phone needed changing; see
`backups/nic/stage4/REPORT.md`.

### Stage 5 – Auth

**Stage 5 is split in three (decided before 5A):**
- **5A** = NIC login (`Invalid NIC or password.` for every failure, dummy
  verify), `must_change_password` in the session, the forced password change
  (check in `Controller::__construct()`, change-password page).
- **5B** = register and claim (OTP to the mobile on file), forgot password
  with NIC + mobile + OTP, Admin "SMS inbox (demo)".
- **5C** = Admin staff create and edit (new staff get
  `must_change_password = 1`, Admin-only audited NIC correction), profile
  rules (mobile change needs the current password), email optional
  everywhere including the C3 PayHere rule.
Until 5B the old register page (email based) and the email forgot-password
flow are still the old ones: do not register new users between 5A and 5B.

**Known limitations after 5B (recorded before the stage, documented for the viva):**
1. The one-time code is visible in the Admin "SMS inbox (demo)": there is no
   real SMS gateway, so the message text (with the code) is stored in
   `sms_outbox`. Only the Admin can open the page. A real system would hand
   the text to an SMS provider and never store it.
2. Register reveals that a NIC is taken: case b shows "This NIC cannot be
   registered..." and case c goes to the code page. The forgot-password
   step 1 does NOT reveal it (always the same message). Accepted, because a
   NIC must be unique and the person needs to know to log in instead.
3. There is no brute-force lockout on LOGIN (no attempt counter per NIC or
   per IP). Only the one-time codes are limited (5 tries, 10 minutes, 60 s
   cooldown). bcrypt makes each guess slow, but a lockout is future work.

The list below is the whole of Stage 5 (5A + 5B + 5C):
Changed: `AuthenticationController.php` (NIC login with the one message,
register + claim with OTP, forgot with NIC + mobile + OTP, set new
password, forced change page), `User.php` (findByNic, claim/set password,
clear must_change flag, email NULL when empty, toSessionUser adds nic +
must_change_password), `app/core/Controller.php` (C4 constructor check),
`app/core/Session.php` (docblock only), `config/routes/authentication.php`,
views `authentication/login.php`, `forgot-password.php`,
`reset-password.php` + new `verify-code.php`, `change-password.php`
(reusing `login.css` classes). Admin: `AdminAccountController.php`,
`AdminAccount.php`, `admin/accounts/index.php`, `create.php`, `detail.php`
(NIC + mobile, email optional, NIC change audited); new
`AdminSmsController.php` + `admin/sms/index.php` + route in
`config/routes/admin.php` + link in `admin/partials/sidebar.php`.
Profiles (email optional, NIC read-only, mobile change needs the current
password): the 5 profile controllers and their views listed in B2.
Read-only email displays (B2) show `-` when empty. PayHere: per C3
(`CustomerPayment.php`, `CustomerPaymentController.php`, checkout view).
`Mailer.php`, PHPMailer files, mail config and `password_resets` stay.

### Stage 6 – Counter flow, Pharmacist Customers page, Walk-in protections
Changed: `PharmacistSaleController.php`, `PhysicalSale.php` (customer_id
always set, counter_prescriptions row in the same transaction), views
`pharmacist/sale/create.php`, `completed.php`, `bill.php`, `details.php`.
New: `PharmacistCustomerController.php`, `app/models/PharmacistCustomer.php`,
views `pharmacist/customers/index.php` (find by NIC, create record,
upgrade with "I checked the physical NIC" tick, temporary password shown
once), routes in `config/routes/pharmacist.php`, link in
`pharmacist/partials/sidebar.php`. Walk-in guards in `User.php`,
`AdminAccount.php` (hidden from list, summary, activeByRole),
`AdminAccountController.php` (404/refuse edit, deactivate, password).
**Required (note added before Stage 3):** Stages 6 and 7 must HIDE the
Walk-in row from every Admin account list and EXCLUDE it from EVERY customer
count on dashboards and reports (e.g. `AdminAccount::summary()`,
`activeByRole()`, Admin dashboard, user-activity report). Search all
`role = Customer` counts and add `is_walk_in = 0`.

### Follow-up 6B – One question at the counter (after Stage 8)
When a NIC is used on the sale form, the result box offers an unticked
"Give online access (temporary password)" for a NEW record or an Active
customer record WITHOUT a password; an existing account shows "Already has
online access" and no checkbox. "I have checked the customer's NIC" stays
required.
- `PharmacistSaleController::saleCustomer()` (was `saleCustomerId()`) now
  returns the id AND whether this record may get access. `store()` calls
  `PharmacistCustomer::upgrade()` only AFTER `createSale()` succeeded, so a
  refused sale (e.g. not enough stock) never issues a password. A crafted
  tick for an existing account or the Walk-in row is ignored; staff and
  inactive NICs are refused before the sale, as in Stage 6.
- `PharmacistCustomer::upgrade(userId, source)` is now the ONE method for
  "give online access": it makes the random 12-character password, updates
  with a WHERE that repeats every rule, writes the audit row (no password,
  with where it was done: "Customers page" or "counter sale #POS-n") and
  returns the password. The Customers page calls the same method (its own
  password code was removed). `findAnyByNic()` also returns `has_password`.
- The password is carried in the session to `/pharmacist/sales/{id}/completed`
  once (`sale_temp_password`), removed there, shown in a box OUTSIDE
  `.receipt-card` (so it is never printed), with `Cache-Control: no-store`.
  Never on the bill, in audit rows, logs or flash messages.
- No stock, FEFO or payment code changed. Evidence:
  `backups/nic/stage6b/REPORT.md`.

### Stage 7 – History and report regression
Customer: counter purchases list + detail (ownership, 404) in
`CustomerOrderController.php`, `CustomerOrder.php` (or a new
`CustomerCounterPurchase.php` model), `customer/orders/` views, route in
`config/routes/customer.php`. Pharmacist and Admin lists: name + masked NIC
in `PhysicalSale.php`, `pharmacist/history/index.php`, `AdminOrder.php`,
`admin/orders/*`. Regression: sales and payment totals before/after must
equal `backups/nic/stage1/totals_baseline.txt` plus only the test sales.

**DONE (Stage 7), what was built:**
- Customer "Counter purchases" section on My Orders, and a read-only details
  page `GET /customer/orders/counter/{id}` (items per medicine, total, payment
  method; no patient, doctor, notes or batches). New model
  `CustomerCounterPurchase`: every query has `WHERE po.customer_id = :customer`,
  so another customer's sale, a Walk-in sale, an online order id or a wrong id
  is a 404. Status uses the same rule as the Pharmacist screens
  (`PhysicalSale::STATUS_SQL`, made public): Completed / Cancelled / Refunded.
- Masked NIC (`masked_nic()` helper in `config/helpers.php`) next to the
  customer on every Admin and Pharmacist list and detail that shows a customer
  (orders, counter sales, prescriptions, deliveries, feedback, dashboards,
  delivery issues, pickup, invoice, queue, review). Full NICs only on the Admin
  account screens and on the owner's own profile.
- Counts: the Admin dashboard "users by role" (`AdminAccount::activeByRole()`)
  and the user-activity report exclude the Walk-in row (the Accounts screen
  already did since 5C). Money totals were not touched.

### Stage 8 – Full tests, screenshots, docs
Tests listed in the brief; screenshots before/after with a contact sheet;
`SPEC.md` (new decision, C2, limitations), `docs/modules/*.md`,
`README.md` demo-account table by NIC, 8 viva Q&A.
**Required (note added before Stage 3):** test a FRESH import of migrations
001 to 022 into a SCRATCH database: make a temporary copy of `001_schema.sql`
(and any file with `USE pharmasync`) with the database name changed, import
all files in README order into it, check it, then DROP the scratch database.
Never touch `pharmasync` in this test.

---

## Part E – Stage 1 baseline (proof for later stages)

Saved in `backups/nic/stage1/`:
- `php_lint.txt`: `php -l` on 278 project PHP files (app, config, public,
  database): **0 errors**.
- `route_check.txt`: **222 routes, 0 problems** (every controller class
  and public method exists); every GET route without `{id}` requested
  anonymously: public pages 200, protected pages 302 to login, no PHP
  warnings.
- `login_baseline.txt`: **8 of 8 demo accounts log in by email**
  (302 to their own dashboard, dashboard 200, no PHP warnings). Wrong
  password and unknown email both show `Invalid email or password.`
  The database was backed up first (`backups/nic/stage1_before.sql`) and
  restored afterwards (audit_log back to 386 rows, last_login values
  identical).
- `totals_baseline.txt`: physical orders 4 / LKR 3004.00, online orders
  16 / LKR 5660.12, and payments per kind, method and status, for the
  Stage 7 regression.

---

## Part F – Stage 8 results, limitations and viva questions

**Stage 8 results:**
- **Fresh import of 001-022 into a scratch database:** every column, index,
  foreign key and CHECK constraint is the same as live. One old difference
  remains: `001_schema.sql` creates `utf8mb4_unicode_ci` tables, while the team
  database uses `utf8mb4_general_ci` (not changed). 019-022 and the backfill
  can be run twice with no change.
- **End-to-end regression:** 46/46 checks pass.
- **Security sweep:** two small defects found and fixed.
  - The success message after an Admin NIC correction showed the full NIC; it
    is now masked.
  - Four `error_log()` calls could write a NIC from a duplicate-key error
    message; they now log only the error type and code.
  - Two new POST actions now check the role before the CSRF token.

**Known limitations:** SPEC.md section 9 (NIC not verifiable online;
simulated SMS with the code visible to the Admin; registration reveals a taken
NIC; no login lockout; a lone locked-out Admin cannot recover (pending with
the supervisor); family members have no NIC; backfilled NICs are placeholders;
a counter record stays if its sale fails).

**Ten viva questions and answers**

1. **Why is the NIC the login ID for all five roles?** Everyone in Sri Lanka
   has one unique NIC, it does not change, and the pharmacy already asks for
   it at the counter. One ID for everyone means one login form and one rule.
   Email was not reliable (many counter customers have none).
2. **Why one `users` table instead of a separate customers table?** One
   person = one row, whatever they do: buy at the counter, order online, or
   work as staff. A second table would let the same NIC exist twice and would
   need copying when a counter customer goes online.
3. **What is the difference between a record and an account?** Both are
   `users` rows. An account has a `password_hash`, so it can log in. A record
   has none (made by the pharmacist at the counter) and can never log in
   until it is claimed with a code or given online access.
   *Follow-up 6B:* **Why are record and account separate, and why can the
   pharmacist do both in one step?** The record is what the pharmacy needs
   (sales linked to a person) and is safe to make for anyone, because it can
   never log in. The account adds a password, which only the customer should
   end up knowing. A customer who wants online access is usually standing at
   the counter with their NIC, so the sale form offers it in the same step:
   the NIC is checked once, the record is found or made, and the SAME
   `PharmacistCustomer::upgrade()` method as the Customers page gives a
   temporary password that must be changed at the first login. It runs only
   after the sale is saved, so a refused sale never issues a password.
4. **Why is Walk-in a real row and not NULL?** A real row means every new
   counter sale has a `customer_id`, so the joins, lists and reports work the
   same way for everyone, and "Walk-in Customer" is data, not a special case in
   each query. It is found by `is_walk_in = 1`, never by its id (16 in the team
   database, 13 on a fresh import), has no password, and is hidden from every
   list and count.
5. **How does an old NIC convert, and what do the day digits mean?**
   `912345678V` -> `19` + `91` + `234` + `0` + `5678` = `199123405678`. The
   first digits are the birth year; the next three are the day of the year,
   001-366 for men and 501-866 for women (day + 500). So 000, 367-500 and
   867-999 cannot be real.
6. **Why is the OTP stored hashed?** Like a password: anyone who reads the
   `otp_codes` table still cannot use a code. It is checked with
   `password_verify`, lasts 10 minutes, allows 5 tries and is replaced by a
   new request. (The demo SMS outbox does contain the text: a documented
   limitation.)
7. **Why do all login failures share one message?** "Invalid NIC or
   password." for a bad format, unknown NIC, record without a password, wrong
   password or deactivated account means the page never tells a stranger
   which NICs exist. A dummy `password_verify` keeps the time the same too.
8. **Why is the forced password change checked in the controller
   constructor?** Every request creates exactly one controller, and every
   controller extends `Controller`. The shop pages let guests in and never
   call `requireRole()`, so the constructor is the one place that covers every
   page. `AuthenticationController` is exempt so the change page and logout
   still work.
9. **What happens if a counter customer later registers online?** Register
   finds their NIC as a record without a password, so it does NOT create a
   second row. It sends a 6-digit code to the mobile ON FILE (not the typed
   one); only the person with that phone can set the password. Their counter
   purchases then appear under My Orders.
10. **What is NOT verified?** Whether the NIC is genuine: the system checks
    only the format, the year and the day digits, plus that the person holds
    the mobile on file (the code). At the counter the pharmacist looks at the
    physical card and ticks "I have checked ...". This is recorded as a
    limitation.
