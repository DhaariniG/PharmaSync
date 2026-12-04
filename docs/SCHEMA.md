# PharmaSync – Database Schema (`pharmasync`)

Generated from the **live database** (MariaDB 10.4, XAMPP) on 2026-10-06,
after migrations up to `015`; migration `016` (Step 7A) added
`payments.notes`; migration `017` added the `min_shelf_life_days` setting row
(data only); migration `018` added `notifications.link`. Migrations
`019`-`022` (NIC login change, 2026-11-12, `docs/NIC_CHANGE_PLAN.md`) added
`users.nic`, `users.must_change_password`, `users.is_walk_in`, made
`users.email`, `users.phone` and `users.password_hash` nullable, added the
tables `otp_codes`, `sms_outbox` and `counter_prescriptions`, and the one
"Walk-in Customer" row. The live database
is the truth:
if this file and the database disagree, the database wins. Regenerate
this file after every new migration.

**38 tables, 62 foreign keys.**

Built from these files, in this order:
`001_schema.sql`, `001a_seed_demo_users.sql`, `002_add_cart_tables.sql`,
`003_add_customer_profile_tables.sql`, `004_link_prescriptions_to_family_members.sql`,
`005_demo_data.sql`, `006_add_password_resets_table.sql`,
`007_add_customer_settings_table.sql`, `008_online_prescriptions_insertions.sql`,
`009_step1a_schema_additions.sql`, `010_seed_step1a_demo_data.sql`,
`011_step1b_followup.sql`, `012_fix_demo_data.sql`,
`013_system_settings.sql`, `014_deliveries_nullable_partner.sql`,
`015_prescription_customer_notes.sql`, `016_payment_notes.sql`,
`017_min_shelf_life_setting.sql`, `018_notification_link.sql`,
`019_nic_users_columns.sql`, `020_otp_codes_and_sms_outbox.sql`,
`021_counter_prescriptions.sql`, `022_walk_in_customer.sql`, then 023 to 029
(see "Migrations 023-029" at the end of this file).

After the migrations, give every existing user a NIC (one-time, safe to run
twice): `C:\xampp\php\php.exe database\backfill_nic.php`.

Placeholder prescription images: run
`C:\xampp\php\php.exe -d extension=gd database\make_placeholder_prescriptions.php`
(the images are git-ignored).

Note: `001_schema.sql` creates the database with `utf8mb4_unicode_ci`, while
the team's live database was created with `utf8mb4_general_ci` (found in the
Stage 8 fresh-import test). Columns, indexes and foreign keys are the same;
only the default text sorting/comparison rule differs. Not changed (old
migrations are never edited).

---

## 1. Dev accounts (local development only)

Every account below has the password **`Demo@1234`** and logs in with its
**NIC** (checked on 2026-11-12). The NICs are **demo placeholders** made by
`database/backfill_nic.php` from the user id; any match with a real person is
chance. Change or delete these before any real deployment.

| user_id | Role | NIC (login) | Old form also accepted | Email (optional now) | Name |
|---|---|---|---|---|---|
| 1 | Customer | 198110100001 | 811010001V | customer@pharmasync.com | Nadeesha Perera |
| 2 | Pharmacist | 198210200002 | 821020002V | pharmacist@pharmasync.com | Dhaariniii (seed spelling) |
| 3 | Admin | 198310300003 | 831030003V | admin@pharmasync.com | System Admin |
| 4 | Inventory_Manager | 198410400004 | 841040004V | inventory@pharmasync.com | Tharindu Jayasuriya |
| 5 | Delivery_Partner | 198510500005 | 851050005V | delivery@pharmasync.com | Kasun Bandara |
| 10 | Customer | 199011000010 | 901100010V | dilani.silva@gmail.com | Dilani Silva |
| 11 | Customer | 199111100011 | 911110011V | kavinda.perera@gmail.com | Kavinda Perera |
| 12 | Customer | 199211200012 | 921120012V | anusha.f@gmail.com | Anusha Fernando |

All are `Active`. User 5 has a `delivery_partner_profiles` row; user 2
has a `pharmacist_profiles` row.

User 16 in the team database (13 on a fresh import: never use the number, find
it with `is_walk_in = 1`) is the **Walk-in Customer** row
(migration 022): role `Customer`, `is_walk_in = 1`, no NIC, no email, no
phone and NO password, so it can never log in. Anonymous counter sales are
linked to it. It is not a demo account.

---

## 2. Rules to remember when writing queries

- **Primary keys** are `<table>_id` (e.g. `medicines.medicine_id`),
  except `family_members.id`, `addresses.id` and
  `family_member_health_flags.id` (from migration 003) and `sms_outbox.id`
  (migration 020).
- **Mobile = `users.phone`** (no separate mobile column, migration 019).
  It may be NULL (only the Walk-in row has none), so always print it with
  `e()` or cast it with `(string)`.
- **Walk-in Customer:** exactly one `users` row has `is_walk_in = 1`
  (migration 022). Counter sales without a NIC link to it. It has no
  password and must never be edited, deactivated or shown in account lists.
- **Stock is not a column on `medicines`.** Sellable stock =
  `SUM(stock_batches.quantity)` over batches with `status = 'Available'`,
  `quantity > 0` and `expiry_date >= CURDATE() + N days`, N = setting
  `min_shelf_life_days`. Never write this by hand: use
  `InventoryBatch::sellableSql()` / `medicineStockSql()`.
  Low stock = that sum `< medicines.reorder_level`.
- **Expiry:** a batch can still say `Available` after its date has passed
  (batch 7 did until data fix 012). The sellable rule checks the date itself.
  `Expired` is set only after the real date, never for the minimum shelf life.
