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
7. Online payment = PayHere sandbox plus Cash on Delivery. (Step 4B:
   cash only; PayHere sandbox DONE in Step 7A, see 4.4.)
8. Status words come from the schema (section 3), not the documents.
9. Soft delete only: medicines and user accounts are set Inactive,
   never hard-deleted.
10. Guests may browse the catalog but must log in to add to the cart.
11. Prescription images live in `storage/prescriptions/`.
12. **Extras rule:** screens that exist in the code but are not listed
    in section 4 are "extras" (see 5). Do not delete them and do not
    wire them to the database until Step 7, unless the user says so.
13. PHPMailer and the Lucide icon file are APPROVED (supervisor
    permission). Keep them. **Changed by decision 34:** forgot password now
    uses NIC + mobile + a one-time SMS code (simulated), not email.
    PHPMailer (`lib/PHPMailer`, `app/core/Mailer.php`) is KEPT but UNUSED
    (no caller); the old `password_resets` table is kept and unused.
14. Delivery Partner scope is limited to the Proposal use cases and the
    Interim Report scope. No earnings, withdrawals, payouts, document
    upload, support pages, route optimization, or delivery audit log.
15. Every module is limited to the Proposal and Interim Report scope.
    Customer promo codes, save-for-later, delivery-slot picker and
    reschedule, download-my-data and close-account are removed.
16. **Price rule:** the price a customer sees and pays (online and at the
    POS counter) is `medicines.unit_price`. `stock_batches.selling_price`
    is informational only.
17. **Online orders (Step 4B):**
    - Every online order starts as `Pending_review`. The Pharmacist
      reviews and prepares EVERY order, OTC or Rx.
    - An order with Rx items is linked to ONE prescription
      (`online_orders.prescription_id`): Approved, for the same person
      (`family_member_id`, NULL = the account holder), `valid_until` in
      the future, and not used by another order that is not Cancelled
      or Rejected.
    - No delivery fee in this version (`delivery_fee` = 0).
    - Payment for now: Cash on Delivery (delivery orders) or Cash at
      pickup (pickup orders) = a `payments` row, method Cash, status
      Pending, amount = order total. Step 7A added "Pay online" (PayHere
      sandbox, method Online_Gateway, also Pending until PayHere confirms
      it). No card option at checkout.
    - Delivered delivery orders become `Completed` when the customer
      presses "Confirm receipt".
18. **Not built:** customer approval of substitutes (the pharmacist
    decides, decision 19) and more than one file per prescription.
19. **Substitution (Step 5A):** the pharmacist's decision, with no
    customer approval step. For an out-of-stock item the pharmacist may
    pick an in-stock Active medicine with the same generic name; the item
    becomes `Substitute_approved` (`substitute_medicine_id`,
    `substitute_decision = Approved`) and the customer is told in the
    approval notification.
20. **Approving needs at least one item.** Items that are out of stock and
    have no substitute are saved as `Awaiting_restock`; approval is still
    allowed.
21. **Drug interactions never block on their own:** the pharmacist must
    remove or substitute an item, or write an override justification
    (required text), which is saved in `pharmacist_notes`.
22. **Validity:** approval sets `approved_at = now` and
    `valid_until = now + prescription_valid_hours` (SystemSetting).
23. **Notifications:** new code writes them through the shared
    `Notification` model (`send`, `sendToRole`, `sendToCustomer`), inside
    the caller's transaction. Every Active pharmacist is notified of a new
    prescription and a new online order.
