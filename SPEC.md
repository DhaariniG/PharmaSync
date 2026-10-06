# PharmaSync – Feature Specification (SPEC.md)

Read this together with `CLAUDE.md`. `CLAUDE.md` says HOW to build.
This file says WHAT to build.

Sources: Project Proposal (June 2026), Interim Report Group 46 (Sept 2026),
the Step 0 code audit (Oct 2026), and decisions made since.
**Where the Proposal and the Interim Report disagree, the Interim Report
wins. Where either disagrees with section 2, section 2 wins.**

If something is not written here and not in the code, ASK.
Do not guess and do not invent screens.

---

## 1. Actors (5)

| Actor | Role value | Role in one line |
|---|---|---|
| Customer | `Customer` | Browses, uploads prescriptions, orders, pays, tracks |
| Pharmacist | `Pharmacist` | Clinical: verifies prescriptions, prepares orders, POS counter sales |
| Inventory Manager | `Inventory_Manager` | Stock: medicines, batches, suppliers, purchase orders, alerts |
| Admin | `Admin` | System: users, PO approvals, audit logs, reports, delivery assignment |
| Delivery Partner | `Delivery_Partner` | Delivers orders, updates status, records COD collection |

The documents also say "Delivery Agent" and "Delivery Manager". They mean
the Delivery Partner. Use "Delivery Partner" everywhere.
NOT an actor: Sales Representative (removed).

---

## 2. Decisions that override the documents

1. Architecture is **MVC with the front controller router** (see CLAUDE.md
   section 3). Do not convert to plain file linking.
2. **Inventory Manager** owns: suppliers, medicines, stock and batches,
   purchase orders (raising them), supplier returns, stock edit log,
   out-of-stock request list.
3. **Admin** only VIEWS suppliers and inventory (read-only) and
   APPROVES or REJECTS purchase orders.
4. The Pharmacist does NOT manage medicines or suppliers.
5. **Admin assigns deliveries** to Delivery Partners. The Pharmacist
   only sees delivery issues.
6. **Removed screens (delete them and their routes):** Admin
   "Inventory Audit", and any Admin add-supplier / add-inventory /
   create-PO screens. The Admin **Audit Logs** page is a different
   thing and must be BUILT (section 4.3).
7. Online payment = PayHere sandbox plus Cash on Delivery.
8. Status words come from the schema (section 3), not the documents.
9. Soft delete only: medicines and user accounts are set Inactive,
   never hard-deleted.
10. Guests may browse the catalog but must log in to add to the cart.
11. Prescription images live in `storage/prescriptions/`.
12. **Extras rule:** screens that exist in the code but are not listed
    in section 4 are "extras" (see 5). Do not delete them and do not
    wire them to the database until Step 7, unless the user says so.
13. PHPMailer and the Lucide icon file are APPROVED (supervisor
    permission). Keep them. Reset-password email keeps using PHPMailer.

---

## 3. Status values

The schema ENUMs are the truth. Step 1A adds a few values (marked NEW).
Use shared constants in code.

| Thing | Values |
|---|---|
| Prescription | Pending, Approved, Prepared, Rejected (rejection needs a note; approval is valid 24 hours) |
| Prescription item | Pending, Available, Substitute_suggested, Substitute_approved, Awaiting_restock |
| Online order | Pending_review, Approved, Preparing, **Ready_for_dispatch (NEW, delivery order waiting for a partner)**, Ready_for_pickup, Dispatched, Delivered, Rejected, **Cancelled (NEW)**, **Completed (NEW, pickup handed over)**. Delivery flow: Preparing -> Ready_for_dispatch -> Dispatched -> Delivered. Pickup flow: Preparing -> Ready_for_pickup -> Completed. |
| Delivery | Pending, Assigned, Accepted, In_transit, Delivered, Failed (Failed = attempted; reason goes in a delivery issue report) |
| Payment status | Pending, Successful, Failed, Refunded (Successful = paid) |
| Payment method | Cash, Card, Online_Gateway (COD uses Cash) |
| Purchase order | Pending, **Approved (NEW)**, **Rejected (NEW)**, Received, Cancelled |
| Out-of-stock request (NEW table) | Pending, Resolved |
| User | Active, Inactive, Suspended |
| Supplier | Active, Inactive |
| Medicine | Active, Inactive, Discontinued |
| Batch | Available, Expired, Depleted |

---

## 4. Features by module

Legend: [DONE] works on the real database, [FIX] exists but wrong or
partly fake, [TODO] screen is static or missing, [NEW] needs new tables.
State comes from the Step 0 audit (Oct 2026).

