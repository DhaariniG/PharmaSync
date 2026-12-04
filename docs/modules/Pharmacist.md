# Pharmacist module – hand-off note

> **Status:** complete on the database (Steps 5A and 5B): prescriptions,
> online orders with FEFO preparing, pickup handover, invoice, dashboard,
> notifications, profile, read-only medicines and the POS counter.
> Step 7B-3 added the read-only Sales Report (counter sales, print and
> CSV) and the read-only list of all Delivery Issues.

Read this before the viva. Log in with NIC `198210200002` (or `821020002V`) / `Demo@1234`.
Database tables and columns: `docs/SCHEMA.md`. What to build: `SPEC.md` 4.5
and decisions 18–24.

---

## 1. How a request flows (MVC)

```
browser -> public/index.php -> app/core/Router.php (config/routes/pharmacist.php)
        -> controller method   app/controllers/Pharmacist<Name>Controller.php
        -> model method        app/models/Pharmacist<Name>.php  (ALL the SQL)
        -> view                app/views/pharmacist/<screen>/<page>.php (display only)
```

- Every Pharmacist controller extends **`PharmacistBaseController`**, which
  adds the unread-notification count to every page (the bell in the top
  bar), like `InventoryManagerBaseController`.
- Every action starts with `requireRole(Status::ROLE_PHARMACIST)`; any
  other role gets 403, a guest is sent to login.
- Every POST calls `verifyCsrf()`; every form prints `csrf_field()`.
- Views escape every value with `e()`. Each screen has its own CSS file in
  `public/assets/css/Pharmacist/` (passed as `$page_css`); the top bar
  badge style is in the shared `Components/sidebar.css`.

---

## 2. Screens

| Screen | Route(s) under `/pharmacist` | Controller::method | Model(s) | Tables |
|---|---|---|---|---|
| Dashboard | GET `/dashboard` | PharmacistDashboard::index | PharmacistDashboard | prescriptions, online_orders, physical_orders, payments, medicines, stock_batches |
| Prescription queue | GET `/prescriptions?status=&q=&page=` | PharmacistPrescription::index | PharmacistPrescription | prescriptions, users, family_members |
| Prescription review | GET `/prescriptions/{id}`, file GET `/prescriptions/{id}/file` | show / file | PharmacistPrescription, PharmacistMedicine, `PrescriptionFile` | prescriptions, prescription_items, medicines, stock_batches, family_member_health_flags, drug_interactions |
| Prescription items / substitute | POST `/prescriptions/{id}/items`, `.../items/{item}/remove`, GET/POST `.../items/{item}/substitute`, POST `.../clear-substitute` | addItem / removeItem / substituteForm / setSubstitute / clearSubstitute | PharmacistPrescription | prescription_items, audit_log |
| Prescription decision | POST `/prescriptions/{id}/approve`, `/reject` | approve / reject | PharmacistPrescription, Notification, SystemSetting | prescriptions, prescription_items, notifications, audit_log |
| Online orders | GET `/orders?status=&method=&q=&page=` | PharmacistOrder::index | PharmacistOrder | online_orders, users, family_members, online_order_items |
| Order details / packing list | GET `/orders/{id}` | show | PharmacistOrder, PharmacistPrescription | online_orders, online_order_items, stock_batches, payments, deliveries, delivery_issues, prescriptions, prescription_items, family_member_health_flags, drug_interactions |
| Approve / reject order | POST `/orders/{id}/approve`, `/orders/{id}/reject` | approve / reject | PharmacistOrder, CustomerPrescription, Notification | online_orders, payments, notifications, audit_log |
| Start preparing (FEFO) | POST `/orders/{id}/prepare` | startPreparing | PharmacistOrder, Notification | online_orders, online_order_items, stock_batches, stock_changes, notifications, audit_log |
| Shortage: reduce / remove a line | POST `/orders/{id}/items/{item}/reduce`, `/remove` | reduceLine / removeLine | PharmacistOrder | online_order_items, online_orders, payments, notifications |
| Mark ready | POST `/orders/{id}/ready` | markReady | PharmacistOrder | online_orders, deliveries, prescriptions, notifications |
| Pickup handover | GET `/pickup?q=`, POST `/orders/{id}/handover` | pickup / handover | PharmacistOrder | online_orders, payments, notifications, audit_log |
| Invoice (printable) | GET `/orders/{id}/invoice` | invoice | PharmacistOrder | as order details |
| Medicine Availability (read only) | GET `/medicines?q=&category=&rx=&stock=&page=` | PharmacistMedicine::index | PharmacistMedicine | medicines, medicine_categories, stock_batches |
| Notifications | GET `/notifications`, POST `/notifications/{id}/read`, `/notifications/read-all` | PharmacistNotification::* | PharmacistNotification, PharmacistDashboard | notifications |
| Profile & Settings | GET `/settings`, POST `/settings/profile`, `/settings/password` | PharmacistSettings::* | User (shared), PharmacistProfile | users, pharmacist_profiles, audit_log |
| POS counter sale | GET `/sales`, POST `/sales`, GET `/sales/{id}/completed`, `/bill`, `/details`, `/edit`, POST `/update`, `/cancel` | PharmacistSale::* | PhysicalSale | physical_orders, physical_order_items, payments, stock_batches, stock_changes |
| History | GET `/history` | PharmacistHistory::index | PhysicalSale, PharmacistPrescription | physical_orders, prescriptions, online_orders, payments |
| Delivery Issues (read only) | GET `/delivery-issues?type=&date_from=&date_to=&page=` | PharmacistDeliveryIssue::index | PharmacistDeliveryIssue | delivery_issues, deliveries, online_orders, users |
| Sales Report (read only) | GET `/reports/sales?date_from=&date_to=`, GET `/reports/sales/csv` | PharmacistReport::sales / salesCsv | PharmacistReport, AuditLog | physical_orders, physical_order_items, payments, medicines, audit_log |