24. **Online order fulfilment (Step 5B):**
    - Flow: `Pending_review` -> `Approved` (or `Rejected`, reason
      required) -> `Preparing` (stock is allocated here, FEFO) ->
      `Ready_for_pickup` or `Ready_for_dispatch` (a Pending `deliveries`
      row is created) -> pickup: `Completed` at handover; delivery: the
      Delivery Partner flow (Step 6).
    - The pharmacist may reject from `Pending_review` or `Approved`
      (no stock allocated yet). Once an order is `Preparing` it cannot be
      rejected or cancelled.
    - A shortage is handled by the pharmacist reducing or removing the
      short line (total, tax and the pending payment are recomputed and
      the customer is told), never by silently shipping less. An order
      with no line left is rejected instead.
    - Pickup handover: payment Cash -> `Successful`, `collected_by` =
      the pharmacist, `collected_at` = now. A representative's name goes
      into `online_orders.notes`.
25. **Minimum shelf life [DONE]:** a batch is sellable only if its status
    is `Available`, it has units, and `expiry_date >= today + N days`, where
    N is the Admin setting `min_shelf_life_days` (default 7, allowed 1-60,
    migration 017). The rule lives once, in `InventoryBatch::sellableSql()`
    and `medicineStockSql()`, so the shop, cart, checkout, FEFO preparing,
    POS, pharmacist screens and low-stock numbers all agree. `Expired` is
    still set only after the real expiry date. If Start preparing is short
    only because of this rule, the message says "Some stock is too close to
    expiry to sell (less than N days left)."
26. **POS uses FEFO [DONE]:** the pharmacist chooses the medicine, not the
    batch. `PhysicalSale::createSale()` locks the sellable batches and takes
    stock earliest expiry first, with the same shared code as online
    preparing (`InventoryBatch::lockSellableBatches()` and `takeFefo()`):
    one item row and one `stock_changes` row per batch. A POS edit may raise
    a quantity only on a batch that is still sellable.
27. **POS prescription tick [DONE]:** a POS line for a prescription medicine
    needs "I have seen the prescription" ticked, checked on the server. The
    fact is saved in `physical_orders.notes` and shown on the bill and in the
    sale details. No column was added.
28. **Paid-online handover [DONE]:** if the payment is already Successful,
    the handover does not touch it, the screen says "Paid online, nothing to
    collect", and the audit row says "Order handed over (paid online)". A
    Cash, Pending payment still becomes Successful ("cash collected").
    Text about paying at pickup appears only for an unpaid Cash order.
29. **Stock request notification [DONE]:** marking a request Resolved writes
    "<medicine> is back in stock. You can order it now." through
    `Notification::sendToCustomer()` in the same transaction, with the
    request row locked. It cannot run twice, and it is refused while the
    medicine has no sellable stock.
30. **POS payment details [DONE]:** a POS sale records who took the money and
    when (`payments.collected_by`, `collected_at`). Editing or cancelling the
    sale leaves both unchanged.
31. **Deactivating a Delivery Partner [DONE]:** refused while the partner holds
    a delivery in Assigned, Accepted or In_transit: "This partner has N active
    deliveries. Re-assign or complete them before deactivating the account."
    The Deliveries list has an "Active" filter, and the account page links to it.
    Reactivating and every other role are unchanged.
32. **Refund flag on reduced paid orders [DONE]:** when a line is reduced or
    removed on an order paid online, the same transaction appends "Refund due:
    LKR <amount>, to be returned manually" to `payments.notes`, tells the
    customer and writes an audit row. The amount is old total - new total, so it
    includes the tax on the removed quantity. No money moves and the payment
    stays Successful. The line shows on the Pharmacist and Admin order details.