- **FEFO:** when taking stock (online preparing and POS), use the sellable
  batch with the earliest `expiry_date` first (`InventoryBatch::takeFefo()`).
- **Every stock change** writes one `stock_changes` row (positive = in,
  negative = out). Never update or delete `stock_changes` rows.
- **Price (SPEC decision 16):** the price a customer sees and pays, online
  and at the POS, is `medicines.unit_price`. `stock_batches.selling_price`
  (per batch, added in 009) is informational only.
- **Two order tables:** `online_orders` (website) and `physical_orders`
  (POS). `payments` links to exactly ONE of them (CHECK constraint).
- **Cash on Delivery** = `payments.payment_method = 'Cash'`, status
  `Pending` until the Delivery Partner collects it; then `Successful`,
  `collected_by` = partner's user_id, `collected_at` = time.
- **Prescription validity:** on approval set `approved_at = NOW()` and
  `valid_until = NOW() + INTERVAL <hours> HOUR`, where hours = setting
  `prescription_valid_hours` (default 24, see `system_settings`). Rx items
  can be ordered only while `status = 'Approved' AND valid_until > NOW()`.
- **Settings:** read them with the `SystemSetting` model, never by hand:
  `near_expiry_days` (1-365, default 30) is the near-expiry window for the
  Inventory Manager alerts; `prescription_valid_hours` (1-168, default 24);
  `min_shelf_life_days` (1-60, default 7) is N in the sellable rule, read by
  `InventoryBatch::minShelfLifeDays()`.
- **Proxy orders:** `online_orders.family_member_id` /
  `prescriptions.family_member_id`. NULL = for the account holder.
- **Drug interactions:** the unique key is `(medicine1_id, medicine2_id)`;
  store the smaller id first and search both directions.
- **`online_order_items.batch_id` is NULL at checkout.** The Pharmacist
  PREPARES the order: stock is allocated FEFO and deducted then. If one
  batch is not enough, the item is split into several rows, one per batch.
  Each deduction writes a `stock_changes` row (`reference_type = 'Online_Order'`).
- **Online order flow.** Delivery: `Preparing` -> `Ready_for_dispatch` (a
  `deliveries` row with status `Pending` is created, with
  `delivery_agent_id` and `assigned_by` NULL; migration 014) -> the Admin
  assigns a partner: delivery `Assigned`, `assigned_at = NOW()`
  -> `Accepted` -> `In_transit` (order `Dispatched`) -> `Delivered` (order
  `Delivered`). Pickup: `Preparing` -> `Ready_for_pickup` -> `Completed`.
  Home delivery is always "as soon as possible": the scheduled-delivery
  columns of 026/027 were dropped by 028.
- **Undoing a pack (029).** A packed order still in the pharmacy can be
  re-picked (back to `Approved`) or cancelled by the Pharmacist. Each
  released unit gets a `Return` row for the order; a damaged pack also gets
  an `Adjustment` row of the same size (written off, batch unchanged). A
  delivery reported `Package_damaged` does the same and the order goes back
  to `Approved`.
- **Prescription files:** `prescriptions.image_path` holds only the file
  name (e.g. `rx_101.jpg`); the file is in `storage/prescriptions/`.
- **Supplier returns** write `stock_changes` with `change_type = 'Return'`,
  `reference_type = 'Supplier_Return'`, `reference_id = supplier_return_id`.
- **Soft delete:** medicines and users are set `Inactive`, never deleted.
- `family_member_health_flags.type` is lowercase (`allergy`, `condition`);
  every other ENUM starts with a capital letter.

---

## 3. Tables by area

| Area | Tables |
|---|---|
| Users | `users`, `customer_profiles`, `pharmacist_profiles`, `delivery_partner_profiles`, `password_resets`, `otp_codes`, `sms_outbox`, `customer_settings`, `family_members`, `family_member_health_flags`, `addresses` |
| Inventory | `medicine_categories`, `medicines`, `stock_batches`, `stock_changes`, `suppliers`, `purchase_orders`, `purchase_order_items`, `supplier_returns`, `stock_requests`, `drug_interactions`, `demand_forecasts` |
| Prescriptions | `prescriptions`, `prescription_items` |
| Orders and payment | `carts`, `cart_items`, `online_orders`, `online_order_items`, `physical_orders`, `physical_order_items`, `counter_prescriptions`, `payments` |
| Delivery | `deliveries`, `delivery_issues` |
| System | `notifications`, `audit_log`, `system_settings`, `feedback` |

---

## 4. All ENUM (status) values

