# Admin module – hand-off note

> **Status:** complete (Part 3A + Part 3B). Accounts, PO Approvals,
> read-only Suppliers and Inventory, Audit Logs, Dashboard, Orders,
> Deliveries (assign + monitor), Reports, Settings, Profile, Feedback,
> and (Step 7B-3) read-only Prescriptions.
> The two static extras (`orders/create`, `orders/urgent`) were removed
> in Step 7B: they were out of the Proposal scope (SPEC decision 15).
> `deliveries/optimize` was removed in Step 3C (SPEC section 2, decision 14).

Read this before the viva. Log in with NIC `198310300003` (or the old form `831030003V`) / `Demo@1234`.
Database tables and columns: `docs/SCHEMA.md`. What to build: `SPEC.md` 4.3.
The Inventory Manager note (`docs/modules/InventoryManager.md`) explains the
shared rules (sellable stock, transactions, soft delete) in more detail.

---

## 1. How a request flows (MVC)

```
browser -> public/index.php -> app/core/Router.php (config/routes/admin.php)
        -> controller method   app/controllers/Admin<Name>Controller.php
        -> model method        app/models/Admin<Name>.php  (or a reused shared model)
        -> view                app/views/admin/<screen>/<page>.php (display only)
```

- Every Admin controller extends **`AdminBaseController`**. It sets the view
  folder, adds the pending-PO count for the sidebar badge, and holds three
  small input helpers: `dateInput()` (a real YYYY-MM-DD or ''),
  `dateRange()` (report dates, default this month) and `pageNumber()`.
- Every action starts with `requireRole(Status::ROLE_ADMIN)`; every POST
  action starts with `verifyCsrf()`, and every form prints `csrf_field()`.
- Every Admin view includes `partials/layout_top.php` and
  `partials/layout_bottom.php`, so each view only holds its own content.
  Status colours come from `partials/badges.php` (one map per status type).
- Each screen has its own CSS file in `public/assets/css/Admin/`
  (`orders.css`, `deliveries.css`, ...). `pages.css` only holds styles
  shared by several screens.

---

## 2. Screens