### 4.1 Auth (shared)
- [DONE] Register (customer only), login (rejects non-Active), logout,
  forgot/reset password, hashing, role redirect, guards.
- [DONE] Reset password works through PHPMailer (approved library).
- Profile for every role: name, email, phone, change password.
  [TODO] Inventory Manager, Delivery, Admin profiles are static or missing.

### 4.2 Inventory Manager (16 screens: 3 on DB, 13 static)
- [DONE] Medicines list, add, edit on the database.
- [FIX] Medicine delete is a hard DELETE -> change to set Inactive.
- [FIX] Medicine search box does nothing -> make it work.
- [TODO] Stock & Batches list and Add batch (batch number, mfg date,
  expiry, purchase price, selling price, quantity). Receiving stock
  adds a batch and writes `stock_changes`.
- [TODO] Suppliers: list, add, update.
- [TODO] Purchase orders: raise -> Admin approves/rejects -> receive
  (receiving adds batches). Create PO must really save.
- [TODO] Low-stock alerts and near-expiry alerts (SQL on page load).
- [TODO] Stock movements (read `stock_changes`, filter by date/medicine).
- [NEW] Supplier returns (damaged/expired): reduces stock, writes
  `stock_changes`.
- [NEW] Out-of-stock request list: view, mark Resolved.
- [TODO] Reports: inventory, expiry, stock movement.
- [TODO] Dashboard numbers, notifications, profile.
- The stock edit log (`stock_changes`) is append-only: no edit or delete
  in the UI.

### 4.3 Admin (20 screens: 3 on DB, 17 static)
- [DONE] Accounts list, create, detail/edit.
- [FIX] Delete -> deactivate. Create form must offer STAFF roles only
  (Pharmacist, Inventory_Manager, Delivery_Partner). Customers register
  themselves.
- [TODO] Purchase order approvals (approve/reject with note).
- [TODO] Read-only: suppliers, supplier detail, inventory, inventory
  detail, orders, order detail, deliveries.
- [TODO] Assign a Delivery Partner to a delivery (deliveries/create)
  and monitor progress.
- [NEW build] Audit Logs page: filter by user, module, date, keyword.
  Reads the `audit_log` table (currently empty). Rows are written by a
  shared helper when important actions happen.
- [TODO] Dashboard totals, reports (sales, inventory turnover, stock
  movement, expiry, user activity, delivery), settings, profile.
- [NEW] View customer feedback/complaints.

### 4.4 Customer (17 screens: 3 on DB, 3 mixed, 11 session/sample data)
- [DONE] Profile, family members, addresses, settings (database).
- [TODO] Catalog, search (with plain-JS suggestion dropdown), product
  page, alternates, home (top-selling, popular, available): move from
  `CustomerMedicine::seed()` to the `medicines` + `stock_batches` tables.
  OTC and Rx marked.
- [TODO] Cart on the database (`carts`, `cart_items`). Login required to
  add. Quantity cannot exceed available stock.
- [FIX] Prescription upload: file saves, but the record goes to the
  session. Save to `prescriptions` (+ items). JPG/PNG/PDF, max 5 MB,
  optional notes, status Pending.
- [TODO] Prescription status and history from the database.
- [TODO] Checkout -> `online_orders`, `online_order_items`, `payments`.
  Pickup or Delivery, address, family member (proxy order),
  PayHere sandbox or Cash on Delivery. Prescription items need an
  Approved, unexpired (24 h) prescription.
- [TODO] Orders: list, detail, track, cancel before processing, confirm
  receipt, digital receipt, reorder.
- [NEW] "Notify me when available" on out-of-stock medicines
  (one pending request per customer per medicine).
- [TODO] Notifications from the `notifications` table.
- [NEW] Submit feedback / complaints.

### 4.5 Pharmacist (16 screens: 7 on DB, 9 static, 1 orphan view)
- [DONE] POS sale create/store, history, edit, details on the database;
  stock is deducted and `stock_changes` written.
- [FIX] POS: remove the hardcoded fallback order on the "completed"
  screen and the default names ("Sarah Jenkins", "Paracetamol") on the
  bill. Only sell Active medicines (already done).
- [FIX] Prescription queue works; Prescription review is static ->
  load the real prescription by id.
- [TODO] Verify or reject prescription (rejection note required),
  edit quantities, suggest/approve substitute, set `valid_until`
  (24 h from approval).
- [TODO] Drug interaction warning from `drug_interactions`
  (override needs a written justification, saved in the notes).