| Table.column | Values |
|---|---|
| `audit_log.action` | `Create`, `Update`, `Delete`, `Login`, `Logout`, `Approve`, `Reject`, `Assign`, `Generate_report`, `Other` |
| `audit_log.module` | `Authentication`, `Inventory`, `Prescription`, `Order`, `Delivery`, `Supplier`, `Report`, `User_management` |
| `deliveries.status` | `Pending`, `Assigned`, `Accepted`, `In_transit`, `Delivered`, `Failed`, `Cancelled` (029) |
| `delivery_issues.issue_type` | `Wrong_address`, `Customer_unavailable`, `Package_damaged`, `Other` |
| `delivery_partner_profiles.vehicle_type` | `Motorcycle`, `Three_wheeler`, `Car`, `Van`, `Other` |
| `delivery_partner_profiles.availability_status` | `Available`, `Unavailable`, `On_delivery` |
| `drug_interactions.severity` | `Low`, `Moderate`, `High`, `Critical` |
| `family_members.relationship` | `Self`, `Father`, `Mother`, `Spouse`, `Child`, `Sibling`, `Other` |
| `family_member_health_flags.type` | `allergy`, `condition` |
| `feedback.type` | `Feedback`, `Complaint` |
| `feedback.status` | `Pending`, `Resolved` |
| `medicines.status` | `Active`, `Inactive`, `Discontinued` |
| `otp_codes.purpose`, `sms_outbox.purpose` | `Reset_password`, `Claim_account` |
| `online_orders.delivery_method` | `Pickup`, `Delivery` |
| `online_orders.status` | `Pending_review`, `Approved`, `Preparing`, `Ready_for_dispatch`, `Ready_for_pickup`, `Dispatched`, `Delivered`, `Rejected`, `Cancelled`, `Completed` |
| `payments.payment_method` | `Cash`, `Card`, `Online_Gateway` |
| `payments.payment_status` | `Pending`, `Successful`, `Failed`, `Refunded` |
| `prescriptions.status` | `Pending`, `Approved`, `Prepared`, `Rejected` |
| `prescription_items.fulfillment_status` | `Pending`, `Available`, `Substitute_suggested`, `Substitute_approved`, `Awaiting_restock` |
| `prescription_items.substitute_decision` | `Pending`, `Approved`, `Wait_for_restock` |
| `purchase_orders.status` | `Pending`, `Approved`, `Rejected`, `Received`, `Cancelled` |
| `stock_batches.status` | `Available`, `Expired`, `Depleted` |
| `stock_changes.change_type` | `Purchase`, `Sale`, `Adjustment`, `Expired`, `Return`, `Other` |
| `stock_changes.reference_type` | `Online_Order`, `Physical_Order`, `Purchase_Order`, `Supplier_Return` |
| `stock_requests.status` | `Pending`, `Resolved` |
| `suppliers.status` | `Active`, `Inactive` |
| `supplier_returns.reason` | `Damaged`, `Expired`, `Other` |
| `users.role` | `Customer`, `Pharmacist`, `Admin`, `Inventory_Manager`, `Delivery_Partner` |
| `users.status` | `Active`, `Inactive`, `Suspended` |

---

## 5. Tables (alphabetical)

### `addresses`

Saved delivery addresses of a customer.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no |  | PK auto |
| `user_id` | int(10) unsigned | no |  | index |
| `label` | varchar(50) | no | 'Other' |  |
| `line1` | varchar(255) | no |  |  |
| `city` | varchar(100) | no |  |  |
| `postcode` | varchar(20) | yes |  |  |
| `phone` | varchar(30) | yes |  |  |
| `is_default` | tinyint(1) | no | 0 |  |
| `created_at` | datetime | no | current_timestamp() |  |

Foreign keys:
- `user_id` -> `users.user_id` (on delete cascade)

### `audit_log`

One row per important action (who, what, which module, when). Read by Admin.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `log_id` | int(10) unsigned | no |  | PK auto |
| `user_id` | int(10) unsigned | no |  | index |
| `action` | enum('Create','Update','Delete','Login','Logout','Approve','Reject','Assign','Generate_report','Other') | no |  |  |
| `module` | enum('Authentication','Inventory','Prescription','Order','Delivery','Supplier','Report','User_management') | no |  | index |
| `table_affected` | varchar(100) | yes |  |  |
| `record_id` | int(10) unsigned | yes |  |  |
| `ip_address` | varchar(45) | yes |  |  |
| `description` | text | yes |  |  |
| `created_at` | datetime | no | current_timestamp() | index |

Foreign keys:
- `user_id` -> `users.user_id` (on delete restrict)

### `carts`

One open cart per customer.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `cart_id` | int(10) unsigned | no |  | PK auto |
| `customer_id` | int(10) unsigned | no |  | UNIQUE |
| `created_at` | datetime | no | current_timestamp() |  |
| `updated_at` | datetime | no | current_timestamp() |  |

Foreign keys:
- `customer_id` -> `users.user_id` (on delete cascade)

Unique: `(customer_id)`

### `cart_items`

Medicines in a cart (no batch or price yet; fixed at checkout).

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `cart_item_id` | int(10) unsigned | no |  | PK auto |
| `cart_id` | int(10) unsigned | no |  | index |
| `medicine_id` | int(10) unsigned | no |  | index |
| `quantity` | int(10) unsigned | no | 1 |  |
| `added_at` | datetime | no | current_timestamp() |  |

Foreign keys:
- `cart_id` -> `carts.cart_id` (on delete cascade)
- `medicine_id` -> `medicines.medicine_id` (on delete cascade)

Unique: `(cart_id,medicine_id)`

### `counter_prescriptions`

Prescription details of a counter (POS) sale that has a prescription-only
medicine: patient, doctor, prescription date (migration 021). Kept apart from
`prescriptions` (online uploads), so the pharmacist queue and reports do not
change. One row per sale at most.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `counter_prescription_id` | int(10) unsigned | no |  | PK auto |
| `physical_order_id` | int(10) unsigned | no |  | UNIQUE |
| `patient_name` | varchar(150) | no |  |  |
| `doctor_name` | varchar(150) | no |  |  |
| `prescription_date` | date | no |  |  |
| `created_at` | datetime | no | current_timestamp() |  |

Foreign keys:
- `physical_order_id` -> `physical_orders.order_id` (on delete restrict)

Unique: `(physical_order_id)`

### `customer_profiles`

Extra details for a Customer (date of birth, allergies, conditions). 1:1 with users.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `user_id` | int(10) unsigned | no |  | PK |
| `date_of_birth` | date | yes |  |  |
| `allergies` | text | yes |  |  |
| `medical_conditions` | text | yes |  |  |