| Screen | Route(s) under `/admin` | Controller::method | Model(s) | Tables |
|---|---|---|---|---|
| Dashboard | GET `/dashboard` | Dashboard::index | AdminAccount, AdminReport, AdminOrder, AdminDelivery, InventoryPurchaseOrder, InventoryMedicine, AdminFeedback, AdminAuditLog | users, payments, online_orders, deliveries, purchase_orders, medicines, stock_batches, feedback, audit_log |
| Accounts list | GET `/accounts` | Account::index | AdminAccount | users |
| Create staff account | GET/POST `/accounts/create` | Account::create / store | AdminAccount, AuditLog | users, pharmacist_profiles, delivery_partner_profiles, audit_log |
| Account detail / edit | GET `/accounts/detail?id=` (`&mode=edit`), POST `/accounts/update` | Account::detail / update | AdminAccount, AuditLog | users, *_profiles, audit_log |
| Deactivate / reactivate | POST `/accounts/deactivate`, `/accounts/reactivate` | Account::deactivate / reactivate | AdminAccount, AuditLog | users, audit_log |
| Orders (2 tabs) | GET `/orders` (`?tab=counter`) | Order::index | AdminOrder | online_orders, users, family_members, payments, physical_orders, physical_order_items |
| Order detail | GET `/orders/detail?id=` | Order::detail | AdminOrder, AdminDelivery | online_orders, online_order_items, stock_batches, payments, deliveries, delivery_issues |
| Prescriptions (view only) | GET `/prescriptions?status=&q=&page=` | Prescription::index | AdminPrescription | prescriptions, users, family_members, prescription_items |
| Prescription detail | GET `/prescriptions/show?id=`, image GET `/prescriptions/file?id=` | Prescription::show / file | AdminPrescription, `PrescriptionFile` | prescriptions, prescription_items, medicines, users, family_members |
| Deliveries list | GET `/deliveries` | Delivery::index | AdminDelivery | deliveries, online_orders, users |
| Delivery detail | GET `/deliveries/detail?id=` | Delivery::detail | AdminDelivery | deliveries, payments, delivery_issues, delivery_partner_profiles |
| Assign delivery | GET `/deliveries/create`, POST `/deliveries/assign` | Delivery::create / assign | AdminDelivery, AuditLog | deliveries, notifications, audit_log |
| Create missing Pending row | POST `/deliveries/create-pending` | Delivery::createPending | AdminDelivery, AuditLog | deliveries, audit_log |
| Notifications | GET `/notifications`, POST `/notifications/{id}/read`, `/notifications/read-all` | Notification::* | AdminNotification | notifications |
| PO Approvals | GET `/purchase-orders`, POST `/purchase-orders/approve`, `/reject` | PurchaseOrder::* | InventoryPurchaseOrder (reused), AdminPurchaseOrder | purchase_orders, notifications, audit_log |
| Suppliers (read only) | GET `/suppliers`, `/suppliers/detail?id=` | Supplier::index / detail | InventorySupplier, InventoryPurchaseOrder (reused) | suppliers, stock_batches, purchase_orders |
| Inventory (read only) | GET `/inventory`, `/inventory/detail?id=` | Inventory::index / detail | AdminInventory, InventoryBatch, InventoryStockMovement | medicines, stock_batches, stock_changes |
| Audit Logs (read only) | GET `/audit-logs` | AuditLog::index | AdminAuditLog | audit_log, users |
| Reports home | GET `/reports` | Report::index | InventoryReport (recent list) | audit_log |
| Sales report | GET `/reports/sales` (+ `/csv`) | Report::sales / salesCsv | AdminReport | payments |
| Inventory turnover | GET `/reports/turnover` (+ `/csv`) | Report::turnover / turnoverCsv | AdminReport | stock_changes, stock_batches, medicines |
| Stock movement | GET `/reports/stock-movement` (+ `/csv`) | Report::stockMovement / ...Csv | InventoryReport (reused) | stock_changes |
| Expiry | GET `/reports/expiry` (+ `/csv`) | Report::expiry / expiryCsv | InventoryReport (reused), SystemSetting | stock_batches |
| User activity | GET `/reports/user-activity` (+ `/csv`) | Report::userActivity / ...Csv | AdminReport | audit_log, users |
| Delivery report | GET `/reports/delivery` (+ `/csv`) | Report::delivery / deliveryCsv | AdminReport | deliveries, users |
| Payment issues (029) | GET `/payment-issues`, POST `/payment-issues/resolve` | PaymentIssue::index / resolve | PaymentIssue, AuditLog | payment_issues, online_orders, users, audit_log |
| Settings | GET/POST `/settings` | Settings::index / update | SystemSetting | system_settings, audit_log |
| My Profile | GET/POST `/profile`, POST `/profile/password` | Profile::index / update / changePassword | User (shared) | users, audit_log |
| Feedback & Complaints | GET `/feedback`, POST `/feedback/resolve` | Feedback::index / resolve | AdminFeedback | feedback, users, online_orders, audit_log |

An unknown order id (e.g. `/orders/detail?id=999`) goes back to the Orders
list with "That order was not found."

There is **no** route for: deleting an account, a feedback row or an audit
row; creating / editing / receiving a purchase order; adding or editing
suppliers or medicines; changing an order's status; approving,
rejecting or editing a prescription (the Pharmacist does that); or moving
a delivery past Assigned (the Delivery Partner does that).

---

## 3. The main flows in plain words

**Staff accounts.** The Admin creates Pharmacists, Inventory Managers and
Delivery Partners (never Customers: they register themselves, and never
other Admins). A Pharmacist also needs a row in `pharmacist_profiles`
(licence number, unique) and a Delivery Partner a row in
`delivery_partner_profiles` (vehicle type and number). The account and its
profile row are saved in **one transaction**. Passwords use `password_hash()`.

**Soft delete and lock-out.** Accounts are never deleted: orders,
prescriptions and the audit log point at them. "Deactivate" sets
`status = Inactive`. Login refuses any account that is not Active. A user who
is already logged in is also stopped: on every protected request
`Controller::requireAuth()` reads the account's current status (one query by
primary key, `User::currentStatus()`); if it is not Active the session is
destroyed and the user goes to the login page with "Your account is no
longer active".

**Safety rules.** An Admin cannot deactivate their own account, a role never
changes after creation, and the last active Admin can never be deactivated.
A Delivery Partner holding a delivery in Assigned, Accepted or In_transit cannot
be deactivated (`AdminDelivery::countActiveForPartner()`); the account page links
to those deliveries on the Deliveries list ("Active" filter).

