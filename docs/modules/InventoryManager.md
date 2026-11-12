# Inventory Manager module – hand-off note

Read this before the viva. It explains what every screen does, where the
code is, and the few rules the whole module is built on.

Log in with NIC `198410400004` (or `841040004V`) / `Demo@1234`.
Database tables and columns: `docs/SCHEMA.md`. What to build: `SPEC.md` 4.2.

---

## 1. How a request flows (MVC)

```
browser -> public/index.php -> app/core/Router.php (config/routes/inventoryManager.php)
        -> controller method   app/controllers/InventoryManager<Name>Controller.php
        -> model method        app/models/Inventory<Name>.php   (ALL the SQL)
        -> view                app/views/InventoryManager/<screen>/<page>.php (display only)
```

- Every IM controller extends **`InventoryManagerBaseController`**, which extends
  the shared `Controller`. The base class sets the view folder and adds the
  unread-notification count for the topbar bell to every page.
- Every action starts with `requireRole(Status::ROLE_INVENTORY_MANAGER)`.
- Every POST action starts with `verifyCsrf()`, and every form prints `csrf_field()`.

---

## 2. Screens

| Screen | Route(s) under `/InventoryManager` | Controller::method | Model(s) | Tables |
|---|---|---|---|---|
| Dashboard | GET `/dashboard` | Dashboard::index | InventoryMedicine, InventoryBatch, InventoryPurchaseOrder, InventoryStockRequest, InventoryStockMovement | medicines, stock_batches, purchase_orders, stock_requests, stock_changes |
| Medicines list | GET `/medicines` | Medicine::index | InventoryMedicine, InventoryBatch | medicines, medicine_categories, stock_batches |
| Add / edit medicine | GET `/medicines/create`, POST `/medicines`, GET `/medicines/{id}/edit`, POST `/medicines/{id}/update` | Medicine::create / store / edit / update | InventoryMedicine, AuditLog | medicines, audit_log |
| Deactivate / reactivate medicine | POST `/medicines/{id}/deactivate`, `/reactivate` | Medicine::deactivate / reactivate | InventoryMedicine, AuditLog | medicines, audit_log |
| Stock & Batches | GET `/batches` | Batch::index | InventoryBatch | stock_batches, medicines, suppliers |
| Add batch | GET `/batches/create`, POST `/batches` | Batch::create / store | InventoryBatch, InventorySupplier | stock_batches, stock_changes |
| Correct stock | GET/POST `/batches/{id}/adjust` | Batch::adjust / saveAdjustment | InventoryBatch | stock_batches, stock_changes |
| Suppliers | GET `/suppliers`, `/suppliers/create`, `/suppliers/{id}/edit`, POST `/suppliers`, `/{id}/update`, `/{id}/deactivate`, `/{id}/reactivate` | Supplier::* | InventorySupplier | suppliers, stock_batches |
| Supplier returns | GET `/supplier-returns`, `/supplier-returns/create`, POST `/supplier-returns` | SupplierReturn::index / create / store | InventorySupplierReturn | supplier_returns, stock_batches, stock_changes |
| Purchase orders | GET `/purchase-orders`, `/purchase-orders/create`, POST `/purchase-orders`, POST `/{id}/cancel` | PurchaseOrder::index / create / store / cancel | InventoryPurchaseOrder | purchase_orders, purchase_order_items |
| Receive a PO | GET/POST `/purchase-orders/{id}/receive` | PurchaseOrder::receiveForm / receive | InventoryPurchaseOrder | purchase_orders, stock_batches, stock_changes |
| Low stock alerts | GET `/low-stock` | Alert::lowStock | InventoryMedicine | medicines, stock_batches |
| Expiry alerts | GET `/expiry-alerts` | Alert::expiry | InventoryBatch | stock_batches, medicines |
| Stock requests | GET `/stock-requests`, POST `/stock-requests/{id}/resolve` | StockRequest::index / resolve | InventoryStockRequest | stock_requests, notifications |
| Stock movements | GET `/stock-movements` | StockMovement::index | InventoryStockMovement | stock_changes (read only) |
| Reports | GET `/reports`, `/reports/inventory`, `/reports/expiry`, `/reports/stock-movement` (+ `/csv` for each) | Report::* | InventoryReport | medicines, stock_batches, stock_changes, audit_log |
| Notifications | GET `/notifications`, POST `/notifications/{id}/read`, `/notifications/read-all` | Notification::* | InventoryNotification | notifications |
| Profile | GET/POST `/profile`, POST `/profile/password` | Profile::index / update / changePassword | User (shared) | users |

Every insert, update, status change and report generated also writes one
row to `audit_log` through `AuditLog::record()`.

---

## 3. The main flows in plain words