Foreign keys:
- `user_id` -> `users.user_id` (on delete cascade)

### `customer_settings`

A customer's notification switches and last password change.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `user_id` | int(10) unsigned | no |  | PK |
| `notify_orders` | tinyint(1) | no | 1 |  |
| `notify_prescriptions` | tinyint(1) | no | 1 |  |
| `notify_refills` | tinyint(1) | no | 1 |  |
| `notify_offers` | tinyint(1) | no | 0 |  |
| `password_changed_at` | datetime | yes |  |  |
| `updated_at` | datetime | no | current_timestamp() |  |

Foreign keys:
- `user_id` -> `users.user_id` (on delete cascade)

### `deliveries`

A delivery order assigned by Admin to a Delivery Partner, with its status and COD collection.
`delivery_agent_id` and `assigned_by` are NULL while the row is `Pending` (migration 014);
the Admin's assign sets them with `status = 'Assigned'` and `assigned_at`.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `delivery_id` | int(10) unsigned | no |  | PK auto |
| `order_id` | int(10) unsigned | no |  | index |
| `delivery_agent_id` | int(10) unsigned | yes |  | index |
| `assigned_by` | int(10) unsigned | yes |  | index |
| `contact_number` | varchar(20) | no |  |  |
| `status` | enum('Pending','Assigned','Accepted','In_transit','Delivered','Failed','Cancelled') | no | 'Pending' | index |
| `notes` | text | yes |  |  |
| `issue_description` | text | yes |  |  |
| `is_payment_collected` | tinyint(1) | no | 0 |  |
| `payment_amount` | decimal(12,2) | yes |  |  |
| `assigned_at` | datetime | yes |  |  |
| `delivered_at` | datetime | yes |  |  |
| `created_at` | datetime | no | current_timestamp() |  |

Foreign keys:
- `assigned_by` -> `users.user_id` (on delete restrict)
- `delivery_agent_id` -> `users.user_id` (on delete restrict)
- `order_id` -> `online_orders.order_id` (on delete restrict)

### `delivery_issues`

Problems a Delivery Partner reports (wrong address, customer unavailable, ...).

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `delivery_issue_id` | int(10) unsigned | no |  | PK auto |
| `delivery_id` | int(10) unsigned | no |  | index |
| `issue_type` | enum('Wrong_address','Customer_unavailable','Package_damaged','Other') | no |  |  |
| `description` | text | yes |  |  |
| `reported_by` | int(10) unsigned | no |  | index |
| `reported_at` | datetime | no | current_timestamp() |  |

Foreign keys:
- `delivery_id` -> `deliveries.delivery_id` (on delete restrict)
- `reported_by` -> `users.user_id` (on delete restrict)

### `delivery_partner_profiles`

Extra details for a Delivery Partner (vehicle, availability). 1:1 with users.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `user_id` | int(10) unsigned | no |  | PK |
| `vehicle_type` | enum('Motorcycle','Three_wheeler','Car','Van','Other') | no |  |  |
| `vehicle_number` | varchar(20) | no |  |  |
| `availability_status` | enum('Available','Unavailable','On_delivery') | no | 'Unavailable' |  |

Foreign keys:
- `user_id` -> `users.user_id` (on delete cascade)

### `demand_forecasts`

Forecast quantity per medicine per period (not used by any screen yet).

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `forecast_id` | int(10) unsigned | no |  | PK auto |
| `medicine_id` | int(10) unsigned | no |  | index |
| `forecasted_quantity` | int(10) unsigned | no |  |  |
| `period_start` | date | no |  |  |
| `period_end` | date | no |  |  |
| `generated_date` | datetime | no | current_timestamp() |  |

Foreign keys:
- `medicine_id` -> `medicines.medicine_id` (on delete cascade)

### `drug_interactions`

Pairs of medicines that interact, with severity, for the pharmacist warning.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `interaction_id` | int(10) unsigned | no |  | PK auto |
| `medicine1_id` | int(10) unsigned | no |  | index |
| `medicine2_id` | int(10) unsigned | no |  | index |
| `severity` | enum('Low','Moderate','High','Critical') | no |  |  |
| `description` | text | yes |  |  |

Foreign keys:
- `medicine1_id` -> `medicines.medicine_id` (on delete cascade)
- `medicine2_id` -> `medicines.medicine_id` (on delete cascade)

Unique: `(medicine1_id,medicine2_id)`

### `family_members`

People a customer orders for (proxy ordering), including a "Self" row.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no |  | PK auto |
| `user_id` | int(10) unsigned | no |  | index |
| `name` | varchar(80) | no |  |  |
| `relationship` | enum('Self','Father','Mother','Spouse','Child','Sibling','Other') | no | 'Other' |  |
| `date_of_birth` | date | yes |  |  |
| `notes` | varchar(255) | yes |  |  |
| `created_at` | datetime | no | current_timestamp() |  |
| `updated_at` | datetime | no | current_timestamp() |  |

Foreign keys:
- `user_id` -> `users.user_id` (on delete cascade)

### `family_member_health_flags`

Allergies / conditions recorded per family member.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no |  | PK auto |
| `member_id` | int(10) unsigned | no |  | index |
| `type` | enum('allergy','condition') | no |  |  |
| `value` | varchar(120) | no |  |  |
| `created_at` | datetime | no | current_timestamp() |  |

Foreign keys:
- `member_id` -> `family_members.id` (on delete cascade)

Unique: `(member_id,type,value)`

### `feedback`

