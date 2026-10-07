# Inventory Manager module – hand-off note

Read this before the viva. It explains what every screen does, where the
code is, and the few rules the whole module is built on.

Log in as `inventory@pharmasync.com` / `Demo@1234`.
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
is `Available`, it has not passed its expiry date, and it still has units.
This rule is written once, as `InventoryBatch::SELLABLE`, and every stock
number in the module (lists, alerts, dashboard, reports) pastes it into its
SQL. So two screens can never disagree about how much stock there is.
`InventoryBatch::refreshStatuses()` runs at the start of every stock page and
fixes statuses that time has made wrong (past expiry -> `Expired`,
0 units -> `Depleted`).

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
   (Available, not expired, quantity > 0). The condition is one constant,
   `InventoryBatch::SELLABLE`, used by every query.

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