Shared pieces: `app/models/Notification.php` (`send`, `sendToRole`,
`sendToCustomer`; only INSERTs, so they run inside the caller's
transaction) and `app/core/PrescriptionFile.php` (safe file sending).

---

## 3. The main flows in plain words

### Prescriptions (5A)

**Queue.** Pending first (oldest first), then decided ones newest first.
Filter by status, search the customer's or the family member's name.

**Items.** `prescription_items` stores one line per prescribed medicine:
`medicine_id`, `prescribed_quantity` (packs), `prescribed_dosage`,
`instructions`, `fulfillment_status`, `substitute_medicine_id`,
`substitute_decision`. A line is `Available` if sellable stock covers it,
otherwise `Pending` until the decision.

**Substitute.** Active medicines with the same `generic_name`, in stock.
Choosing one sets `Substitute_approved` (decision 19, no customer step).

**Interactions.** Pairs from `drug_interactions` among the medicines that
will really be given. A warning never blocks by itself; to approve, change
the items or write an override justification (saved in the notes).

**Approve / Reject.** One transaction each, with the prescription row
locked. Approve: at least one item; final item statuses from live stock
(Available / Substitute_approved / Awaiting_restock);
`valid_until = NOW() + prescription_valid_hours`. Reject: reason required.
The customer is notified either way.

### Online orders (5B)

**Order flow (decision 24).** `Pending_review` -> `Approved` (or
`Rejected`) -> `Preparing` -> `Ready_for_pickup` / `Ready_for_dispatch` ->
pickup: `Completed` at handover; delivery: the Delivery Partner (Step 6).

**Approve.** Only from `Pending_review`. Every medicine must still be
Active; for prescription lines the prescription must still be Approved and
list the medicine (or its substitute) in at least the ordered quantity.

**Reject.** From `Pending_review` or `Approved` (before any stock moves),
with a required reason (saved in the order notes, shown to the customer).
The pending cash payment becomes Failed. A rejected order no longer "uses"
its prescription.