Customer feedback and complaints, optionally about an order.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `feedback_id` | int(10) unsigned | no |  | PK auto |
| `customer_id` | int(10) unsigned | no |  | index |
| `order_id` | int(10) unsigned | yes |  | index |
| `type` | enum('Feedback','Complaint') | no |  |  |
| `message` | text | no |  |  |
| `status` | enum('Pending','Resolved') | no | 'Pending' | index |
| `created_at` | datetime | no | current_timestamp() |  |

Foreign keys:
- `customer_id` -> `users.user_id` (on delete restrict)
- `order_id` -> `online_orders.order_id` (on delete set null)

### `medicines`

The medicine master list (price, Rx or OTC, reorder level, status). Stock is NOT here: it is the sum of batches.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `medicine_id` | int(10) unsigned | no |  | PK auto |
| `category_id` | int(10) unsigned | no |  | index |
| `name` | varchar(150) | no |  | index |
| `generic_name` | varchar(150) | yes |  |  |
| `description` | text | yes |  |  |
| `unit_price` | decimal(10,2) | no |  |  |
| `requires_prescription` | tinyint(1) | no | 0 |  |
| `reorder_level` | int(10) unsigned | no | 0 |  |
| `image` | varchar(255) | yes |  |  |
| `status` | enum('Active','Inactive','Discontinued') | no | 'Active' | index |
| `created_at` | datetime | no | current_timestamp() |  |

Foreign keys:
- `category_id` -> `medicine_categories.category_id` (on delete restrict)

### `medicine_categories`

Medicine groups used by the category dropdown and catalog filter.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `category_id` | int(10) unsigned | no |  | PK auto |
| `category_name` | varchar(100) | no |  | UNIQUE |
| `description` | text | yes |  |  |

Unique: `(category_name)`

### `notifications`

In-app messages for a user.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `notification_id` | int(10) unsigned | no |  | PK auto |
| `user_id` | int(10) unsigned | no |  | index |
| `medicine_id` | int(10) unsigned | yes |  | index |
| `link` | varchar(255) | yes |  |  |
| `title` | varchar(150) | no |  |  |
| `message` | text | no |  |  |
| `is_read` | tinyint(1) | no | 0 |  |
| `created_at` | datetime | no | current_timestamp() |  |

`link` (migration 018): a path inside the site the message points to,
e.g. `/customer/prescription/status/109`; NULL = no link. Written only
by the app's own code.

Foreign keys:
- `medicine_id` -> `medicines.medicine_id` (on delete set null)
- `user_id` -> `users.user_id` (on delete cascade)

### `online_orders`

Orders placed on the website (Pickup or Delivery).

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `order_id` | int(10) unsigned | no |  | PK auto |
| `customer_id` | int(10) unsigned | no |  | index |
| `family_member_id` | int(10) unsigned | yes |  | index |
| `prescription_id` | int(10) unsigned | yes |  | index |
| `order_reference` | varchar(50) | no |  | UNIQUE |
| `delivery_method` | enum('Pickup','Delivery') | no |  |  |
| `delivery_address` | varchar(255) | yes |  |  |
| `status` | enum('Pending_review','Approved','Preparing','Ready_for_dispatch','Ready_for_pickup','Dispatched','Delivered','Rejected','Cancelled','Completed') | no | 'Pending_review' | index |
| `subtotal` | decimal(12,2) | no | 0.00 |  |
| `delivery_fee` | decimal(10,2) | no | 0.00 |  |
| `tax` | decimal(10,2) | no | 0.00 |  |
| `total_amount` | decimal(12,2) | no | 0.00 |  |
| `notes` | text | yes |  |  |
| `created_at` | datetime | no | current_timestamp() |  |
| `updated_at` | datetime | no | current_timestamp() |  |

Foreign keys:
- `customer_id` -> `users.user_id` (on delete restrict)
- `family_member_id` -> `family_members.id` (on delete set null)
- `prescription_id` -> `prescriptions.prescription_id` (on delete set null)

Unique: `(order_reference)`

### `online_order_items`

Medicine lines of an online order, with batch and price snapshot.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `item_id` | int(10) unsigned | no |  | PK auto |
| `order_id` | int(10) unsigned | no |  | index |
| `medicine_id` | int(10) unsigned | no |  | index |
| `batch_id` | int(10) unsigned | yes |  | index |
| `quantity` | int(10) unsigned | no |  |  |
| `unit_price` | decimal(10,2) | no |  |  |
| `subtotal` | decimal(12,2) | no |  |  |

Foreign keys:
- `batch_id` -> `stock_batches.batch_id` (on delete restrict)
- `medicine_id` -> `medicines.medicine_id` (on delete restrict)
- `order_id` -> `online_orders.order_id` (on delete cascade)

### `otp_codes`

One-time 6-digit codes for "Forgot password" and "claim my counter record"
(migration 020). Only the HASH of the code is stored (`password_hash`), never
the code. One row per user and purpose: a new request replaces the old code.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `otp_id` | int(10) unsigned | no |  | PK auto |
| `user_id` | int(10) unsigned | no |  | UNIQUE (with purpose) |
| `purpose` | enum('Reset_password','Claim_account') | no |  | UNIQUE (with user_id) |
| `code_hash` | varchar(255) | no |  |  |
| `attempts` | tinyint(3) unsigned | no | 0 |  |
| `expires_at` | datetime | no |  |  |
| `used_at` | datetime | yes |  |  |
| `created_at` | datetime | no | current_timestamp() |  |

`expires_at` = created + 10 minutes; at 5 `attempts` the code is dead;
`created_at` also gives the 60-second cooldown between requests.

Foreign keys:
- `user_id` -> `users.user_id` (on delete cascade)

