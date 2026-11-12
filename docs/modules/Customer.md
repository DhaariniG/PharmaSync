# Customer module – hand-off note

> **Status:** complete on the database (Steps 4A, 4B, 4C, 7A). No session
> sample data is left. Payment: cash (on delivery / at pickup) or online
> with PayHere sandbox (Step 7A, section 6 below).

Read this before the viva. Log in with NIC `198110100001` (or `811010001V`) / `Demo@1234`.
Database tables and columns: `docs/SCHEMA.md`. What to build: `SPEC.md` 4.4.

---

## 1. How a request flows (MVC)

```
browser -> public/index.php -> app/core/Router.php (config/routes/customer.php)
        -> controller method   app/controllers/Customer<Name>Controller.php
        -> model method        app/models/Customer<Name>.php   (ALL the SQL)
        -> view                app/views/customer/<screen>/<page>.php (display only)
```

- Shop pages (home, catalog, search, product, alternates) start with
  `allowGuest()` (trait `CustomerGuestAccess`): guests may browse, staff are
  sent to their own dashboard.
- Everything else starts with `requireRole(Status::ROLE_CUSTOMER)`.
- Every POST starts with `verifyCsrf()`, and every form prints `csrf_field()`.
- Views escape every value with `e()`.

---

## 2. Screens

| Screen | Route(s) under `/customer` | Controller::method | Model(s) | Tables |
|---|---|---|---|---|
| Home (landing) | GET `/home` (and `/` for guests) | CustomerHome::index | CustomerMedicine, CustomerCart | medicines, medicine_categories, stock_batches, online_orders, online_order_items, physical_orders, physical_order_items, payments, carts, cart_items |
| Catalog | GET `/catalog?q=&category=&type=&in_stock=&sort=&page=` | CustomerCatalog::index | CustomerMedicine | medicines, medicine_categories, stock_batches |
| Search results | GET `/search?q=` (same filters) | CustomerCatalog::search | CustomerMedicine | same as catalog |
| Alternates | GET `/alternate/{id}` | CustomerCatalog::alternate | CustomerMedicine | medicines, stock_batches |
| Product | GET `/product/{id}` | CustomerProduct::show | CustomerMedicine, CustomerStockRequest | medicines, medicine_categories, stock_batches, stock_requests |
| Notify me | POST `/stock-request` | CustomerStockRequest::store | CustomerStockRequest | stock_requests |
| Cart | GET `/cart` | CustomerCart::index | CustomerCart | carts, cart_items, medicines, stock_batches |
| Add to cart | POST `/cart/add`, GET `/cart/resume` (after a guest logs in) | CustomerCart::add / resume | CustomerCart | carts, cart_items |
| Change / remove / clear | POST `/cart/update`, `/cart/remove`, `/cart/clear` | CustomerCart::update / remove / clear | CustomerCart | cart_items |
| Header cart count + search suggestions | every page (`partials/header.php`) | – | CustomerCart, CustomerMedicine | cart_items, medicines |
| Dashboard | GET `/dashboard` | CustomerDashboard::index | CustomerOrder, CustomerPrescription, CustomerMedicine | online_orders, prescriptions, medicines |
| My prescriptions | GET `/prescriptions?page=` | CustomerPrescription::index | CustomerPrescription | prescriptions, family_members |
| Upload prescription | GET/POST `/prescription/upload` | CustomerPrescription::uploadForm / upload | CustomerPrescription, CustomerFamilyMember, CustomerNotification, AuditLog | prescriptions, family_members, notifications, audit_log |
| Prescription detail | GET `/prescription/status/{id}` | CustomerPrescription::show | CustomerPrescription | prescriptions, prescription_items, medicines, online_orders |
| Prescription file | GET `/prescription/file/{id}` | CustomerPrescription::file | CustomerPrescription | prescriptions (+ file in storage/prescriptions/) |
| Order these medicines | POST `/prescription/order/{id}` | CustomerPrescription::orderItems | CustomerPrescription, CustomerCart, CustomerMedicine | prescriptions, prescription_items, online_orders, carts, cart_items, medicines, stock_batches |
| Checkout | GET `/checkout`, POST `/checkout/place-order`, POST `/checkout/add-address` | CustomerCheckout::index / placeOrder / addAddress | CustomerCart, CustomerOrder, CustomerPrescription, CustomerFamilyMember, CustomerAddress, CustomerNotification, AuditLog | carts, cart_items, online_orders, online_order_items, payments, prescriptions, addresses, notifications |
| Confirmation | GET `/order/confirmation/{id}` | CustomerOrder::confirmation | CustomerOrder | online_orders, online_order_items |
| My orders | GET `/orders?status=&page=` | CustomerOrder::index | CustomerOrder | online_orders, payments, family_members |
| Order detail | GET `/orders/{id}` | CustomerOrder::show | CustomerOrder | online_orders, online_order_items, payments, deliveries, users, prescriptions |
| Receipt | GET `/orders/receipt/{id}` | CustomerOrder::receipt | CustomerOrder | same as order detail |
| Cancel / confirm receipt / reorder | POST `/orders/cancel/{id}`, `/orders/confirm-receipt/{id}`, `/orders/reorder/{id}` | CustomerOrder::cancel / confirmReceipt / reorder | CustomerOrder, CustomerCart, CustomerNotification, AuditLog | online_orders, payments, cart_items, notifications, audit_log |
| PayHere (online payment) | GET `/payhere/pay/{id}`, `/payhere/return/{id}`, `/payhere/cancel/{id}`, POST `/payhere/notify` (no login) | CustomerPayment::pay / returned / cancelled / notify | CustomerPayment, CustomerOrder, `PayHere` (core), Notification, AuditLog | payments, online_orders, users, addresses, notifications, audit_log |
| Notifications | GET `/notifications?page=`, POST `/notifications/read/{id}`, `/notifications/read-all` | CustomerNotification::index / markRead / markAllRead | CustomerNotification | notifications |
| Header bell | every page (`partials/header.php`) | – | CustomerNotification | notifications |
| Feedback & complaints | GET/POST `/feedback` | CustomerFeedback::index / store | CustomerFeedback, AuditLog | feedback, online_orders, audit_log |
| Profile | GET `/profile`, POST `/profile/update`, `/profile/password` | CustomerProfile::show / update / changePassword | User (shared), CustomerSettings, CustomerFamilyMember, CustomerAddress, AuditLog | users, customer_settings, family_members, addresses |
| Family members | GET `/profile/member/{id}`, POST `/profile/add-member`, `/update-member/{id}`, `/delete-member/{id}`, flags | CustomerProfile::* | CustomerFamilyMember | family_members, family_member_health_flags, online_orders, prescriptions |
| Addresses | POST `/profile/add-address`, `/update-address/{id}`, `/delete-address/{id}`, `/default-address/{id}` | CustomerProfile::* | CustomerAddress | addresses |
| Settings | GET `/settings`, POST `/settings/notifications` | CustomerSettings::index / saveNotifications | CustomerSettings | customer_settings |