**Payment issues (migration 029).** Every amount the pharmacy must settle by
hand is a `payment_issues` row: refunds due (cancel/reject/reduction after an
online payment, a PayHere payment for a closed order, a second PayHere
charge, extra paid during a reduction, COD overpayment) and COD shortfalls.
Admin > Payment Issues lists them (Open first) and "Mark resolved" needs a
note saying what was done; it is a conditional UPDATE (`WHERE status =
'Open'`), so two Admins cannot both resolve one, and it is audit logged. The
order detail shows the issues of that order. Older "Refund due" lines in
`payments.notes` (before 029) are still shown. Nothing in the project moves
money.

**Purchase order approval.** The Inventory Manager raises a PO (`Pending`).
The Admin approves it or rejects it with a required reason, in **one
transaction**: lock the PO row (`SELECT ... FOR UPDATE`), check it is still
`Pending`, save the decision, notify the Inventory Manager, write the audit row.

**Orders (monitor only).** The Online tab lists `online_orders` with the
customer, the family member it was ordered for, Pickup/Delivery, total, the
latest payment status, the order status and the date. Filters: status, type,
date range and a search on reference / customer / family member name. Each
status chip shows how many orders are in it. The Counter Sales tab lists
`physical_orders` (POS sales) read-only. The detail page shows the items
(with the batch once the Pharmacist has allocated stock), the totals, every
payment row, and the delivery with its issues. The schema has no separate
rejection / cancellation reason column, so `online_orders.notes` is shown.

**Deliveries (assign and monitor).** When the Pharmacist prepares a Delivery
order it becomes `Ready_for_dispatch` and gets a `deliveries` row with status
`Pending` and no partner (migration 014 made `delivery_agent_id` and
`assigned_by` NULL-able for exactly this). Every Active Admin gets a
notification when this happens. On **Assign Delivery** the Admin
picks a `Pending` delivery, a `Failed` one, or an `Assigned` / `Accepted` one
to move away from its current partner, and an Active
Delivery Partner; the list shows how many open deliveries (Assigned,
Accepted, In_transit) each partner already has. `AdminDelivery::assign()` is
**one transaction**: lock the delivery row, check its status is one of
`ASSIGNABLE_STATUSES` (Delivered / In_transit are refused), refuse moving it to
the partner who already holds it, check the order is not
finished or cancelled, check the partner is an Active Delivery_Partner, set
`delivery_agent_id`, `assigned_by`, `status = Assigned`, `assigned_at = NOW()`,
insert a `notifications` row "New delivery assigned: <order ref>" for the
partner and (Step 6) a "delivery partner assigned" one for the customer
through `Notification::sendToCustomer()`, tell any partner losing the delivery,
write the audit row, commit. If a Ready_for_dispatch order has no
deliveries row (Step 5 not built yet), it appears under "Needs a delivery
record" with a button that creates the Pending row (contact number = the
customer's phone). The other status changes are done by the Delivery Partner.

**Notifications.** `AdminNotificationController` and `AdminNotification` show
the Admin's own rows from `notifications`, 10 per page, with mark read and mark
all read. `AdminBaseController::render()` adds the unread count for the bell and
the sidebar. The rows are written by the shared `Notification` model: order ready
to assign (`PharmacistOrder::markReady()`) and delivery failed
(`DeliveryPartnerDelivery::reportIssue()`).

**Dashboard.** Only live counts from the same model methods the other screens
use, so the numbers always match: active users per role, sales today and this
month (sum of `Successful` payments), online orders per main status, Pending
PO approvals, open deliveries (Pending + Assigned + Accepted + In_transit),
failed deliveries, low-stock medicines (same rule as Inventory), unresolved
complaints, the 5 newest orders and the 5 newest audit rows. Every card links
to its screen.

**Reports.** Same pattern as the Inventory Manager: filters in a GET form,
an HTML table with a total row, "Print / Save as PDF" = `window.print()` with
an `@media print` block in `report_view.css` that hides the sidebar, topbar,
buttons and filters, and "Download CSV" = `fputcsv()` with
`Content-Type: text/csv` and `Content-Disposition: attachment`, using the same
filters and the same model method. Text cells that start with `= + - @` get a
leading apostrophe (CSV injection). Every report writes a `Generate_report`
audit row.
- *Sales*: `Successful` payments per day, split online vs counter (which
  foreign key is set on the payment) and by method; Pending COD, Failed and
  Refunded are not sales.