Unique: `(user_id,purpose)`

### `password_resets`

One-time tokens for the forgot / reset password flow.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no |  | PK auto |
| `email` | varchar(150) | no |  | index |
| `token` | varchar(255) | no |  | UNIQUE |
| `expires_at` | datetime | no |  |  |
| `created_at` | datetime | no | current_timestamp() |  |

Unique: `(token)`

### `payments`

Payments for either an online or a physical order (exactly one is set). COD = Cash.
PayHere sandbox = `Online_Gateway`: `transaction_reference` = PayHere's payment id,
`collected_at` = paid time, `collected_by` NULL. `notes` (migration 016) holds
"Sandbox: confirmed on return" when the demo return fallback marked it paid.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `payment_id` | int(10) unsigned | no |  | PK auto |
| `online_order_id` | int(10) unsigned | yes |  | index |
| `physical_order_id` | int(10) unsigned | yes |  | index |
| `payment_method` | enum('Cash','Card','Online_Gateway') | no |  |  |
| `transaction_reference` | varchar(100) | yes |  |  |
| `collected_by` | int(10) unsigned | yes |  | index |
| `collected_at` | datetime | yes |  |  |
| `amount` | decimal(12,2) | no |  |  |
| `payment_status` | enum('Pending','Successful','Failed','Refunded') | no | 'Pending' |  |
| `notes` | varchar(255) | yes |  |  |
| `payment_date` | datetime | no | current_timestamp() |  |

Foreign keys:
- `collected_by` -> `users.user_id` (on delete set null)
- `online_order_id` -> `online_orders.order_id` (on delete restrict)
- `physical_order_id` -> `physical_orders.order_id` (on delete restrict)

### `pharmacist_profiles`

Extra details for a Pharmacist (licence number). 1:1 with users.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `user_id` | int(10) unsigned | no |  | PK |
| `license_number` | varchar(50) | no |  | UNIQUE |

Foreign keys:
- `user_id` -> `users.user_id` (on delete cascade)

Unique: `(license_number)`

### `physical_orders`

Counter (POS) sales made by a pharmacist.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `order_id` | int(10) unsigned | no |  | PK auto |
| `pharmacist_id` | int(10) unsigned | no |  | index |
| `customer_id` | int(10) unsigned | yes |  | index |
| `customer_name` | varchar(150) | yes |  |  |
| `total_amount` | decimal(12,2) | no | 0.00 |  |
| `notes` | text | yes |  |  |
| `sale_date` | datetime | no | current_timestamp() |  |

Foreign keys:
- `customer_id` -> `users.user_id` (on delete set null)
- `pharmacist_id` -> `users.user_id` (on delete restrict)

### `physical_order_items`

Medicine lines of a POS sale.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `item_id` | int(10) unsigned | no |  | PK auto |
| `order_id` | int(10) unsigned | no |  | index |
| `medicine_id` | int(10) unsigned | no |  | index |
| `batch_id` | int(10) unsigned | no |  | index |
| `quantity` | int(10) unsigned | no |  |  |
| `prescribed_quantity` | int(10) unsigned | yes |  |  |
| `frequency` | varchar(50) | yes |  |  |
| `unit_price` | decimal(10,2) | no |  |  |
| `subtotal` | decimal(12,2) | no |  |  |

Foreign keys:
- `batch_id` -> `stock_batches.batch_id` (on delete restrict)
- `medicine_id` -> `medicines.medicine_id` (on delete restrict)
- `order_id` -> `physical_orders.order_id` (on delete cascade)

### `prescriptions`

Uploaded prescription images and the pharmacist's decision (valid 24 h after approval).

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `prescription_id` | int(10) unsigned | no |  | PK auto |
| `customer_id` | int(10) unsigned | no |  | index |
| `family_member_id` | int(10) unsigned | yes |  | index |
| `pharmacist_id` | int(10) unsigned | yes |  | index |
| `image_path` | varchar(255) | no |  |  |
| `customer_notes` | varchar(500) | yes |  |  |
| `pharmacist_notes` | text | yes |  |  |
| `status` | enum('Pending','Approved','Prepared','Rejected') | no | 'Pending' | index |
| `uploaded_at` | datetime | no | current_timestamp() |  |
| `reviewed_at` | datetime | yes |  |  |
| `approved_at` | datetime | yes |  |  |
| `valid_until` | datetime | yes |  |  |
| `customer_confirmed_at` | datetime | yes |  |  |

Foreign keys:
- `customer_id` -> `users.user_id` (on delete restrict)
- `family_member_id` -> `family_members.id` (on delete set null)
- `pharmacist_id` -> `users.user_id` (on delete set null)

### `prescription_items`

Medicines the pharmacist reads off a prescription, with substitute handling.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `prescription_item_id` | int(10) unsigned | no |  | PK auto |
| `prescription_id` | int(10) unsigned | no |  | index |
| `medicine_id` | int(10) unsigned | no |  | index |
| `prescribed_quantity` | int(10) unsigned | no |  |  |
| `prescribed_dosage` | varchar(100) | yes |  |  |
| `instructions` | text | yes |  |  |
| `fulfillment_status` | enum('Pending','Available','Substitute_suggested','Substitute_approved','Awaiting_restock') | no | 'Pending' |  |
| `substitute_medicine_id` | int(10) unsigned | yes |  | index |
| `substitute_decision` | enum('Pending','Approved','Wait_for_restock') | yes |  |  |

Foreign keys:
- `medicine_id` -> `medicines.medicine_id` (on delete restrict)
- `prescription_id` -> `prescriptions.prescription_id` (on delete cascade)
- `substitute_medicine_id` -> `medicines.medicine_id` (on delete restrict)