**Sellable stock (the one rule).** A batch counts as stock only if its status
is `Available`, it still has units, and at least N days are left before its
expiry date (N = the Admin setting `min_shelf_life_days`, default 7).
This rule is written once, as `InventoryBatch::sellableSql()`, and every stock
number in the module (lists, alerts, dashboard, reports) pastes it into its
SQL. So two screens can never disagree about how much stock there is.
`InventoryBatch::refreshStatuses()` runs at the start of every stock page and
fixes statuses that time has made wrong (past expiry -> `Expired`,
0 units -> `Depleted`). A batch inside the minimum shelf life stays `Available`:
it is not sellable, but it has not expired.

**Unsellable, action needed.** The top of Expiry Alerts lists batches with
units that are past expiry or have fewer than N days left. "Return to supplier"
opens the existing return form with the batch selected (`?batch_id=`). "Write
off" opens the existing stock correction form (`?type=Expired`), ready to remove
every unit, with a reason that matches the real date. No new write logic exists.
The 30-day warning table below it is unchanged. The dashboard shows Sellable
Units, Unsellable Units and Unsellable Batches; the inventory report and its CSV
have a separate Unsellable Stock column.

**Stock requests.** `InventoryStockRequest::resolve()` locks the request row and
refuses it if it is no longer Pending, or if the medicine has no sellable stock.
Otherwise, in one transaction, it marks the request Resolved and calls
`Notification::sendToCustomer()`: "<medicine> is back in stock. You can order
it now." A customer who switched order messages off gets no message.

**Receive stock (purchase order).** The Inventory Manager raises a PO
(`Pending`). The Admin approves or rejects it (Admin module). Only an
`Approved` PO shows a **Receive** button. The receive form asks, per item,
for batch number, dates, quantity received and selling price. Saving runs
ONE transaction: insert a `stock_batches` row per item, insert a
`stock_changes` row per item (`Purchase`, reference `Purchase_Order` + PO id),
and set the PO to `Received`. The PO row is locked (`SELECT ... FOR UPDATE`)
so it can never be received twice.

**Add a batch by hand.** Same idea without a PO: insert the batch and a
`stock_changes` row (`reference_type` NULL, reason "Manual stock entry") in
one transaction.

**Return to supplier.** Pick a batch with stock, a quantity (never more than
the batch holds) and a reason. ONE transaction: insert `supplier_returns`,
reduce the batch, insert a `stock_changes` row (`Return`, negative quantity,
reference `Supplier_Return`). Afterwards `refreshStatuses()` marks an emptied
batch `Depleted`.

**Correct stock.** The pencil on a batch adds or removes units with a
required reason. It writes a `stock_changes` row; the batch is never deleted.

**Soft delete.** Medicines and suppliers are never deleted, because batches,
orders and returns point at them (foreign keys). "Deactivate" sets the status
to `Inactive`: they disappear from dropdowns and sales but keep their
history. "Reactivate" sets them back to `Active`.

**The stock log is append-only.** `stock_changes` rows are only ever
inserted. No screen edits or deletes them, so the history of every unit is
always there.

**Transactions.** Anything that writes to more than one table is wrapped in
`beginTransaction()` ... `commit()`, with `rollBack()` in the `catch`. If any
step fails, nothing is saved, so stock and the stock log can never get out of
step.

**Stock requests.** A customer's "notify me" request is listed with the
current sellable stock. "Mark resolved" sets it `Resolved` and, in the same
transaction, inserts a "Back in stock" row into `notifications`.

**Reports.** Each report is an SQL query (`SUM`, `COUNT`, `GROUP BY`) shown
as an HTML table with a total row. "Print / Save as PDF" calls
`window.print()`; the `@media print` block in `report_view.css` hides the
sidebar, topbar and buttons. "Download CSV" calls the same model method and
writes rows with `fputcsv()` and `Content-Disposition: attachment` headers.
Text cells starting with `= + - @` get a leading `'` so Excel cannot run them
as formulas.

---

## 4. Where validation, security and CSRF live

| What | Where |
|---|---|
| Logged in + right role | `requireRole(Status::ROLE_INVENTORY_MANAGER)` at the top of every controller action |
| CSRF | `csrf_field()` in every form; `verifyCsrf()` first line of every POST action |
| Input checks (required, numbers, dates, lengths, "exists and Active") | in the controller, before the model is called (e.g. `readBatchForm()`, `checkRows()`, `checkReceiveLines()`) |
| Business rules that must hold even with two users at once (not more than the batch holds, PO still Approved) | in the model, inside the transaction, with `FOR UPDATE` row locks |
| SQL injection | every value goes in as a `:name` placeholder (PDO prepared statements, `EMULATE_PREPARES` off) |
| XSS | every value printed in a view goes through `e()` (`htmlspecialchars`) |
| Strict SQL mode | set on the connection in `app/core/Database.php`, so a bad value is an error, not silently changed |
| Status words | `app/core/Status.php` constants, never typed by hand |

---

## 5. Likely viva questions

1. **Why is there no "delete medicine" button?**
   Batches, orders and prescriptions point at a medicine with foreign keys.
   Deleting it would either fail or break history, so we set it `Inactive`
   instead (soft delete) and can reactivate it later.