Model names: every Customer-only model starts with `Customer` (the
autoloader is flat). `User` and `AuditLog` are shared and keep their names.

New files in 4A: `app/models/CustomerCart.php` (replaces the session
`Cart`), `app/models/CustomerStockRequest.php`,
`app/controllers/CustomerStockRequestController.php`,
`app/views/customer/partials/pagination.php`,
`public/assets/js/search-suggest.js`.

New files in 4B: `app/models/CustomerOrder.php` and
`app/models/CustomerPrescription.php` (replace the session `Order` and
`Prescription`; `DeliverySlot` is gone), `views/customer/order/receipt.php`
+ `public/assets/css/Customer/receipt.css`, `views/customer/prescription/index.php`,
`partials/simple-pager.php`, `partials/order-progress.php`,
`database/015_prescription_customer_notes.sql`.

---

New files in 4C: `app/models/CustomerNotification.php` (replaces the
session `Notification`), `app/models/CustomerFeedback.php`,
`app/controllers/CustomerFeedbackController.php`,
`app/views/customer/feedback/index.php`. Renamed: `Address` ->
`CustomerAddress`, `FamilyMember` -> `CustomerFamilyMember`; the unused
`Customer` model was deleted.

---

## 3. The main flows in plain words

### Step 4C: notifications, feedback, profile, settings

**Notifications.** Rows in `notifications`, always read and changed with
`user_id = :user` (the session id), so changing the id in a "Mark read"
form gives a 404 for someone else's row. `Notification::sendToCustomer()`
writes one row and is called INSIDE the transaction of the action:
order placed ("Order ORD-... received"), order cancelled, prescription
uploaded ("Prescription received, waiting for review"). The Inventory
Manager writes "Back in stock" when resolving a stock request. The bell
in the header shows `unreadCount()` from the database.

**Settings switches.** `customer_settings.notify_orders` and
`notify_prescriptions`. If a switch is off, `sendToCustomer()` does not write that
kind of message. (`notify_refills` / `notify_offers` stay in the table but
are not shown: there are no refill reminders and promotions were removed.)

**Feedback.** Type (Feedback / Complaint, from `Status::FEEDBACK_TYPES`),
optional order, message (required, max 5000 characters; the column is
TEXT = 65,535 bytes, so even 4-byte characters fit). The order must be one
of the customer's own: `CustomerFeedback::create()` checks
`order_id AND customer_id` and refuses otherwise. Saved as Pending; the
Admin's Feedback screen marks it Resolved.