### `purchase_orders`

Orders to suppliers: raised by the Inventory Manager, approved/rejected by Admin, then received.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `purchase_id` | int(10) unsigned | no |  | PK auto |
| `supplier_id` | int(10) unsigned | no |  | index |
| `created_by` | int(10) unsigned | no |  | index |
| `total_amount` | decimal(12,2) | no | 0.00 |  |
| `status` | enum('Pending','Approved','Rejected','Received','Cancelled') | no | 'Pending' |  |
| `approved_by` | int(10) unsigned | yes |  | index |
| `approved_at` | datetime | yes |  |  |
| `rejection_note` | text | yes |  |  |
| `created_at` | datetime | no | current_timestamp() |  |

Foreign keys:
- `approved_by` -> `users.user_id` (on delete restrict)
- `created_by` -> `users.user_id` (on delete restrict)
- `supplier_id` -> `suppliers.supplier_id` (on delete restrict)

### `purchase_order_items`

Medicine lines of a purchase order.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `item_id` | int(10) unsigned | no |  | PK auto |
| `purchase_id` | int(10) unsigned | no |  | index |
| `medicine_id` | int(10) unsigned | no |  | index |
| `quantity_ordered` | int(10) unsigned | no |  |  |
| `unit_price` | decimal(10,2) | no |  |  |
| `subtotal` | decimal(12,2) | no |  |  |

Foreign keys:
- `medicine_id` -> `medicines.medicine_id` (on delete restrict)
- `purchase_id` -> `purchase_orders.purchase_id` (on delete cascade)

### `sms_outbox`

The demo "SMS" messages (migration 020). No real SMS is sent: every message is
a row here, read by the Admin on the "SMS inbox (demo)" page. The text contains
the one-time code (documented demo limitation). Primary key named `id` as
agreed in the design.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no |  | PK auto |
| `to_mobile` | varchar(15) | no |  |  |
| `message` | varchar(500) | no |  |  |
| `purpose` | enum('Reset_password','Claim_account') | no |  |  |
| `created_at` | datetime | no | current_timestamp() | index |

### `stock_batches`

Physical stock: one row per received batch with its quantity, expiry and prices. FEFO uses expiry_date.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `batch_id` | int(10) unsigned | no |  | PK auto |
| `medicine_id` | int(10) unsigned | no |  | index |
| `supplier_id` | int(10) unsigned | no |  | index |
| `batch_number` | varchar(50) | no |  |  |
| `quantity` | int(10) unsigned | no | 0 |  |
| `initial_quantity` | int(10) unsigned | no |  |  |
| `manufacture_date` | date | yes |  |  |
| `expiry_date` | date | no |  | index |
| `purchase_price` | decimal(10,2) | no |  |  |
| `selling_price` | decimal(10,2) | no | 0.00 |  |
| `received_date` | date | no |  |  |
| `status` | enum('Available','Expired','Depleted') | no | 'Available' | index |

Foreign keys:
- `medicine_id` -> `medicines.medicine_id` (on delete restrict)
- `supplier_id` -> `suppliers.supplier_id` (on delete restrict)

### `stock_changes`

Append-only stock log: every stock in/out with who, why and which order/PO.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `change_id` | int(10) unsigned | no |  | PK auto |
| `batch_id` | int(10) unsigned | no |  | index |
| `user_id` | int(10) unsigned | no |  | index |
| `change_type` | enum('Purchase','Sale','Adjustment','Expired','Return','Other') | no |  |  |
| `quantity` | int(11) | no |  |  |
| `reference_id` | int(10) unsigned | yes |  |  |
| `reference_type` | enum('Online_Order','Physical_Order','Purchase_Order','Supplier_Return') | yes |  | index |
| `notes` | text | yes |  |  |
| `created_at` | datetime | no | current_timestamp() |  |

Foreign keys:
- `batch_id` -> `stock_batches.batch_id` (on delete restrict)
- `user_id` -> `users.user_id` (on delete restrict)

### `stock_requests`

Customer "Notify me when available" requests for out-of-stock medicines.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `stock_request_id` | int(10) unsigned | no |  | PK auto |
| `customer_id` | int(10) unsigned | no |  | index |
| `medicine_id` | int(10) unsigned | no |  | index |
| `status` | enum('Pending','Resolved') | no | 'Pending' | index |
| `requested_at` | datetime | no | current_timestamp() |  |
| `resolved_at` | datetime | yes |  |  |
| `resolved_by` | int(10) unsigned | yes |  | index |

Foreign keys:
- `customer_id` -> `users.user_id` (on delete restrict)
- `medicine_id` -> `medicines.medicine_id` (on delete restrict)
- `resolved_by` -> `users.user_id` (on delete restrict)

### `suppliers`

Companies the pharmacy buys from.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `supplier_id` | int(10) unsigned | no |  | PK auto |
| `name` | varchar(150) | no |  |  |
| `email` | varchar(150) | yes |  |  |
| `phone` | varchar(20) | no |  |  |
| `address` | varchar(255) | yes |  |  |
| `status` | enum('Active','Inactive') | no | 'Active' |  |
| `created_at` | datetime | no | current_timestamp() |  |

### `supplier_returns`

Damaged/expired stock sent back to a supplier (reduces a batch).

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `supplier_return_id` | int(10) unsigned | no |  | PK auto |
| `supplier_id` | int(10) unsigned | no |  | index |
| `batch_id` | int(10) unsigned | no |  | index |
| `quantity` | int(10) unsigned | no |  |  |
| `reason` | enum('Damaged','Expired','Other') | no |  |  |
| `notes` | text | yes |  |  |
| `returned_at` | datetime | no | current_timestamp() |  |
| `created_by` | int(10) unsigned | no |  | index |