- *Inventory turnover*: per medicine, units sold in the period divided by the
  sellable stock now. Units sold = order-related `stock_changes` (sales minus
  stock put back when an order was cancelled). No stock = no ratio.
- *Stock movement* and *Expiry*: the Inventory Manager's `InventoryReport`
  methods, reused (no copied SQL). The expiry window defaults to the
  `near_expiry_days` setting.
- *User activity*: `audit_log` counts per user (with logins and last action)
  and per module.
- *Delivery*: deliveries by status and by partner, success rate =
  Delivered / (Delivered + Failed), average time from `assigned_at` to
  `delivered_at`.

**Settings.** Only real settings, stored in `system_settings` (migration 013
added `updated_by` / `updated_at` and seeded the rows):
`near_expiry_days` (1-365), `prescription_valid_hours` (1-168) and
`min_shelf_life_days` (1-60, migration 017; the sellable rule reads it through
`InventoryBatch::minShelfLifeDays()`). The
Inventory Manager's Expiry Alerts, dashboard, batches page and expiry report
read `near_expiry_days` through `SystemSetting::nearExpiryDays()` (falls back
to the `NEAR_EXPIRY_DAYS` constant). `prescription_valid_hours` is stored now
and used by the Pharmacist in Step 5. Only changed values are saved, with one
audit row per change, in one transaction.

**My Profile.** Name, email, phone and password, with the same shared `User`
methods (`updateProfile`, `changePassword`) as the Inventory Manager. The
session name is updated after a save, so the sidebar and topbar change at once.

**Feedback & Complaints.** Customers create the rows (Step 4). The Admin
filters by type and status and can only "Mark resolved" (POST, locked row,
must still be Pending, audit logged). Nothing is deleted.

---

## 4. Where validation, security and CSRF live

| What | Where |
|---|---|
| Logged in + right role | `requireRole(Status::ROLE_ADMIN)` at the top of every action |
| Account still Active on every request | `Controller::requireAuth()` -> `requireActiveAccount()` -> `User::currentStatus()` |
| CSRF | `csrf_field()` in every form; `verifyCsrf()` first line of every POST action |
| Account input (lengths, email unique, password 8+, licence unique, vehicle) | `AdminAccountController::store()` / `checkContactDetails()` |
| "Cannot deactivate yourself / last Admin / partner with active deliveries", "role cannot change" | `AdminAccountController::deactivate()` / `update()` |
| "PO must still be Pending" | `AdminPurchaseOrder::decide()`, inside the transaction with `FOR UPDATE` |
| "Only Pending, Failed, Assigned or Accepted can be assigned", Active Delivery Partner only, order not closed | `AdminDelivery::assign()`, inside the transaction with `FOR UPDATE` |
| "Only a Ready_for_dispatch Delivery order without a row" | `AdminDelivery::createPending()`, with `FOR UPDATE` on the order |
| Filters (status, type, dates, ids) | Each `index()` keeps only values found in the `Status` lists; dates through `AdminBaseController::dateInput()` |
| Settings ranges (1-365, 1-168, 1-60, whole numbers) | `AdminSettingsController::update()` with `SystemSetting::RANGES` |
| Profile input (email format and unique, phone, lengths, current password) | `AdminProfileController::update()` / `changePassword()` |
| "Feedback must still be Pending" | `AdminFeedback::resolve()` with `FOR UPDATE` |
| SQL injection | PDO prepared statements with placeholders for every value |
| XSS | `e()` on every value printed in a view |
| CSV injection | `AdminReportController::csvCell()` |

---

## 5. Likely viva questions

1. **Why can the Admin not delete a user?**
   Other tables (orders, prescriptions, audit log) point at users with
   foreign keys. Deleting would break that history, so we deactivate
   (`status = Inactive`), which blocks login but keeps everything.

2. **How does deactivating an account stop the user logging in?**
   The login action checks `users.status` and refuses anything that is not
   `Active` with a message.

3. **Why does creating a pharmacist use a transaction?**
   Two rows are written (`users` and `pharmacist_profiles`). If the second
   insert fails (e.g. a duplicate licence number), `rollBack()` removes the
   first, so we never have a half-created account.