**Profile.** Name, email, phone go to `users` through the shared
`User::updateProfile()` after the same checks the Admin and Inventory
Manager pages use (valid email, not used by another account, phone
pattern, column lengths). The session name is updated so the header
changes at once. Password: `User::changePassword()` checks the current
password with `password_verify()` and stores `password_hash()`; we then
record the date in `customer_settings.password_changed_at` and call
`session_regenerate_id(true)`.

**Removing a family member.** `family_members` has no status column, and
the foreign keys from `online_orders` and `prescriptions` are ON DELETE
SET NULL. Deleting a member with history would silently turn those
records into "for the account holder". So `historyCount()` counts their
orders and prescriptions and the removal is refused with the numbers in
the message. A member with no history can be removed.

**Removing an address.** Orders keep a TEXT copy of the address in
`online_orders.delivery_address` (there is no address id on an order), so
removing an address never changes an order. No check is needed.

### Step 4B: prescriptions, checkout and orders

**Ownership.** Every CustomerOrder / CustomerPrescription method takes the
logged-in customer's id (`Session::id()`) and has `customer_id = :customer`
in its WHERE. An id typed into the URL by another customer simply finds
nothing, and the page is a 404. Family members and addresses are checked
the same way (`CustomerFamilyMember::find($customerId, $id)`, `CustomerAddress::find(...)`).

**Who it is for.** `family_member_id`; NULL = the account holder (SCHEMA
rule). Older demo rows point at the account holder's own `Self` row, so
`CustomerPrescription::personKey()` treats both as "yourself".

**Upload.** One file. We check: a file was sent, size <= 5 MB, the
extension is jpg/jpeg/png/pdf, the REAL content type (`finfo`, read from
the bytes) matches that extension, and images open with `getimagesize()`.
A `.exe` renamed to `.jpg` fails the `finfo` check. The file gets a random
name (`rx_` + 32 hex characters) in `storage/prescriptions/` (outside
`public/`), only the name goes into `image_path`, status `Pending`. The
customer's optional note goes into `customer_notes` (migration 015). If
the database insert fails, the file is deleted again. Audit log row.

**Seeing the file.** `/prescription/file/{id}` finds the prescription
WITH the customer id, takes `basename()` of the stored name, checks it
only has safe characters and a known extension, sets the Content-Type from
that extension and sends it with `readfile()`. There is no other way to
reach the folder.

**Checkout.** The page collects: who, Pickup or Delivery, a saved address
(or add one inline), and for Rx items a prescription. Pressing "Place
order" calls `CustomerOrder::place()`, which does everything in ONE
transaction: read the cart again and re-check each line (Active, sellable
stock), check the prescription (Approved, `valid_until > NOW()`, same
person, not used by another order that is not Cancelled/Rejected, and -
since Step 5A - every Rx line on its items (or the substitute) within
the prescribed quantity; the row
is locked with `FOR UPDATE`), insert `online_orders` (`Pending_review`),
insert `online_order_items` with `batch_id` NULL (the Pharmacist's FEFO
fills it), insert `payments` (Cash, Pending, the total), empty the cart,
commit. Any failure rolls everything back. The reference is
`ORD-<year>-<order_id>`: a temporary unique value is inserted first and
replaced once the id is known. No delivery fee; tax = `TAX_RATE`.

**How the order links to its prescription.** `online_orders.prescription_id`
(FK to `prescriptions`). "Already used" = another order with that
`prescription_id` whose status is not Cancelled or Rejected.

**Cancel.** Only from `Pending_review` or `Approved` (no stock allocated
yet). The status check is inside the UPDATE, so if the Pharmacist started
preparing a moment earlier nothing changes. The Pending cash payment
becomes `Failed` (nothing will be collected). One transaction + audit.

**Confirm receipt.** A `Delivered` home-delivery order -> `Completed`.

**Receipt.** A page of its own with `receipt.css`; the button calls
`window.print()` and the `@media print` block hides the buttons, so
"Save as PDF" in the print dialog gives a PDF. No library.

**Reorder.** Each medicine of the order goes through `CustomerCart::add()`;
Inactive or out-of-stock ones are refused and listed as "Skipped".

**Progress line.** `CustomerOrder::progress()` builds the steps for the
order's delivery method and marks every step up to the current status.

### Step 4A: catalog and cart

**Only Active medicines.** Every customer query has
`m.status = 'Active'` (written with `Status::MEDICINE_ACTIVE`). An
Inactive medicine's product page is a 404.

**Stock.** The customer sees *sellable* stock: the same rule as the
Inventory Manager, `InventoryBatch::sellableSql()` (batch `Available`,
quantity > 0, and at least `min_shelf_life_days` days before expiry).
`InventoryBatch::medicineStockSql()` wraps that rule in a `SUM` subquery; the
catalog, the cart and the Pharmacist and Inventory screens all use the same
method. So the expired
Metformin batch is never counted, on any screen.