- [TODO] Orders: list, details, verify availability, prepare, update
  status. Preparing allocates and deducts stock by **FEFO** (see
  section 6, rule 2) and writes `stock_changes`. A prepared Delivery
  order becomes Ready_for_dispatch (and gets a Pending `deliveries`
  row); a prepared Pickup order becomes Ready_for_pickup.
- [TODO] In-store pickup: find order by reference or customer name,
  mark Completed with timestamp.
- [TODO] Medicines (read-only search), notifications, dashboard,
  settings save (currently "not implemented").
- Orphan view `pharmacist/medicine/availability.php`: wire or delete.
- View delivery issue reports.

### 4.5b Delivery Partner (18 screens, all static)
Core screens to wire to the database:
- [TODO] Dashboard, assigned deliveries (filter, search), accept,
  delivery details, order detail, update status, confirm completion
  (sets delivered time and the order to Delivered), delivery history,
  notifications.
- [TODO] Cash on Delivery: confirm payment collected -> payment
  Successful with amount and time.
- [NEW] Report delivery issue (type + description) -> delivery Failed;
  Admin sees it.
- [TODO] Profile and edit profile.
Everything else on the 18 is an extra (section 5).

---

## 5. Extras (exist in code, not in the documents)

Do not delete. Do not wire until Step 7 unless the user asks.
- Admin: orders/create, orders/urgent, deliveries/optimize.
- Delivery: earnings, earnings report, withdraw, payment history,
  add payout method, upload document, audit log, support, privacy, terms.
- Customer: promo codes, save-for-later, delivery-slot picker and
  reschedule, allergy/condition flags, customer approving a
  substitute, download data, close account.
- Pharmacist: sale edit / cancel / refund (already on the database;
  leave as is).
At Step 7 the user decides per extra: wire it, leave it static and
label it, or remove it.

---

## 6. Cross-module rules

1. Medicines and batches are created by the Inventory Manager.
   Everyone else reads them.
2. Stock changes only in these places: preparing an online order (FEFO),
   POS checkout, receiving stock (adds), supplier return (reduces),
   manual correction by the Inventory Manager. Every change writes a
   row to `stock_changes`.
   Online orders: at checkout `online_order_items.batch_id` is NULL and
   no stock moves. Stock is allocated and deducted when the Pharmacist
   PREPARES the order, using FEFO: earliest `expiry_date` first,
   skipping batches that are expired or not `Available`. If one batch is
   not enough, the item is split into several `online_order_items`
   rows, one per batch. Every deduction writes a `stock_changes` row
   (`Sale`, `reference_type = 'Online_Order'`).
3. A prescription medicine is ordered online only with an Approved,
   unexpired prescription.
4. Purchase order: Inventory Manager raises (Pending) -> Admin approves
   or rejects -> Inventory Manager receives stock against it (Received).
5. Delivery: Pharmacist prepares the order -> order Ready_for_dispatch
   and a `deliveries` row with status Pending is created -> Admin
   assigns a Delivery Partner (delivery Assigned) -> partner accepts
   (Accepted) -> In_transit (order becomes Dispatched) -> Delivered
   (order becomes Delivered), or Failed with an issue report.
   COD: payment becomes Successful only when the partner confirms
   collection.
6. Pickup: Pharmacist prepares the order -> Ready_for_pickup ->
   Pharmacist marks Completed when it is handed over.
7. Out-of-stock request: customer requests -> Inventory Manager sees it
   -> Resolved by hand when stock arrives.
8. Important actions write one row to `audit_log`
   (user_id, action, module, created_at) through one shared helper:
   logins, stock changes, order approvals, PO decisions, returns,
   account changes.

---

## 7. Role access summary

| Area | Customer | Pharmacist | Inventory Mgr | Admin | Delivery Partner |
|---|---|---|---|---|---|
| Medicine/batch write | no | no | yes | no (view) | no |
| Suppliers write | no | no | yes | no (view) | no |
| Purchase orders | no | no | raise, receive | approve/reject | no |
| Prescriptions | upload, view own | verify/reject | no | view | no |
| Online orders | own | prepare, update | no | monitor | own deliveries |
| POS | no | yes | no | no | no |
| Deliveries | track own | view issues | no | assign, monitor | own only |
| Users | own profile | own profile | own profile | all staff | own profile |
| Audit logs | no | no | no | yes | no |
| Reports | no | sales | inventory, expiry | all | no |

---

## 8. Open questions (ask the user, do not guess)

1. The Interim Report objectives still list "Sales Representatives".
   Fixing that wording is the user's job.
2. Which extras (section 5) are kept at Step 7.
3. Anything not covered here: ask.