4. **Why can the Admin only create staff, not customers or admins?**
   Customers register themselves (SPEC). Not creating extra Admins keeps
   full control with a known account; staff roles are all the pharmacy needs.

5. **What stops the last Admin from being deactivated?**
   Before deactivating an Admin account, the controller counts the active
   Admins (`AdminAccount::countActiveAdmins()`); if this is the last one, it
   refuses. An Admin can also never deactivate their own account.

6. **What happens when you approve a purchase order?**
   In one transaction: lock the PO row, check it is still Pending, set
   Approved with your id and the time, notify the Inventory Manager who
   raised it, write the audit row, commit.

7. **Why is a rejection reason required?**
   The Inventory Manager needs to know what to fix. The controller refuses
   an empty reason, and it is saved in `purchase_orders.rejection_note` and
   in the notification.

8. **Why are Suppliers and Inventory read only for the Admin?**
   Separation of duties (SPEC section 2): the Inventory Manager owns stock
   and suppliers; the Admin oversees and approves. The Admin controllers for
   these screens have no POST actions at all.

9. **Can someone edit or delete an audit log entry?**
   No. There is no update or delete method in `AdminAuditLog` and no route
   for it. Rows are only inserted by `AuditLog::record()`.

10. **How do the filters keep working on page 2?**
    The filter form uses GET, so the filters are in the URL. The shared
    `partials/pagination.php` builds each page link from the current filters
    plus `page=N`.

11. **A user is already logged in when you deactivate them. What happens?**
    Their next click calls `requireRole()`, which calls `requireAuth()`. It
    reads the account's current status from the database (one query by
    primary key). It is not Active, so the session is destroyed and they are
    sent to the login page with "Your account is no longer active".

12. **Why does that check run on every request? Is it not slow?**
    The session is only created at login, so without it a deactivated user
    keeps working until they log out. The query reads one column by primary
    key, which uses the index and takes well under a millisecond.

13. **Walk me through assigning a delivery.**
    `AdminDelivery::assign()`: begin transaction, lock the delivery row with
    `FOR UPDATE`, refuse unless it is Pending or Failed, refuse if the order
    is Delivered / Cancelled / Rejected / Completed, check the partner is an
    Active Delivery_Partner, update the row (partner, assigned_by, Assigned,
    `assigned_at = NOW()`), insert the partner's notification, write the
    audit row, commit. Any error rolls everything back.

14. **Why did you make `delivery_agent_id` NULL-able (migration 014)?**
    The flow says a Pending delivery exists before anyone is assigned. With
    NOT NULL we would have to put a fake partner in the row. NULL honestly
    means "nobody yet"; the foreign key still checks every real value.

15. **Why can a Delivered or In_transit delivery not be re-assigned?**
    It is finished or already on the road with a partner. Pending and Failed
    need a partner. Assigned and Accepted can move because the parcel has not
    officially left, and otherwise a partner who never responds or whose account
    is deactivated would block the order forever. The model checks this inside
    the transaction, so even a hand-made POST is refused.

16. **How is "Sales today" worked out, and why only Successful payments?**
    `AdminReport::salesTotal()` sums `payments.amount` where
    `payment_status = Successful` and the payment date is today. A Pending
    COD payment is not money yet, and Failed or Refunded money was never
    kept. The Sales report uses the same rule, so the numbers match.

17. **Explain the inventory turnover formula.**
    Units sold in the period divided by the sellable stock now. Units sold
    comes from `stock_changes` rows that point at an order (sales minus stock
    put back on a cancellation). If stock is 0 we show "No stock" instead of
    dividing by zero. A high number means a fast-moving medicine.

18. **How does the PDF and CSV export work without a library?**
    PDF: the browser prints the page (`window.print()`); an `@media print`
    block hides the sidebar, topbar and buttons, so only the report prints
    and the user picks "Save as PDF". CSV: PHP's `fputcsv()` writes rows to
    `php://output` with `Content-Type: text/csv` and
    `Content-Disposition: attachment`, so the browser downloads a file.

19. **What is CSV injection and how do you stop it?**
    Excel runs a cell that starts with `=`, `+`, `-` or `@` as a formula,
    so a name like `=HYPERLINK(...)` could do harm. `csvCell()` puts an
    apostrophe in front of such text cells; real numbers are left alone.