**Price.** Always `medicines.unit_price` (SPEC decision 16). The cart
stores no price; it reads today's price every time.

**Catalog filters.** All filters are in the URL (`q`, `category`, `type`,
`in_stock`, `sort`, `page`). `partials/catalog-url.php` builds every link
from the current filters, so a category link keeps the sort, a page link
keeps the filters, and changing a filter goes back to page 1. 12 per page.

**Home lists.**
- *Top selling*: most units sold in the last 90 days (Delivered or
  Completed online orders + counter sales that were not refunded).
- *Popular*: in the most orders of all time (not Cancelled/Rejected, not
  refunded).
- *Available*: in stock now, by name.
- If there are no sales yet, top selling and popular fall back to the
  newest Active medicines (comment in `CustomerMedicine::topSelling()`).

**Search suggestions.** The page prints every Active medicine's id, name
and generic name as JSON (`json_encode` with `JSON_HEX_*`, so a name cannot
break out of the `<script>` tag). `search-suggest.js` filters that list in
the browser as you type ("contains", case-insensitive, max 8). Click or
Enter opens the product page; Up/Down/Escape work; a click elsewhere closes
it. No library and no extra request.

**Cart.** One `carts` row per customer (UNIQUE `customer_id`), one
`cart_items` row per medicine (UNIQUE `cart_id, medicine_id`). Adding a
medicine that is already there merges the quantities
(`ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)`), and the
total may not pass sellable stock. `add()` and `setQuantity()` check the
quantity on the server every time and return an error message or null.
The cart page shows a warning on a line whose medicine became Inactive or
whose quantity is now above stock. Rx medicines may be in the cart with
the notice "Needs an approved prescription at checkout" (checked in 4B).

**Guest presses Add to cart.** `add()` saves the request in
`$_SESSION['pending_cart_add']` and sets `redirect_after_login` to
`/customer/cart/resume`. After login, `resume()` adds the item and sends
the customer back to the page they were on.

**Notify me.** Only for an out-of-stock Active medicine. The model checks
the rule "one Pending request per customer per medicine" before inserting,
so a second press says "Request already submitted" and inserts nothing.
The Inventory Manager resolves it in Stock Requests (which also sends the
customer a notification).

---

## 4. Where validation, security and CSRF live

| What | Where |
|---|---|
| Role / guest check | first line of every action (`allowGuest()` or `requireRole()`) |
| CSRF | `verifyCsrf()` first in every POST; `csrf_field()` in every form |
| Filter values | `CustomerCatalogController::filters()` – unknown sort/type fall back to defaults |
| Quantity vs stock, Active check | `CustomerCart::add()` / `setQuantity()` (server, every time) |
| One Pending stock request | `CustomerStockRequest::request()` |
| SQL injection | prepared statements everywhere; LIMIT/OFFSET are cast to int; ORDER BY comes from a fixed list |
| XSS | `e()` in views; `textContent` in search-suggest.js; `JSON_HEX_*` flags |
| Ownership of orders / prescriptions | `customer_id = :customer` in every CustomerOrder / CustomerPrescription query |
| Upload checks | `CustomerPrescriptionController::checkFile()` (size, extension, `finfo`, `getimagesize`) |
| File serving | `CustomerPrescriptionController::file()` (owner check, `basename`, safe-name regex, type from extension) |
| Order rules (stock, Rx, one use) | `CustomerOrder::place()` + `CustomerPrescription::findUsableForOrder()` in one transaction |
| Cancel / confirm only in the right status | the status is part of the UPDATE's WHERE (`CustomerOrder::cancel()` / `confirmReceipt()`) |
| Ownership of notifications | `user_id = :user` in every CustomerNotification query; `markRead()` checks first, 404 otherwise |
| Ownership of feedback | `CustomerFeedback::listForCustomer()` / `create()` (own rows, own order only) |
| Feedback input | `CustomerFeedbackController::store()` (type from the ENUM list, message required, max 5000) |
| Profile input | `CustomerProfileController::update()` / `changePassword()` |
| Family member with history | `CustomerFamilyMember::historyCount()`, checked in the controller AND again in `delete()` |
| Family members / addresses of another customer | `find($customerId, $id)` in CustomerFamilyMember / CustomerAddress |
| PayHere notify (no login, no CSRF) | `PayHere::verifyNotifySignature()` (md5sig, `hash_equals`) in `CustomerPaymentController::notify()`, then amount + currency in `CustomerPayment::applyNotify()` |
| PayHere credentials | `config/payhere.local.php` (git-ignored), read by `PayHere::config()`; `isConfigured()` refuses placeholders |
| Sandbox return fallback | `CustomerPaymentController::returned()` (both flags) + `CustomerPayment::confirmOnReturn()` (owner, online, Pending, open order) |