33. **Prescription-to-order journey [DONE]:** the customer's approved
    prescription page shows each medicine's price and live availability
    (sellable stock: In stock / Low stock / Out of stock) and a coloured
    `status_badge()`; Awaiting_restock lines point to "Notify me when
    available". "Order these medicines" (POST, CSRF) SETS the cart to the
    prescribed quantity of every Available line and every approved
    substitute, capped at sellable stock, skipping Awaiting_restock, and
    checkout pre-selects that prescription. Checkout lists only the chosen
    person's usable prescriptions and shows, before "Place order", a
    coverage table per Rx line; if no single prescription covers every Rx
    line, "Place order" stays disabled ("One order can use one
    prescription"). `CustomerOrder::place()` keeps every rule but gives a
    specific reason (expired, used by order X, rejected, pending, other
    person, not on it, above prescribed). The cart says per Rx line which
    prescription covers it; nothing is removed from the cart
    automatically. Approval and rejection notifications link to the
    prescription page (`notifications.link`, migration 018).

34. **NIC login and customer records [DONE, Nov 2026, approved by the
    supervisor; full record in `docs/NIC_CHANGE_PLAN.md`]:**
    - **Login ID = NIC** for all five roles. Stored as 12 digits, unique.
      Old 9 digits + V/X converts (`19` + YY + DDD + `0` + last 4). Checked:
      format, year 1900 to this year, day 001-366 (male) or 501-866 (female).
    - **One person = one `users` row.** A row with a password is an
      ACCOUNT; a row without one is a RECORD (made at the counter) and can
      never log in. "Mobile" is the existing `users.phone` (07XXXXXXXX).
      Email is optional (PayHere still needs one: "Pay online" is disabled
      without it, cash still works).
    - **Login failures** all show exactly "Invalid NIC or password." (bad
      format, unknown NIC, record without a password, wrong password,
      deactivated, Walk-in), with a dummy password check for equal timing.
    - **Temporary passwords** (new staff made by the Admin, a customer record
      given online access by the Pharmacist) set `must_change_password`;
      every page sends the user to "Change password" first (checked once, in
      `Controller::__construct()`).
    - **Register:** a new NIC creates an account; a NIC that is a counter
      record without a password is CLAIMED with a 6-digit code sent to the
      mobile ON FILE; any other existing NIC gets one neutral message.
    - **Forgot password:** NIC + mobile, then a 6-digit code, then a new
      password. Codes: stored only as a hash, 10 minutes, 5 tries, 60 s
      between requests, one active per user and purpose. Step 1 always
      shows the same message.
    - **SMS is simulated** (`sms_outbox`, Admin-only "SMS inbox (demo)").
    - **Admin:** creates staff with NIC + mobile (temporary password) and may
      correct any user's NIC (audited, masked).
    - **Profiles:** NIC read-only; a CHANGED mobile needs the current
      password; email optional.
    - **Walk-in Customer:** ONE real `users` row (`is_walk_in = 1`, no NIC,
      no password, migration 022), found by its flag, never by its id. A
      counter sale without a NIC links to it; it never logs in, is never
      listed, edited or counted.
    - **Counter sale (POS):** NIC asked for, never forced; found -> linked
      after the "I have checked the customer's NIC" tick; not found -> the
      pharmacist may create a record; invalid -> message, clear it to sell as
      Walk-in. Every sale with a prescription-only item needs the tick AND the
      patient name, doctor name and prescription date (`counter_prescriptions`).
    - **Online access at the counter (follow-up 6B):** when the NIC is new,
      or belongs to an Active customer record WITHOUT a password, the sale
      form offers an unticked "Give online access (temporary password)"; a
      record that already has an account shows "Already has online access".
      The server checks everything again and gives access only AFTER the
      sale is saved (a refused sale never issues a password), using the SAME
      model method as the Customers page (`PharmacistCustomer::upgrade()`).
      The password is shown once on the sale-completed page, outside the
      printable bill, and never in the bill, audit rows, logs or flash.
    - **Pharmacist Customers page:** search, create records, edit records
      without a password, give online access (temporary password shown once,
      "I have checked the physical NIC").
    - **Customer:** sees their own counter purchases (read only) under My
      Orders. Staff screens show customers' NICs MASKED (last 4 digits); a
      full NIC appears only on the Admin account screens and the owner's own
      profile.
    - **Existing users** got deterministic demo placeholder NICs from
      `database/backfill_nic.php` (see the demo table in README).
    - Known limitations: section 9.

---

## 3. Status values

The schema ENUMs are the truth. Step 1A adds a few values (marked NEW).
Use shared constants in code.

| Thing | Values |
|---|---|
| Prescription | Pending, Approved, Prepared, Rejected (rejection needs a note; approval is valid 24 hours) |
| Prescription item | Pending, Available, Substitute_suggested, Substitute_approved, Awaiting_restock |
| Online order | Pending_review, Approved, Preparing, **Ready_for_dispatch (NEW, delivery order waiting for a partner)**, Ready_for_pickup, Dispatched, Delivered, Rejected, **Cancelled (NEW)**, **Completed (NEW, pickup handed over, or delivery receipt confirmed by the customer)**. Every order starts Pending_review. Delivery flow: Pending_review -> Approved -> Preparing -> Ready_for_dispatch -> Dispatched -> Delivered -> Completed (customer confirms receipt). Pickup flow: Pending_review -> Approved -> Preparing -> Ready_for_pickup -> Completed. Cancelled: by the customer, only from Pending_review or Approved. |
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
State checked against the code in Step 7B (Oct 2026).

### 4.1 Auth (shared)
- [DONE, decision 34] Login by NIC for all five roles (old or new NIC form);
  every failure says "Invalid NIC or password."; forced change of a
  temporary password; register with NIC + mobile (or claim a counter record
  with a one-time code); forgot password with NIC + mobile + one-time code
  (simulated SMS, Admin "SMS inbox (demo)"); logout; hashing; role redirect;
  guards.
- [CHANGED] The old email reset through PHPMailer is no longer used
  (decision 13 as changed by 34).
- [DONE] Profile for every role: name, email, phone, change password
  (shared `User::updateProfile()` / `changePassword()`): Customer (4C),
  Inventory Manager, Admin, Pharmacist (5B), Delivery Partner (6).

### 4.2 Inventory Manager (all screens on the database)
- [DONE] Medicines list (search, filters), add, edit; deactivate /
  reactivate (soft delete, status Inactive).
- [DONE] Stock & Batches list and Add batch (batch number, mfg date,
  expiry, purchase price, selling price, quantity); batch adjustment
  (manual correction with a reason). Every change writes `stock_changes`.
- [DONE] Suppliers: list, add, update, deactivate / reactivate.
- [DONE] Purchase orders: raise -> Admin approves/rejects -> receive
  (receiving adds batches and writes `stock_changes`); cancel.
- [DONE] Low-stock alerts and near-expiry alerts (SQL on page load).
- [DONE] Stock movements (read `stock_changes`, filter by date/medicine).
- [DONE] Supplier returns (damaged/expired): reduces stock, writes
  `stock_changes`.
- [DONE] Out-of-stock request list: view, mark Resolved (customer notified,
  refused without sellable stock, decision 29).
- [DONE] Expiry Alerts: "Unsellable, action needed" lists batches with units
  that are past expiry or have fewer than N days left. Each row links to the
  existing supplier return and stock correction forms. Inventory report and
  dashboard show unsellable units separately (dashboard also counts batches).
- [DONE] Reports: inventory, expiry, stock movement (HTML, print, CSV).
- [DONE] Dashboard numbers, notifications, profile.
- The stock edit log (`stock_changes`) is append-only: no edit or delete
  in the UI.

### 4.3 Admin (all screens on the database)
- [DONE] Accounts list, create, detail/edit; deactivate / reactivate
  (no delete). The create form offers STAFF roles only (Pharmacist,
  Inventory_Manager, Delivery_Partner). Customers register themselves.
  A Delivery Partner with active deliveries cannot be deactivated (decision 31).
- [DONE] Purchase order approvals (approve; reject with a required note).
- [DONE] Read-only: suppliers, supplier detail, inventory, inventory
  detail, orders, order detail, deliveries, delivery detail.
- [DONE] Assign a Delivery Partner to a delivery (deliveries/create)
  and monitor progress (Step 6 adds the customer notification). The Admin
  may also move an Assigned or Accepted delivery to another partner, who
  is told, as is the partner losing it. In_transit and Delivered cannot move.
- [DONE] Notifications (own rows, mark read / all read, unread count on the
  bell and in the sidebar). Every Active Admin is told when an order becomes
  Ready_for_dispatch and when a delivery fails.
- [DONE] Audit Logs page: filter by user, module, action, date, keyword.
  Rows are written by the shared `AuditLog` helper.
- [DONE] Dashboard totals, reports (sales, inventory turnover, stock
  movement, expiry, user activity, delivery; HTML, print, CSV),
  settings, profile.
- [DONE] View customer feedback/complaints, mark Resolved.
- [DONE] Settings also holds "Minimum shelf life (days)", 1-60 (decision 25).
- [DONE 7B-3] Read-only prescriptions: list (status filter, search by
  customer name or prescription id, 10 per page) and details (customer,
  family member, status, review note, valid until, items, image through
  `PrescriptionFile`). No approve / reject / edit for Admin.
- REMOVED (Step 7B): the static extras orders/create and orders/urgent.

### 4.4 Customer (complete, PayHere sandbox added in Step 7A)
- [DONE 4C] Profile: name, email (unique), phone saved to `users` through
  the shared `User::updateProfile()`; change password through
  `User::changePassword()` (current password required, min 8).
- [DONE 4C] Family members (add, edit, remove; a member named on an
  order or prescription cannot be removed, because `family_members` has
  no status column) and addresses (orders keep a text copy, so removing
  an address never changes an order). Allergy/condition flags kept.
- [DONE 4C] Settings: only `customer_settings` (order and prescription
  notification switches; they decide whether those messages are sent).
- [DONE 4A] Catalog, search (with plain-JS suggestion dropdown), product
  page, alternates, home (top-selling, popular, available) on the
  `medicines` + `stock_batches` tables. OTC and Rx marked.
- [DONE 4A] Cart on the database (`carts`, `cart_items`). Login required to
  add. Quantity cannot exceed available stock.
- REMOVED (decision 15): promo codes, save-for-later (4A),
  delivery-slot picker and reschedule, download-my-data and
  close-account (4B). All code is gone.
- [DONE 4B] Prescription upload to `prescriptions`: for the customer or
  a family member, one file (JPG/PNG/PDF, max 5 MB, extension AND real
  content checked), random file name in `storage/prescriptions/`,
  optional customer note (`customer_notes`, migration 015), status
  Pending.
- [DONE 4B] Prescription history (10 per page), detail, and the image
  served by a controller to its owner only.
- [DONE 4B] Checkout -> `online_orders` (Pending_review),
  `online_order_items` (batch_id NULL), `payments` (Cash, Pending), in
  one transaction. Pickup or Delivery, saved address, family member
  (proxy order). Rx items need an Approved prescription for the same
  person, still valid, not used by another live order (decision 17).
- [DONE 7A] PayHere sandbox as a second payment option ("Pay online").
  The order is created as usual (Pending_review, payment Online_Gateway /
  Pending), then the customer is sent to the PayHere sandbox checkout.
  PayHere's notify (md5sig checked, amount checked, payment row locked)
  sets the payment Successful or Failed; "Pay now" re-opens it. Credentials
  live in the git-ignored `config/payhere.local.php`; without them the
  option shows "Online payment is not configured" and cash still works.
  **Sandbox return fallback (demo only):** localhost cannot receive
  notify, so when `sandbox` AND `trust_return_in_sandbox` are true, the
  owner returning from PayHere marks a still-Pending payment Successful
  with `payments.notes = "Sandbox: confirmed on return"` (migration 016).
  Must be off on a real server. A paid order that is cancelled or
  rejected becomes Refunded (refund handled manually).
- [DONE, decision 33] Prescription to order: price and availability on
  the prescription page, "Order these medicines" fills the cart, checkout
  coverage table and person filter, one clear reason for every refusal,
  cart shows which prescription covers each Rx line, notification links.
- [DONE 4B] Orders: list (status filter, 10 per page), detail with
  progress line, cancel (Pending_review / Approved only), confirm
  receipt (Delivered -> Completed), printable receipt, reorder.
- [DONE 4B] Dashboard on real data.
- [DONE 4A] "Notify me when available" on out-of-stock medicines
  (one pending request per customer per medicine).
- [DONE 4C] Notifications from the `notifications` table (10 per page,
  mark read, mark all read, unread badge). Written for: order received,
  order cancelled, prescription received (4C), back in stock (Inventory
  Manager). The Pharmacist and Delivery steps must add: prescription
  approved / rejected, order status changes, delivery assigned / out
  for delivery / delivered / failed (use `CustomerNotification::notify()`).
- [DONE 4C] Submit feedback / complaints (`feedback`), optional own
  order, list of own submissions with Pending / Resolved.

### 4.5 Pharmacist
- [DONE] POS sale create/store, history, edit, details on the database;
  stock is deducted and `stock_changes` written.
- [DONE 5A] POS: no fallback order on the "completed" screen and no
  default names on the bill; a missing sale is a 404. Only Active
  medicines are sold.
- [DONE] POS: stock taken by FEFO (decision 26), prescription tick
  (decision 27), who collected the money and when (decision 30).
- [DONE] Reducing or removing a line on a paid online order flags the refund
  due (decision 32).
- [DONE] Prescription review and Alternative Review choose medicines with a
  searchable dropdown in plain JavaScript (`medicine-picker.js`): empty field
  shows all, typing narrows by name and strength (the strength is part of the
  medicine's name), arrow keys, Enter, Esc. The server refuses a missing or
  non-Active `medicine_id`.
- [DONE 5A] Prescription queue: Pending first (oldest first), status
  filter, search by customer or family member name, 10 per page.
- [DONE 5A] Review screen on the database: the file (shared
  `PrescriptionFile` helper), who it is for, the customer's note, the
  patient's allergies and conditions; add/remove prescribed medicines
  (quantity, dosage, instructions) with live sellable stock.
- [DONE 5A] Substitute (Alternative Review): same generic name, Active,
  in stock; pharmacist's decision (decision 19).
- [DONE 5A] Drug interaction warning from `drug_interactions` (override
  needs a written justification, saved in the notes; decision 21).
- [DONE 5A] Approve (at least one item; valid_until from the setting)
  or Reject (reason required), one transaction each, audit log, customer
  notified. Only Pending prescriptions can change.
- [DONE 5A] Medicines: read-only list (search, category, Rx/OTC, stock,
  price, in-stock alternates). The orphan `availability.php` was deleted.
- [DONE 5B] Online orders: list (Pending_review first, status / type
  filters, search by reference or customer, 10 per page) and details
  (items with batches, prescription and what it allows, patient's
  allergies and conditions, interaction warning, payment, delivery and
  its issues, read only).
- [DONE 5B] Approve (Rx lines re-checked against the prescription,
  medicines Active) / Reject (reason required, from Pending_review or
  Approved; frees the prescription).
- [DONE 5B] Start preparing: **FEFO** allocation in one transaction with
  row locks (section 6, rule 2): items split per batch, batches reduced
  (Depleted at 0), one `stock_changes` row per batch. A shortage changes
  nothing; the pharmacist reduces or removes the short line (totals and
  pending payment recomputed, customer notified) and tries again.
- [DONE 5B] Mark ready: Pickup -> Ready_for_pickup; Delivery ->
  Ready_for_dispatch + a Pending `deliveries` row; the prescription
  becomes Prepared.
- [DONE 5B] In-store pickup: find by reference or customer name, hand
  over -> Completed, cash payment Successful (collected_by, collected_at),
  representative's name in the order notes.
- [DONE 5B] Printable invoice (window.print + @media print).
- [DONE 5B] Dashboard (real numbers, each card links to its list),
  Notifications (own rows, mark read / all read, unread badge in the top
  bar, live "needs attention" counts), Profile & Settings (name, email,
  phone, password through the shared User model; licence read only).
- [DONE 5B, per order] Delivery issue reports are shown read only on the
  order details. [DONE 7B-3] A read-only list of all reported issues
  (issue type and date filters, newest first, 10 per page, each row links
  to the order details).
- [DONE 7B-3] Pharmacist sales report: counter (POS) sales in a date
  range (default this month): number of sales, revenue, revenue by
  payment method, top 10 medicines by quantity. Refunded (cancelled or
  refunded) sales are shown separately and not counted. Print / Save as
  PDF and CSV; audit row per report.

### 4.5b Delivery Partner (7 screens, all on the database, Step 6)
Scope is fixed by section 2, decision 14. Screens:
- [DONE 6] Dashboard: counts of MY deliveries (Assigned, Accepted,
  In_transit, Delivered today, Failed) and the next 5 active ones.
- [DONE 6] Deliveries: the partner's own active deliveries (status
  filter, search by order reference or customer name, 10 per page).
- [DONE 6] Delivery Details (`order-detail`): order reference, customer
  name, delivery address, customer contact number, medicines and
  quantities, payment method and the amount to collect (COD only).
  Another partner's delivery is a 404.
- [DONE 6] Delivery History: my Delivered and Failed deliveries, newest
  first, with their COD collection, 10 per page.
- [DONE 6] Notifications (own rows, mark read / all read, unread badge).
- [DONE 6] Profile and Edit Profile (own profile only: name, email,
  phone, password; vehicle read only, set by the Admin).

Actions on Delivery Details (one transaction each, delivery row locked
`FOR UPDATE`, audit row, see docs/modules/DeliveryPartner.md):
- [DONE 6] Accept assignment (Assigned -> Accepted).
- [DONE 6] Update status: Accepted -> In_transit (order Dispatched).
  Every other jump is refused with a message.
- [DONE 6] Confirm completion: In_transit -> Delivered (delivered time,
  order Delivered). The receiver name is REQUIRED (user decision,
  Step 6) and stored with an optional note in `deliveries.notes`.
- [DONE 6] Confirm COD payment collected: "COD collected" must be
  ticked for a Cash payment; payment Successful with amount, collector
  and time. A different amount needs a discrepancy note, stored in
  `deliveries.notes`.
- [DONE 6] Report delivery issue (type + description) -> delivery
  Failed, a `delivery_issues` row, order back to Ready_for_dispatch for
  re-assignment; customer, every Pharmacist and every Admin notified.
- [DONE 6] Show the customer's contact number.
- [DONE 6] Customer notified when the Admin assigns a partner
  (`AdminDelivery::assign()`), when it is out for delivery, delivered
  or failed.

---

## 5. Extras (exist in code, not in the documents)

Do not delete. Do not wire until Step 7 unless the user asks.
- REMOVED in Step 7B (static, out of scope): Admin orders/create and
  orders/urgent.
- Customer: allergy/condition flags. (Customer approving a substitute
  is NOT built, decision 18.)
- Removed by decision 15 (not extras any more): Customer promo codes,
  save-for-later, delivery-slot picker and reschedule, download data,
  close account.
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
   skipping batches that are not sellable (decision 25). If one batch is
   not enough, the item is split into several `online_order_items`
   rows, one per batch. Every deduction writes a `stock_changes` row
   (`Sale`, `reference_type = 'Online_Order'`). POS checkout uses the same
   FEFO code (decision 26, `reference_type = 'Physical_Order'`).
3. A prescription medicine is ordered online only with an Approved,
   unexpired prescription for the same person, that lists it (or its
   approved substitute), in at most the prescribed quantity, and that no
   other live order uses. One order uses ONE prescription. Checkout shows
   this check per line before "Place order"; `CustomerOrder::place()`
   checks it again on the server (decision 33).
4. Purchase order: Inventory Manager raises (Pending) -> Admin approves
   or rejects -> Inventory Manager receives stock against it (Received).
5. Delivery: Pharmacist prepares the order -> order Ready_for_dispatch
   and a `deliveries` row with status Pending is created -> Admin
   assigns a Delivery Partner (delivery Assigned) -> partner accepts
   (Accepted) -> In_transit (order becomes Dispatched) -> Delivered
   (order becomes Delivered), or Failed with an issue report (the order
   goes back to Ready_for_dispatch and the Admin re-assigns it). The
   customer then presses "Confirm receipt" and the order becomes
   Completed.
   COD: payment becomes Successful only when the partner confirms
   collection.
6. Pickup: Pharmacist prepares the order -> Ready_for_pickup ->
   Pharmacist marks Completed when it is handed over.
7. Out-of-stock request: customer requests -> Inventory Manager sees it
   -> Resolved by hand when sellable stock arrives; the customer is notified
   (decision 29).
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
| POS | own counter purchases (view) | yes | no | no | no |
| Deliveries | track own | view issues | no | assign, monitor | own only |
| Users | own profile | own profile + customer records (Customers page) | own profile | all staff; NIC correction for anyone | own profile |
| Audit logs | no | no | no | yes | no |
| SMS inbox (demo) | no | no | no | yes | no |
| Reports | no | sales | inventory, expiry | all | no |

Step 7B-3: the three gaps in this table are DONE - Admin "view"
prescriptions (`/admin/prescriptions`), Pharmacist "view issues"
(`/pharmacist/delivery-issues`) and Pharmacist "sales"
(`/pharmacist/reports/sales`).

---

## 8. Open questions (ask the user, do not guess)

1. The Interim Report objectives still list "Sales Representatives".
   Fixing that wording is the user's job.
2. Which extras (section 5) are kept at Step 7.
3. Anything not covered here: ask.
4. **Pending with the supervisor (decision 34):** how a lone Admin who is
   locked out recovers (see limitation 5 in section 9).

---

## 9. Known limitations (NIC change, decision 34)

1. **NIC authenticity cannot be verified online.** The system checks only
   the format, the year and the day digits, and that the person holds the
   mobile number on file (one-time code). At the counter the pharmacist looks
   at the physical NIC card ("I have checked ..." ticks).
2. **SMS is simulated.** No message is really sent: it is a row in
   `sms_outbox`, and the one-time code is visible on the Admin-only
   "SMS inbox (demo)" page. A real system would use an SMS gateway and never
   store the text.
3. **Registration reveals that a NIC is already taken** (the neutral message,
   or the code page for a counter record). Forgot password does not reveal it.
4. **No brute-force lockout on login** (no attempt counter per NIC or IP).
   Only the one-time codes are limited (5 tries, 10 minutes, 60 s cooldown);
   bcrypt makes each password guess slow.
5. **A lone locked-out Admin cannot recover:** the codes are read in the
   Admin-only inbox. Options discussed: a second Admin account, an Admin
   password reset by another Admin, or a command-line reset script. Decision
   pending with the supervisor.
6. **Family members (Self, Father, ...) have no NIC.** A family member who
   comes to the counter with their own NIC becomes a separate record with no
   link to the family_members row.
7. **Backfilled NICs are demo placeholders** (made from the user id by
   `database/backfill_nic.php`). The Admin corrects them to real NICs.
8. **A customer record created at the counter stays** even if the sale then
   fails (e.g. not enough stock); the next attempt finds it by NIC.