Foreign keys:
- `batch_id` -> `stock_batches.batch_id` (on delete restrict)
- `created_by` -> `users.user_id` (on delete restrict)
- `supplier_id` -> `suppliers.supplier_id` (on delete restrict)

### `system_settings`

Key/value settings the Admin edits on the Settings screen. Read through the
`SystemSetting` model. `updated_by` / `updated_at` added in migration 013.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `setting_id` | int(10) unsigned | no |  | PK auto |
| `setting_key` | varchar(100) | no |  | UNIQUE |
| `setting_value` | text | yes |  |  |
| `description` | text | yes |  |  |
| `updated_by` | int(10) unsigned | yes |  | index |
| `updated_at` | datetime | no | current_timestamp() (on update) |  |

Foreign keys:
- `updated_by` -> `users.user_id` (on delete set null)

Unique: `(setting_key)`

Rows: `near_expiry_days` = 30, `prescription_valid_hours` = 24 (seeded by 013);
`min_shelf_life_days` = 7 (seeded by 017).

### `users`

Every person (all 5 roles). `role` says which kind; staff/customer extras live in the *_profiles tables.
One person = one row. A row WITH a `password_hash` is an account; a row without one
(e.g. a counter customer) can never log in (NIC login change, migration 019).

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `user_id` | int(10) unsigned | no |  | PK auto |
| `nic` | char(12) | yes |  | UNIQUE |
| `full_name` | varchar(150) | no |  |  |
| `email` | varchar(150) | yes |  | UNIQUE |
| `phone` | varchar(20) | yes |  |  |
| `address` | varchar(255) | yes |  |  |
| `password_hash` | varchar(255) | yes |  |  |
| `must_change_password` | tinyint(1) | no | 0 |  |
| `role` | enum('Customer','Pharmacist','Admin','Inventory_Manager','Delivery_Partner') | no |  | index |
| `last_login` | datetime | yes |  |  |
| `status` | enum('Active','Inactive','Suspended') | no | 'Active' | index |
| `is_walk_in` | tinyint(1) | no | 0 |  |
| `created_at` | datetime | no | current_timestamp() |  |
| `updated_at` | datetime | no | current_timestamp() |  |

Unique: `(email)`, `(nic)` (index `uq_users_nic`). A UNIQUE index allows many NULLs,
so save an empty email or NIC as NULL, never `''`.

Migration 019 (NIC login change):
- `nic`: the 12-digit National Identity Card number, the login ID once the
  NIC login is switched on. NULL until set (and always NULL on the Walk-in row).
- `phone` IS the person's **mobile** (no separate mobile column). Stored as
  `07XXXXXXXX`. Not unique (a family can share a phone). NULL only on the
  Walk-in row; every read of it is NULL-safe (checked in Stage 2).
- `email`: optional. `password_hash`: NULL = cannot log in.
- `must_change_password`: 1 = temporary password; every page sends the user
  to "Change password" first.
- `is_walk_in`: 1 only on the single "Walk-in Customer" row (migration 022).

## Migrations 023-029

- **023/024** `promo_codes` table; `carts.promo_code`; `online_orders`
  gains `promo_code`, `discount_pct`, `discount`, `pickup_date`, `pickup_time`.
- **025** `online_orders` gains the pickup collection code columns
  `pickup_code_nonce`, `pickup_code_hash`, `pickup_code_expires_at`,
  `pickup_code_attempts`, `pickup_code_locked_until`, `pickup_verified_at`.
- **026/027** added scheduled home delivery (preferred date/window, notes,
  rescheduling proposals). **028 removes all of it**: the columns
  `delivery_type`, `preferred_date`, `preferred_slot`, `customer_note`,
  `delivery_status`, `pharmacist_note`, `proposed_date`, `proposed_slot`,
  `proposal_expires_at`, `reschedule_count` and their indexes are dropped,
  and the obsolete pickup-capacity setting/index are cleared again.
- **029** adds:

### `payment_issues`
Money the pharmacy settles by hand. Written by the order code, resolved on
Admin > Payment Issues.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `issue_id` | int unsigned | no | auto | PK |
| `online_order_id` | int unsigned | no |  | FK online_orders |
| `payment_id` | int unsigned | yes |  | FK payments (NULL = money that arrived separately, e.g. a second PayHere charge) |
| `issue_type` | enum('Refund_due','Cod_shortfall') | no |  |  |
| `amount` | decimal(12,2) | no |  |  |
| `details` | varchar(255) | no |  |  |
| `gateway_reference` | varchar(100) | yes |  | UNIQUE (PayHere payment id) |
| `status` | enum('Open','Resolved') | no | 'Open' | index |
| `created_at` | datetime | no | current_timestamp() |  |
| `resolved_by` | int unsigned | yes |  | FK users |
| `resolved_at` | datetime | yes |  |  |
| `resolution_note` | varchar(255) | yes |  |  |

### `login_attempts`
One row per failed login. 5 per account or 20 per IP address within 15
minutes pause logging in. A successful login deletes that account's rows.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `attempt_id` | int unsigned | no | auto | PK |
| `user_id` | int unsigned | yes |  | index (NULL = NIC matched no account) |
| `ip_address` | varchar(45) | no |  | index |
| `attempted_at` | datetime | no | current_timestamp() |  |

`deliveries.status` also gains `Cancelled` (the pharmacy cancelled a packed
order; not a failed delivery).