**What later steps must add (customer notifications).** Use
`(new Notification())->sendToCustomer($customerId, 'notify_orders' or 'notify_prescriptions', $title, $message)`
inside the same transaction as the change:
- Pharmacist (Step 5): prescription Approved (with valid-until) /
  Rejected (with the reason) - `notify_prescriptions`; order Approved,
  Rejected, Preparing, Ready for pickup / Ready for dispatch -
  `notify_orders`.
- Admin / Delivery Partner (Step 6): delivery assigned, out for delivery
  (order Dispatched), Delivered, Failed (with the issue) - `notify_orders`.

---

## 5. Likely viva questions

1. **Why is stock not a column on `medicines`?** Stock lives in batches
   (each with its own expiry). We add up only sellable batches with
   `InventoryBatch::sellableSql()`, so expired, near-expiry or depleted batches
   never count.
2. **How do you stop a customer adding more than is in stock?**
   `CustomerCart::add()` reads the sellable stock and what is already in
   the cart, and refuses if the total would be higher. The page's `max`
   attribute is only a hint; the server decides.
3. **What happens if a medicine becomes Inactive while it is in a cart?**
   The line stays so the customer can see it, with the warning "no longer
   sold"; `problems()` lists it, so checkout refuses until it is removed.
4. **How does adding the same medicine twice merge?** The UNIQUE key on
   `(cart_id, medicine_id)` plus `INSERT ... ON DUPLICATE KEY UPDATE`.
5. **How does a guest get back to the product after logging in?** We store
   the wanted item and set `redirect_after_login` to `/customer/cart/resume`;
   the login controller sends them there, and `resume()` adds it and
   redirects back.
6. **How do the search suggestions work without an API?** The names are
   embedded as JSON once per page; plain JavaScript filters them while you
   type.
7. **Why `JSON_HEX_TAG` etc.?** A name containing `</script>` would
   otherwise close the tag. The flags turn `<`, `>`, `&`, `'`, `"` into
   `\u` codes.
8. **How is "one Pending request per customer per medicine" enforced?**
   `CustomerStockRequest::request()` checks for a Pending row first and
   returns ALREADY_EXISTS without inserting.
9. **How do filters survive paging?** Every link is built by `$filterUrl()`
   from the current filter array; forms carry the other filters as hidden
   fields.
10. **What is "top selling" vs "popular"?** Top selling = units sold in the
    last 90 days; popular = number of orders of all time. Both fall back to
    the newest medicines when there are no sales.
11. **How do you stop customer B opening customer A's order by changing
    the id?** Every query has `customer_id = :customer` with the id from the
    session, never from the URL. B's request finds no row, so it is a 404.
12. **Why is the prescription file not in `public/`?** Anything in
    `public/` can be downloaded by anyone who guesses the address. In
    `storage/` the only way in is the controller, which checks the owner.
13. **How do you know an upload is really a JPG?** `finfo` reads the first
    bytes of the file (the "magic number") and tells us the real type; it
    must match the extension. Images must also open with `getimagesize()`.
14. **Why a random file name?** The customer's own name could contain
    `../` or overwrite another file, and a guessable name leaks who uploaded
    what. `random_bytes(16)` makes it unique and unguessable.
15. **Why one transaction for placing an order?** The order, its items,
    the payment and emptying the cart must all happen or none. Without it a
    crash could leave an order with no items, or a payment with no order.
16. **Why is `batch_id` NULL on new order items?** No stock moves at
    checkout. The Pharmacist chooses batches by FEFO when preparing, and
    that is when stock is deducted (SPEC rule 6.2).
17. **How is one prescription stopped from being used twice?** At checkout
    we look for another order with the same `prescription_id` that is not
    Cancelled or Rejected, and lock the prescription row with `FOR UPDATE`
    so two orders at the same moment cannot both pass the check.
18. **Why can the customer cancel only before Preparing?** From Preparing
    on, the Pharmacist has taken stock from batches. Cancelling then would
    need stock to be put back, which is the pharmacy's job.
19. **How does the order reference contain the order id?** We insert a
    temporary unique reference, read `lastInsertId()`, then UPDATE it to
    `ORD-<year>-<id>`, inside the same transaction.
20. **How does "Print / Save as PDF" work without a library?** The button
    calls `window.print()`. An `@media print` CSS block hides the buttons and
    borders; the browser's print dialog can save the page as a PDF.
21. **How do you stop customer B marking customer A's notification as
    read?** `markRead()` first looks for the row with `notification_id` AND
    `user_id` = the session id. B finds nothing, so the page is a 404 and
    nothing is updated.
22. **Why is the notification written inside the order's transaction?** So
    the message exists only if the order was really saved; a rollback
    removes both.
23. **What do the Settings switches actually do?** `Notification::sendToCustomer()` reads
    `customer_settings`; if "Order updates" is off, no order message is
    written. Nothing is hidden later, it is simply not sent.