**FEFO in plain words.** FEFO = First Expiry, First Out: always give the
batch that expires soonest, so stock is not wasted. Example: Ibuprofen has
batch IBU-2025-07 (30 left, expires 26 Oct 2026) and IBU-2026-01 (180
left, expires 1 Jun 2027). An order for 40:
1. read the sellable batches, earliest expiry first, and lock them;
2. take 30 from IBU-2025-07 -> 0 left, status Depleted;
3. take the other 10 from IBU-2026-01 -> 170 left;
4. the order line becomes two rows: 30 from IBU-2025-07 and 10 from
   IBU-2026-01 (same unit price, each with its subtotal);
5. two `stock_changes` rows: -30 and -10 (`Sale`, `Online_Order`, the
   order id).
Expired, near-expiry or depleted batches (like the expired Metformin batch)
are never read, because the query uses `InventoryBatch::sellableSql()`. The
locking and taking code is shared with the POS: `InventoryBatch::lockSellableBatches()`
and `takeFefo()`.

**Shortage.** If any medicine has less sellable stock than ordered, the
transaction is rolled back (nothing changes) and the page lists what is
short. If only the minimum shelf life caused it, the message is instead "Some
stock is too close to expiry to sell (less than N days left)." The
pharmacist then "Reduce quantity to N" or "Remove item"; the
order's subtotal, tax, total and the pending payment amount are
recomputed and the customer is told. If the order was already paid online, the
same transaction also appends "Refund due: LKR <amount>, to be returned manually"
to `payments.notes`, tells the customer and writes an audit row. The payment
stays Successful and no money moves. The last line cannot be removed: the
order is rejected instead. Then "Start preparing" again.

**Packing list.** From Preparing onwards, the details page shows each row with
its batch number and expiry date: exactly what to pick from the shelf. A split
line shows as separate rows, one per batch.

**Mark ready.** Pickup -> `Ready_for_pickup`. Delivery ->
`Ready_for_dispatch` and a `deliveries` row (`Pending`, contact number
from the customer, partner NULL) which the Admin assigns on Deliveries >
Assign; every Active Admin is notified. If the order used a prescription,
it becomes `Prepared`.

**Handover.** Only a `Ready_for_pickup` pickup order. The order becomes
`Completed` (`updated_at` = the time). A Cash, Pending payment becomes
`Successful` with the amount, `collected_by` = the pharmacist and
`collected_at` = now. A payment already `Successful` (paid online) is not
touched: the screen says "Paid online, nothing to collect" and the audit row
says "Order handed over (paid online)". If someone else collects it, their name
is added to `online_orders.notes` ("Collected by: ...").
Before the code is checked, the packed batches are re-checked exactly as at
a delivery dispatch (`InventoryBatch::requireDispatchStock($id, 'Handover')`):
still within the minimum shelf life and matching the stock ledger. If not,
handover is refused and no code attempt is used.

**Return packed medicines (migration 029).** For `Preparing`,
`Ready_for_pickup` or `Ready_for_dispatch` (not when the parcel is In
transit), with a required reason:
- **Return medicines and re-pick** (`repick()`): the allocation is released
  (`InventoryBatch::releaseOrderAllocation()`: a `Return` row per line for the
  order, stock back on the batch, or written off with an `Adjustment` row when
  "damaged" is ticked), the collection code is cleared, an unstarted delivery
  goes back to `Pending` without a partner, a `Prepared` prescription goes
  back to `Approved`, and the order is `Approved`: press Start preparing again.