2. **How do you calculate stock? There is no stock column on medicines.**
   Stock is the sum of `quantity` over the medicine's sellable batches
   (Available, quantity > 0, at least N days before expiry). The condition is
   one method, `InventoryBatch::sellableSql()`, used by every query.

3. **What happens if receiving a PO fails half-way?**
   It runs in one database transaction. Any error triggers `rollBack()`, so
   no batch, no stock log row and no status change is saved.

4. **How do you stop a PO being received twice?**
   The receive method locks the PO row with `SELECT ... FOR UPDATE` and checks
   the status is still `Approved` inside the transaction; then it sets
   `Received`. A second attempt sees `Received` and is refused.

5. **Why can the Inventory Manager not approve their own PO?**
   Separation of duties: the person who orders should not approve the
   spending. Approve/reject lives in the Admin module, and the IM controller
   has no route for it.

6. **What is FEFO and where is it?**
   First Expired, First Out: use the batch with the earliest expiry date
   first. Here it shows as lists ordered by expiry date; the Pharmacist
   module uses it when preparing orders.

7. **How is the stock movement history protected?**
   `stock_changes` is append-only. The module only inserts rows; there is no
   edit or delete route. Corrections are new rows with a reason.

8. **How do you prevent SQL injection and XSS?**
   PDO prepared statements with placeholders for every value, and `e()`
   (`htmlspecialchars`) on every value printed in a view.

9. **What does CSRF protection do here?**
   Each form carries a secret token from the session (`csrf_field()`). Every
   POST checks it (`verifyCsrf()`), so another website cannot submit a form
   (e.g. deactivate a medicine) on the user's behalf.

10. **How do the PDF and CSV exports work without a library?**
    PDF: the browser's print dialog (`window.print()`) with an `@media print`
    stylesheet that hides navigation. CSV: PHP's built-in `fputcsv()` writes
    to the response with `Content-Type: text/csv` and
    `Content-Disposition: attachment`, and risky cells are escaped.

11. **Why is the shelf-life setting read in one place?**
    `InventoryBatch::minShelfLifeDays()` is the only reader, so a bad or missing
    value falls back to 7 the same way everywhere, and every screen uses the
    same number. Nobody can forget a check or use a different limit.

12. **How is N put into the SQL safely?**
    `sellableSql()` joins the number into the text, but
    `minShelfLifeDays()` always returns a PHP `int`, checked against the 1-60
    range. No text from a user can reach the query this way.

13. **A batch has 3 days left. Why is its status not Expired?**
    Expired is a fact about the date, and the batch has not passed it. Too close
    to expiry is a selling rule. Keeping them separate means changing the setting
    never rewrites batch statuses, and returning to a lower value works at once.

14. **Why is the safety rule automatic but disposal manual?**
    Stopping a sale is safe and can be undone by changing the setting, so the
    system does it every time. Removing stock cannot be undone and has a cost: the
    Inventory Manager must decide between a supplier return and a write-off, and
    give a reason, which is kept in the stock log.

15. **Why do the two links open existing forms instead of new actions?**
    Those forms already validate the input, lock the batch, write `stock_changes`
    and write the audit row. A second way to change stock would be one more place
    for the rules to differ (SPEC section 6, rule 2).

16. **What counts as unsellable, and do the numbers add up?**
    Units in batches with quantity > 0 and fewer than N days left, including
    expired ones (`unsellableSql()`). The dashboard and report read the same
    condition, so they match the alerts list. They were checked against a manual
    SQL sum.

17. **Why lock the stock request row with FOR UPDATE?**
    Two clicks at the same moment could both read Pending and send two messages.
    With the lock the second waits, then sees Resolved and stops.

18. **Why refuse to resolve when there is no sellable stock?**
    The message says "You can order it now". Without sellable stock that would
    be false, because the catalog and cart would refuse the customer.

19. **Why are the status change and the notification in one transaction?**
    So they succeed or fail together: a customer is never told about a request
    that was not saved, and a Resolved request never lacks its message because
    of an error halfway.

---

## 6. NIC login change (Nov 2026, SPEC decision 34)

Full record: `docs/NIC_CHANGE_PLAN.md`.

- **Login** with the NIC (old or new form) and the password; every failure
  shows "Invalid NIC or password." A new Inventory Manager made by the Admin
  must change the temporary password first.
- **Profile** (`InventoryManagerProfileController::update()` -> shared
  `User::saveOwnProfile()`): NIC read only; a CHANGED mobile needs the current
  password; email optional.
- **Shared core owned here** (see the hand-off map in the plan): `Nic`,
  `Mobile`, `OtpCode`, `SmsOutbox`, `Controller::__construct()` (the forced
  password change), migrations 019-022 and `database/backfill_nic.php`.
- Inventory screens are unchanged. The stock-request "back in stock"
  notification still goes through `Notification::sendToCustomer()`;
  `sendToRole()` now skips the Walk-in row.