20. **How does a setting change reach the Inventory Manager's screens?**
    The value is a row in `system_settings`. `SystemSetting::nearExpiryDays()`
    reads it (falling back to the constant if it is missing or out of range).
    The Inventory Manager base controller passes it to every view and the
    alert queries use it, so the next page load uses the new window. No code
    change is needed.

21. **Can the Admin approve or reject a prescription?**
    No. SPEC section 7 gives the Admin "view" only. `AdminPrescriptionController`
    has three GET actions (list, details, file) and no POST route, and
    `AdminPrescription` only runs SELECTs. Decisions stay with the
    Pharmacist, who is the licensed person.

22. **How does the Admin see the prescription image if it is outside
    `public/`?**
    The `<img>` points at `/admin/prescriptions/file?id=`. That action first
    runs `requireRole(Admin)`, loads the prescription by id, then calls the
    shared `PrescriptionFile::serve()`, which only sends a safe file name
    from `storage/prescriptions/`. A Customer still goes through their own
    route, which only finds prescriptions with their own `customer_id`.

23. **How does the prescription search find both names and ids?**
    One WHERE: customer name LIKE, family member name LIKE, OR
    `prescription_id = :qid`. "RX-12" or "#12" is turned into 12; text that
    is not a number becomes 0, which is never an id. The list and the count
    share the same WHERE, so the pages always match the rows.

24. **Why can a Delivery Partner with active deliveries not be deactivated?**
    Deactivating blocks login, so they could not finish or report those deliveries,
    and an In_transit delivery cannot be re-assigned. The order would be stuck
    with nobody able to move it.

25. **Which statuses count as active, and how does the Admin find them?**
    Assigned, Accepted and In_transit: a partner holds the parcel or the job.
    Pending and Failed have nobody working on them. The account page links to
    `/admin/deliveries?status=active&partner_id=<id>`, using the same list screen.

---

## NIC login change (Nov 2026, SPEC decision 34)

Full record: `docs/NIC_CHANGE_PLAN.md`.

**Login.** Every role logs in with the NIC (12 digits, or the old 9 digits +
V/X) and the password. Every failure shows only "Invalid NIC or password."

**Accounts** (`AdminAccountController`, `AdminAccount`):
- *Create staff:* NIC and mobile are required; email is optional. The NIC
  goes through `Nic::normalize()` and must not belong to anyone, so the old
  form of an existing NIC is caught. The password the Admin types is
  TEMPORARY: `must_change_password = 1`, so the new staff member must choose
  their own at the first login. The audit row holds the NIC masked.
- *Edit:* mobile (`Mobile::normalize()`, stored as 07XXXXXXXX) and an optional
  email; the NIC is shown read only.
- *Correct NIC* (`POST /admin/accounts/nic`): for any account except the
  Walk-in row. Refuses a blank, invalid, unchanged or taken NIC. Audit:
  "Corrected NIC of account #N from ********1234 to ********5678".
- *List:* a NIC column with the FULL NIC (the Admin needs it to spot typos);
  search by name, NIC (also the old form), email or phone; "-" for no email.
- The *Walk-in Customer* row (`is_walk_in = 1`) never appears: every list,
  search and count skips it, and every URL with its id is a 404
  (`AdminAccount::find()` skips it).

**SMS inbox (demo)** (`GET /admin/sms-inbox`, `AdminSmsController`): the newest
200 "SMS" messages (one-time codes for forgot password and for claiming a
counter record). No real SMS is sent; only the Admin can open it, because the
text holds live codes (documented limitation, SPEC section 9).

**Other screens:** wherever a customer appears (orders, counter sales,
prescriptions, deliveries, feedback, dashboard) the NIC is shown MASKED with
`masked_nic()`. The dashboard "Active users by role" and the user-activity
report do not count the Walk-in row.

**Profile:** NIC read only; a CHANGED mobile needs the current password; email
optional (shared rules in `User::saveOwnProfile()`).

**Viva questions**
- *Why does the Admin see full NICs but other screens show them masked?* The
  Admin must be able to read and correct a typo; nobody else needs the full
  number, so they see only the last 4 digits.
- *Why do new staff get a temporary password?* The Admin knows the password
  they typed. Forcing a change at the first login means only the staff member
  knows their real password.
- *Why can the Admin not open the Walk-in row?* It is not a person; changing
  it would break every anonymous counter sale. `find()` returns null for it,
  so every action on it is a 404.