24. **How is the feedback order checked?** `CustomerFeedback::create()`
    looks for that `order_id` with this `customer_id`. Another customer's
    order id is refused with "That order is not one of your orders."
25. **Why limit the message to 5000 characters?** The column is TEXT
    (65,535 bytes). In UTF-8 a character takes up to 4 bytes, so 5000
    characters always fit, and the message stays readable for staff.
26. **Where does the profile save to, and why update the session?** To the
    `users` row through the shared `User::updateProfile()`. The header reads
    the name from the session, so we update `$_SESSION['user']` too
    (`Session::set`) and the new name shows at once.
27. **How is the password changed safely?** The current password is
    checked with `password_verify()`, the new one must be 8+ characters and
    is stored with `password_hash()`. The session id is regenerated and the
    action is audited (never the password itself).
28. **Why can't a family member with orders be deleted?** There is no
    status column to soft-delete them, and the foreign keys are ON DELETE
    SET NULL, so deleting would change who old orders and prescriptions
    were for. We refuse and say why.
29. **Why can an address be deleted even if it was used?** The order keeps
    its own text copy of the address, so the history does not change.
30. **Why are the models called CustomerOrder, CustomerAddress, ...?** The
    autoloader looks in one flat folder, so every class name must be unique
    across all modules. The module prefix avoids clashes (e.g. the
    Pharmacist's PharmacistPrescription).

---

## 6. PayHere sandbox – online payment (Step 7A)

PayHere sandbox (test mode) is the only payment gateway the supervisors
approved (CLAUDE.md section 2, SPEC decision 7). No SDK and no library:
PayHere only needs an HTML form and two MD5 hashes, written in plain PHP in
`app/core/PayHere.php`. The formulas and fields were checked against the
official PayHere "Checkout API" page (support.payhere.lk).

**Files.** `app/core/PayHere.php` (hashes, signature check, form fields,
reading the config), `app/models/CustomerPayment.php` (all the payment
SQL), `app/controllers/CustomerPaymentController.php` (pay, return,
cancel, notify), `app/views/customer/payment/redirect.php` (the page that
posts the form), `config/payhere.local.example.php` (copy it to
`config/payhere.local.php`, which git ignores, and put the sandbox Merchant
ID and Secret in it), migration `016_payment_notes.sql` (`payments.notes`).

**Setup.** Without `config/payhere.local.php`, or while it still holds the
`YOUR_...` placeholders, the checkout shows "Online payment is not
configured", the option is disabled and a forced POST is refused. Cash on
Delivery always works.

**The flow.**
1. Checkout with "Pay online": the order is created exactly like a cash
   one (`Pending_review`, `payments` row `Online_Gateway` / `Pending`), in
   the same one transaction.
2. The customer goes to `/customer/payhere/pay/{id}`, a page whose hidden
   form posts itself to `https://sandbox.payhere.lk/pay/checkout` with
   merchant_id, return_url, cancel_url, notify_url, order_id (our order
   reference), items, currency LKR, amount, first/last name, email,
   phone, address, city, country and the hash:
   `UPPER(md5(merchant_id . order_id . amount(2 dp) . currency . UPPER(md5(merchant_secret))))`.
3. PayHere's SERVER posts the result to `/customer/payhere/notify`. We
   check `md5sig` = `UPPER(md5(merchant_id . order_id . payhere_amount .
   payhere_currency . status_code . UPPER(md5(merchant_secret))))` with
   `hash_equals()`, then in one transaction (payment row `FOR UPDATE`):
   the amount and currency must equal the order total; status 2 ->
   `Successful` with PayHere's payment id in `transaction_reference` and
   the paid time in `collected_at` (`collected_by` stays NULL: no staff
   member collected it); status -2 -> `Failed`; 0, -1, -3 -> no change.
   The customer is notified ("Payment received" / "Payment failed") and an
   audit row is written in the customer's name. A second notify for a paid
   order changes nothing. The answer is always HTTP 200 plain text.
4. The browser comes back to `/customer/payhere/return/{id}` and the
   order confirmation shows the REAL payment status, or to
   `/customer/payhere/cancel/{id}`: "Payment was cancelled. You can pay
   again, or cancel this order and place a new one with Cash on Delivery." (order and payment unchanged).
5. "Pay now" on My Orders, the order page and the confirmation page
   re-opens the PayHere form for an `Online_Gateway` order whose payment is
   Pending (or Failed after a declined card) and that is not Rejected or
   Cancelled.

**Sandbox return fallback (demo only).** PayHere cannot reach `localhost`,
so in the demo notify never arrives. Only when the config has BOTH
`sandbox = true` and `trust_return_in_sandbox = true`, only for the
logged-in owner, only an online payment still `Pending` on an open order,
the return page marks it `Successful` with `payments.notes = "Sandbox:
confirmed on return"`. The code has a large comment: this must be off in
production, because anyone can open a return URL.

**Cancel and reject.** Customer cancels (Pending_review / Approved): a
Pending payment becomes `Failed`; a paid one becomes `Refunded`. The
Pharmacist rejects: the same two rules (`PharmacistOrder::reject()`), and
the customer is told "refund handled manually". A PayHere success that
arrives after the order was cancelled or rejected is not recorded as paid
(it is logged for a manual refund).

**Receipt.** Shows the payment method, its status, the PayHere transaction
reference and the paid time (with the sandbox note if any).

### More viva questions (PayHere)

31. **Why PayHere and no library?** It is the only approved gateway, and it
    only needs a form post and MD5 hashes, which plain PHP can do. No SDK
    keeps every line explainable.
32. **Why is the merchant secret never sent to the browser?** The hash
    contains `md5(secret)` mixed with the order data; PayHere can check it,
    but nobody can read the secret from it or change the amount without
    breaking the hash.
33. **Why is notify the only route without login and CSRF?** PayHere's
    server calls it, not a logged-in browser, so there is no session or
    CSRF token. The `md5sig` signature, which needs our secret, protects it
    instead.
34. **Why `hash_equals()` and not `===`?** It compares in constant time, so
    an attacker cannot guess the signature character by character from
    response times.
35. **Why check the amount again if the signature is valid?** The signature
    proves the message came from PayHere, not that the customer paid the
    right order total. We compare in cents with the order's
    `total_amount` and refuse any difference.
36. **What if PayHere sends the same notify twice?** The payment row is
    locked `FOR UPDATE`; the second message sees `Successful` and changes
    nothing (idempotent). No second notification or audit row.
37. **Why always answer HTTP 200?** PayHere retries when it gets an error;
    a refused message (bad signature, wrong amount) must not be retried
    forever. The text says what happened, and the details go to the log.
38. **Why is the return page not trusted on a real server?** Anyone can
    type the return URL. Only notify, signed by PayHere, proves payment.
    The fallback exists only because localhost cannot receive notify, and
    needs two config flags.
39. **Where are the credentials and how do teammates set them up?** In
    `config/payhere.local.php`, which `.gitignore` lists. They copy
    `payhere.local.example.php` and fill in their own sandbox Merchant ID
    and Secret. With placeholders the online option is switched off.
40. **What happens to a paid order that is cancelled or rejected?** The
    payment becomes `Refunded` and the customer is told the refund is
    handled manually: the sandbox has no refund call in this project.

---

## 7. From an approved prescription to an order (decision 33)

**What the customer sees, step by step**

1. The pharmacist approves the prescription. The customer gets a
   notification "Prescription #N approved, valid until ..." with a
   **View details** link to the prescription page (`notifications.link`,
   migration 018). A rejection notification links there too.
2. The prescription page lists every medicine with the quantity, dosage,
   **price** (the substitute's price if the pharmacist chose one), live
   **availability** ("In stock (N)", "Low stock (N)" below the reorder
   level, "Out of stock", from the shared sellable-stock rule) and a
   coloured status badge (`status_badge()`). An `Awaiting_restock` line
   says "Waiting for stock. Use Notify me when available on the medicine
   page." with a link to that medicine.
3. While the prescription is Approved and not expired there is an
   **Order these medicines** button (POST + CSRF).
4. Pressing it (`CustomerPrescriptionController::orderItems`):
   404 if it is not this customer's prescription; otherwise
   `CustomerPrescription::orderProblem()` refuses a Pending, Rejected,
   Prepared, expired or already-used prescription with its own message.
   Then `CustomerCart::setFromPrescription()` SETS the cart quantity of
   every Available medicine and every approved substitute to the
   prescribed amount (one transaction, `ON DUPLICATE KEY UPDATE quantity =
   VALUES(quantity)`, so no duplicate row), capped at sellable stock.
   Awaiting_restock lines are skipped. The prescription id is remembered
   in the session for checkout.
5. The cart page opens with a message: what was added, what was added in
   a smaller quantity because of stock, and what was skipped and why.
   Each Rx line says "Covered by prescription #N, valid until ..." or
   "No valid approved prescription covers this item" with an upload link.
   Nothing is removed from the cart automatically.
6. Checkout: step 1 picks the person (changing it reloads the page). Step
   4 lists only that person's usable prescriptions, pre-selected in this
   order: the one the customer came from (or chose before an error), the
   first that covers every Rx line, otherwise the one that covers the most
   (the soonest to expire on a tie). Under the list a **coverage table**
   shows each Rx line: "Covered, allows Q", "Not on this prescription" or
   "Cart quantity above prescribed (allows Q)" (a few lines of plain
   JavaScript show the table of the ticked prescription).
7. If no single prescription covers every Rx line, a red note lists the
   uncovered lines, says "One order can use one prescription. Remove the
   uncovered items or place a separate order." and "Place order" is
   disabled.
8. "Place order" still runs every rule again in `CustomerOrder::place()`.
   A refusal now gives the exact reason (`refusalReason()`): expired,
   already used by order ORD-..., rejected, still pending, for another
   person, not on the prescription, or above the prescribed quantity.
   The old general sentence is only a last fallback.

**Where the code is**

| Piece | File |
|---|---|
| Price, stock, availability text | `CustomerPrescription::items()`, `availability()` |
| Why a prescription cannot be used | `CustomerPrescription::orderProblem()`, `refusalReason()`, `liveOrderReference()` |
| Coverage per Rx line, pre-selection | `CustomerPrescription::coverageRows()`, `checkoutPlan()`, `usableForPerson()` |
| Cart notice | `CustomerPrescription::cartCoverage()` |
| Fill the cart | `CustomerCart::setFromPrescription()` |
| Notification link | `Notification::send(..., $link)`, migration `018_notification_link.sql` |

### More viva questions (prescription to order)

41. **Why can one order use only one prescription?** `online_orders` has one
    `prescription_id` column, and the pharmacist checks the order against
    that one prescription. Several would need a link table and a harder
    review. So the page says it plainly and asks for a separate order.
42. **Why does the coverage check run when the page loads AND again in
    `place()`?** The page check is for the customer: they see the problem
    before pressing the button. The page can be old or the form can be
    changed by hand, so the server decides again inside the transaction,
    with the prescription row locked `FOR UPDATE`.
43. **Why is the cart never cleaned automatically when a prescription
    expires?** The cart is the customer's own list. Silently removing
    lines would confuse them and lose their work. We show why the line is
    not covered and let them upload a new prescription or remove it.
44. **Why does "Order these medicines" SET the quantity and not add it?**
    The prescription allows at most the prescribed quantity. Adding to what
    is already in the cart could go over that limit and checkout would
    refuse it. The UNIQUE `(cart_id, medicine_id)` key plus
    `ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)` changes the one row.
45. **Why are Awaiting_restock lines skipped instead of added?** There is
    no sellable stock, so the cart would refuse the line anyway. The page
    sends the customer to "Notify me when available" instead.
46. **Why a new `link` column on notifications instead of using
    `medicine_id`?** `medicine_id` is a foreign key to medicines and can
    only point at a medicine. A plain nullable path works for any page,
    older rows stay NULL, and the new argument defaults to null, so no
    existing caller had to change. The path is written by our code, never
    by a user, and printed through `url()` and `e()`.

---

## 8. NIC login change (Nov 2026, SPEC decision 34)

Full record: `docs/NIC_CHANGE_PLAN.md`.

**Register** (`AuthenticationController::register()`): full name, NIC, mobile,
password (twice) and an OPTIONAL email. The NIC decides:
- new NIC -> a Customer account is created;
- the NIC is a counter RECORD without a password (made by the Pharmacist) ->
  *claim*: a 6-digit code is "sent" to the mobile ON FILE (not the typed one);
  only after the code is right is the password set. The record's own name and
  mobile are kept;
- any other existing NIC -> one neutral message: "This NIC cannot be
  registered. If you already have an account, log in or use Forgot password."

**Log in** with the NIC (old or new form) and the password. If the pharmacy
gave you online access, the password is temporary and you must choose your own
first.

**Forgot password:** NIC + mobile -> a 6-digit code -> new password. Step 1
always says "If the details match, a code has been sent ...". A wrong,
expired, used or locked code always says "Invalid or expired code." Codes are
stored only as a hash, last 10 minutes, allow 5 tries and one new code per
60 seconds (`OtpCode`).

**Profile:** NIC read only (a customer cannot change it; the Admin corrects
typos). Changing the mobile needs the current password, because the mobile
receives the reset codes. Email is optional (empty = NULL).

**Pay online needs an email:** PayHere requires one, so without an email
"Pay online" is disabled with "Add an email address to pay online. Cash still
works." The server refuses a crafted online order or "Pay now" too.

**Counter purchases** (My Orders, `GET /customer/orders/counter/{id}`,
`CustomerCounterPurchase`): purchases made at the pharmacy counter and linked
to your NIC, read only, cancelled ones marked. Every query has
`WHERE customer_id = <you>`, so another person's sale, a Walk-in sale or a
wrong id is a 404. The details page shows items, total and payment only (no
prescription patient, doctor or notes).

**Viva questions**
- *Why is the code sent to the mobile on file and not the typed one?*
  Otherwise anyone who knows a counter customer's NIC could type their own
  phone and take over the record.
- *Why does a customer see only their own counter purchases?* The model's
  WHERE clause includes the logged-in user's id; the URL id alone is never
  trusted.