- **Cancel order** (`cancelPacked()`): the same release, then `Cancelled`; an
  unstarted delivery becomes `Cancelled` (kept in the partner's history) and
  the payment is settled by `PaymentIssue::settleCancelledOrder()` (Pending ->
  Failed; paid online -> Refunded + a Refund_due issue for the Admin).

**POS counter sale.** The pharmacist chooses medicines; the server chooses the
batches, earliest expiry first, with the same FEFO code as online preparing, so
one sale line can become several item rows. A prescription medicine needs "I have
seen the prescription" ticked; the server checks it and saves "Prescription seen:
<names>." in `physical_orders.notes`, shown on the bill and in the sale details.
Editing a sale can raise a quantity only on a batch that is still sellable.
The payment records `collected_by` (the pharmacist) and `collected_at` (now);
editing or cancelling the sale leaves them unchanged.

**Medicine picker.** The review page prints every Active medicine as JSON once
(`PharmacistMedicine::pickerList()`), and `public/assets/js/medicine-picker.js`
filters it in the browser with no extra requests. The visible field is only for
people; the form sends the hidden `medicine_id`. Alternative Review uses the same
script, loaded only with the allowed substitutes.

**Invoice.** A page of its own with `invoice.css`; the button calls
`window.print()`, and the `@media print` block hides the buttons, so the
print dialog can save a PDF. No library.

**Dashboard and notifications.** Every number is a COUNT/SUM query in
`PharmacistDashboard`; each card links to the list that shows the same
rows. Notifications are the pharmacist's own rows; the bell shows the
unread count on every page.

---

## 4. Transactions and locks (where and why)

| Action | Transaction | Lock |
|---|---|---|
| Prescription approve / reject | `PharmacistPrescription::approve()` / `reject()` | the prescription row `FOR UPDATE` |
| Order approve / reject | `PharmacistOrder::approve()` / `reject()` | the order row `FOR UPDATE` (`lockOrder()`) |
| Start preparing | `PharmacistOrder::startPreparing()` | the order row, then every sellable batch of each medicine `FOR UPDATE` |
| Reduce / remove line | `reduceLine()` / `removeLine()` | the order row |
| Mark ready | `markReady()` | the order row |
| Handover | `handover()` | the order row, then the packed lines and batches |
| Re-pick / cancel packed | `repick()` / `cancelPacked()` | the order row, then the packed lines and batches |
| POS sale | `PhysicalSale::createSale()` | every sellable batch of each medicine `FOR UPDATE` |
| POS edit / cancel | `PhysicalSale::updateQuantities()` / `cancelSale()` | the sale row, then its payment and item rows `FOR UPDATE` (029 fix: a double cancel used to return stock twice) |

**Why two "Start preparing" clicks can never take stock twice.** Both
requests begin a transaction and ask for the order row `FOR UPDATE`. MySQL
gives the lock to the first; the second WAITS. The first allocates stock,
sets the order to `Preparing` and commits, which releases the lock. Only
then does the second read the order: it now sees `Preparing`, not
`Approved`, and is refused. The batches are also locked, so a POS sale or
another order cannot take the same units between "check" and "take".
(Tested with two separate sessions sending the request at the same moment:
one succeeded, the other was refused, one set of stock rows.)

---

## 5. Where validation, security and CSRF live

| What | Where |
|---|---|
| Role check | first line of every action: `requireRole(Status::ROLE_PHARMACIST)` |
| CSRF | `verifyCsrf()` in every POST; `csrf_field()` in every form |
| Status rules (which step from which status) | inside each `PharmacistOrder` / `PharmacistPrescription` method, after the lock |
| Reject reason required | `PharmacistOrderController::reject()`, `PharmacistPrescriptionController::reject()` |
| Rx coverage at order approval | `PharmacistOrder::approve()` + `CustomerPrescription::allowedQuantities()` |
| Shortage / FEFO | `PharmacistOrder::startPreparing()` |
| Reduce quantity range, last-line rule | `PharmacistOrder::reduceLine()` / `removeLine()` |
| Notifications only for the owner | `PharmacistNotification` (`user_id = :user`) |
| Profile input | `PharmacistSettingsController::update()` / `changePassword()` |
| Safe file sending | `PrescriptionFile::serve()` |

---

## 6. Likely viva questions

1. **Why can the pharmacist pick a substitute without asking the
   customer?** Decision 19: a clinical decision, limited to the same
   generic name. The customer is told in the approval notification.
2. **How do you find substitutes?** Active medicines with the same
   `generic_name`, a different id, and sellable stock > 0.
3. **How does the interaction check work?** We collect the medicines that
   will be given, then select from `drug_interactions` where both ids are in
   that list; each pair is stored once, so either order is found.
4. **Why doesn't an interaction block approval?** Some combinations are
   fine for a monitored patient; the pharmacist must change the items or
   write a justification, which is kept in the notes.
5. **How is valid_until calculated?** `NOW() + INTERVAL <hours> HOUR`, the
   hours from `system_settings` (`prescription_valid_hours`).
6. **Why a transaction for approving a prescription?** The status, every
   item's final status and the notification must all be saved or none.
7. **What stops a second approval?** The status check after the lock: only
   Pending passes.
8. **How does the image stay private?** It is outside `public/`; the route
   checks the role first, then `PrescriptionFile::serve()` sends it.
9. **How does checkout respect the prescription?** Each Rx line must be on
   it (or its substitute) and within the prescribed quantity.
10. **Why is the Medicines screen read only?** Medicines and batches belong
    to the Inventory Manager (SPEC decision 2).
11. **What is FEFO and why use it?** First Expiry, First Out: give the batch
    that expires soonest, so older stock is used before it expires.
12. **Walk me through FEFO for 40 Ibuprofen with batches of 30 and 180.**
    30 from the earlier batch (now 0, Depleted), 10 from the next; the line
    becomes two rows; two `stock_changes` rows (-30, -10).
13. **Why split one order line into several rows?** Each row must name the
    batch it came from (traceability, recalls, expiry on the invoice).
14. **Why is stock taken at Preparing and not at checkout?** The order may
    still be rejected or cancelled; taking stock only when the pharmacist
    starts packing means nothing has to be put back (SPEC rule 6.2).
15. **What happens if there is not enough stock?** The transaction rolls
    back, nothing changes, and the page shows each short line; the
    pharmacist reduces or removes it and tries again.
16. **Why not just ship fewer packs automatically?** Decision 24: the
    customer must be told and pay for what they get, so the pharmacist
    changes the line on purpose and the total is recomputed.
17. **How do you stop two pharmacists preparing the same order at once?**
    `SELECT ... FOR UPDATE` on the order row: the second waits, then sees
    Preparing and is refused (section 4).
18. **Why lock the batches too?** So a POS sale or another order cannot use
    the same units between our check and our update.
19. **Why can't a Preparing order be rejected or cancelled?** Stock has
    already been taken from batches; undoing it would need a stock
    correction by the Inventory Manager.
20. **What does Mark ready do for a delivery order?** Ready_for_dispatch
    plus a Pending `deliveries` row (partner NULL) for the Admin to assign.
21. **What happens to the payment at pickup?** Cash Pending -> Successful,
    with the amount, `collected_by` (the pharmacist) and `collected_at`. A
    payment already Successful (paid online) is left alone.
22. **Where is the representative's name stored?** In
    `online_orders.notes` ("Collected by: ..."), because the table has no
    separate column for it.
23. **How does the bell show the unread count on every page?**
    `PharmacistBaseController::render()` adds it before every view; the top
    bar prints it.
24. **How do the dashboard numbers stay correct?** They are COUNT/SUM
    queries run on each page load, and each card links to a list filtered
    the same way, so the numbers can be checked.
25. **How does the pharmacist change their profile safely?** Through the
    shared `User::saveOwnProfile()` (since the NIC change: NIC read only,
    a changed mobile needs the current password, email optional but unique
    if given) and `User::changePassword()` (current password checked with
    `password_verify`, new one stored with `password_hash`); the licence
    number is read only.
26. **Why does preparing need a Successful payment but approving does
    not?** Approving only checks the order (medicines, prescription); it
    moves no stock, so the customer can still pay, or cancel, afterwards.
    Preparing takes stock out of the batches (FEFO), which cannot simply be
    undone. So for an online (PayHere) order `startPreparing()` checks,
    inside its transaction after locking the order row, that the payment
    is Successful; otherwise it refuses and nothing changes. Cash orders
    are paid at the door or the counter, so they are not blocked.
27. **Which counter sales does the Sales Report count?** Only sales whose
    `payments` row is Successful, by `physical_orders.sale_date`. A sale
    cancelled or refunded at the POS has its payment set to Refunded
    (`PhysicalSale::cancelSale()`), so it is left out of the totals and the
    top medicines and shown on its own "Cancelled / refunded" line.
28. **What happens with a wrong date range on the Sales Report?** The
    controller checks both dates with the shared `isDate()` and that the
    start is not after the end. If not, the page shows the message and no
    numbers, and the CSV link sends the user back with the same message;
    no query runs with bad dates.
29. **Why can the Pharmacist only view delivery issues, not fix them?**
    SPEC decision 5: the Admin assigns and re-assigns deliveries. The
    Delivery Partner reports the issue (the delivery becomes Failed); the
    Pharmacist's list joins `delivery_issues` to `deliveries`,
    `online_orders` and `users`, newest first, and each row links to the
    order details. There is no POST route for it.
30. **Why does handover read the payment instead of always updating it?**
    An online payment is already Successful and has PayHere's reference and paid
    time. Treating it as cash would record money the pharmacist never took. So the
    payment is read after the order lock, and only a Cash, Pending one changes.
31. **Where does the "pay in cash" text come from now?** The ready message and the pharmacist's buttons
    use one check, `PharmacistOrder::collectsCash()`: method Cash and not
    yet Successful. The customer's order page uses the same condition in
    `CustomerOrder::paymentMethodLabel()`, and paymentLabel() words an unpaid order by its method.
32. **Why does the audit row name the payment type?** Cash must be accounted for
    at the counter, and online money is not. "cash collected" and "Order handed
    over (paid online)" let an Admin reconcile the drawer from the log.
33. **Why can the pharmacist no longer choose a batch at the POS?** Choosing lets
    a later batch be sold while an earlier one expires on the shelf. The medicine
    is chosen by a person; the batch follows a rule.
34. **How do online preparing and the POS share FEFO?**
    `InventoryBatch::lockSellableBatches()` reads and locks the batches, and
    `takeFefo()` takes the units and writes `stock_changes`. Each caller then
    writes its own order rows. A fix in one place reaches both.
35. **Why is the prescription tick checked on the server?** The `required`
    attribute lives in the browser and a hand-made request can skip it. The model
    reads `requires_prescription` from the database, so it decides for itself.
36. **Why show the batch per row and not per medicine?** Each row is what really
    left the shelf. The pharmacist needs it to pick the right boxes, and in a
    recall it shows who received which batch.
37. **Why are the rows separate when one medicine splits?** A row can hold only one
    `batch_id` and one expiry date, so 30 + 10 from two batches must be two rows.
38. **Why does the customer see one line but the pharmacist two?** The customer
    only cares about the medicine and total, so `CustomerOrder::items()` adds the
    rows up. The pharmacist's packing list needs the batches.
39. **Why does the picker send a hidden id and not the name?** Names can change
    or look alike; the id points at exactly one medicine. Changing the text empties
    the id, so a half-typed word can never be sent as a choice.
40. **Why is the server still checking when the JavaScript already stops a bad
    form?** JavaScript can be turned off or skipped. The controller refuses a
    missing id and `addItem()` refuses anything not Active, whatever the browser did.
41. **How is the medicine list printed safely into the page?** `json_encode()`
    with `JSON_HEX_TAG`, `JSON_HEX_AMP`, `JSON_HEX_APOS` and `JSON_HEX_QUOT`, so a
    name containing `</script>` cannot close the tag. The script then uses
    `textContent`, never `innerHTML`, to show names.
42. **Why record collected_at on a POS sale?** `collected_by` said who took the
    money but not when. Every other collected payment has both, so the Admin order
    screens and any cash reconciliation read a POS sale the same way.
43. **Why does collected_at stay the same when a sale is edited or cancelled?** It
    records a past event: the money was taken at that moment. A later refund is
    shown by the payment status becoming Refunded, not by rewriting that time.
44. **How is the refund amount worked out?** Old order total minus new order total,
    both read inside the transaction. That covers the medicine price and the 2% tax
    on the removed quantity, because the customer paid both. For 2 packs at
    Rs. 10.00 that is 20.40, not 20.00.
45. **Why not change the payment status to Refunded?** Only part of the payment is
    going back, and no money has moved yet. Successful stays true, and the note
    says what a person still has to return. The notes column is 255 characters
    and MySQL here would silently cut longer text, so a reduction that would
    overflow it is refused and rolled back rather than losing a refund.

---

## 7. NIC login change (Nov 2026, SPEC decision 34)

Full record: `docs/NIC_CHANGE_PLAN.md`.

**Counter sale (POS) customer** (`PharmacistSaleController`, `PhysicalSale`):
- An OPTIONAL "Customer NIC" field and a **"Check NIC"** button. The button
  posts the same form to `/pharmacist/sales/check-nic`, which only keeps what
  was typed and shows the screen again with the result; the medicine lines
  are rebuilt by the page's script. Every refused sale keeps the lines the
  same way.
- NIC blank -> the sale is linked to the **Walk-in Customer** row (found by
  `is_walk_in = 1`, never by its id).
- NIC found (an Active customer) -> the name and the MASKED mobile are shown;
  tick "I have checked the customer's NIC" to link the sale.
- NIC not found -> create a record (name, mobile, tick): a Customer row with
  no password (cannot log in), audited with the masked NIC.
- NIC invalid, staff or inactive -> a message; clearing the NIC always sells
  as Walk-in. The NIC is never forced.
- `store()` checks everything again; the screen only helps.
- **Give online access in the same step** (follow-up 6B): for a new NIC or a
  record WITHOUT a password the result box shows an unticked "Give online
  access (temporary password)"; for a record that already has an account it
  says "Already has online access" and shows no checkbox. On Complete Sale,
  `saleCustomer()` decides if this record may get access (never the Walk-in
  row, never an existing account; staff and inactive NICs are refused
  before), and only AFTER `createSale()` succeeds does `store()` call
  `PharmacistCustomer::upgrade()`, the same method the Customers page uses
  (it makes the password, repeats every rule in its WHERE, and writes the
  audit row without the password). The password goes to the completed page
  through the session ONCE (`sale_temp_password`, removed when shown), in a
  box outside `.receipt-card`, so it is never printed and a reload shows
  nothing.

**Counter prescriptions** (decision C5): a sale with ANY prescription-only
item needs the existing "I have seen the prescription" tick AND the patient
name, doctor name and prescription date (not in the future), saved in
`counter_prescriptions` in the SAME transaction and shown on the bill. The
edit screen changes quantities only, so the row cannot go out of step;
cancelling keeps it. Stock, FEFO and payment code are unchanged.

**Customers page** (`/pharmacist/customers`, `PharmacistCustomerController`,
`PharmacistCustomer`): search by name, NIC or mobile (NICs masked); create a
record (tick "I have checked the customer's NIC"); edit name and mobile ONLY
for a record without a password; **give online access**: a random 12-character
temporary password (`random_int`) shown ONCE, `must_change_password = 1`, tick
"I have checked the physical NIC", audited without the password
(`PharmacistCustomer::upgrade()`, shared with the counter sale). Staff and
the Walk-in row never appear; their ids are a 404.

**Lists:** history, orders, prescriptions, pickup, invoice and delivery issues
show the customer's NIC masked (`masked_nic()`).

**Viva questions**
- *Why are record and account separate, and why can the pharmacist do both
  in one step?* A record is what the pharmacy needs to link sales to a
  person; it needs no password and can never log in, so making one is safe
  even for a customer who never wants the website. An account adds a
  password, which only the customer should finally know. Many customers ask
  for online access while they are standing at the counter with their NIC,
  so the sale form offers it in the same step: the NIC is checked once, the
  record is made or found, and the same `upgrade()` method as the Customers
  page gives a temporary password that must be changed at the first login.
  It runs only after the sale is saved, so a refused sale never issues one.
- *Why is the NIC asked for but never forced at the counter?* Many customers
  do not carry it or do not want to give it; the sale must never be blocked.
  Without a NIC the sale belongs to the Walk-in row.
- *Why a "Check NIC" button that re-renders the page instead of AJAX?* It is
  the smallest change to the existing screen and needs no extra JavaScript;
  the same "keep the form" path also protects the lines when a sale is
  refused.
- *Why store the counter prescription details in their own table?* The online
  `prescriptions` table drives the pharmacist's queue and reports; a counter
  prescription must not appear there.
