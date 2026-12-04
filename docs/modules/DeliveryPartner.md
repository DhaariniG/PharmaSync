# Delivery Partner module – hand-off note

> **Status:** complete on the database (Step 6): dashboard, my deliveries,
> delivery details with accept / in transit / confirm completion with Cash
> on Delivery / report issue, history, notifications and profile.
> Scope is fixed by SPEC decision 14: no earnings, payouts, documents,
> support pages, route optimisation or delivery audit log.

Read this before the viva. Log in with NIC `198510500005` (or `851050005V`) / `Demo@1234`.
Database tables and columns: `docs/SCHEMA.md`. What to build: `SPEC.md` 4.5b,
section 6 rule 5 and decisions 14–15.

---

## 1. How a request flows (MVC)

```
browser -> public/index.php -> app/core/Router.php (config/routes/deliveryPartner.php)
        -> controller method   app/controllers/DeliveryPartner<Name>Controller.php
        -> model method        app/models/DeliveryPartner<Name>.php  (ALL the SQL)
        -> view                app/views/deliveryPartner/<screen>/index.php (display only)
```

- Every Delivery Partner controller extends **`DeliveryPartnerBaseController`**,
  which adds the unread-notification count to every page (the bell in the
  top bar), like `PharmacistBaseController`.
- Every action starts with `requireRole(Status::ROLE_DELIVERY_PARTNER)`;
  any other role gets 403, a guest is sent to login.
- Every POST then calls `verifyCsrf()`; every form prints `csrf_field()`.
- Views escape every value with `e()`. `partials/header.php` and
  `partials/footer.php` write the page frame once (sidebar, top bar, flash
  message). Styles: `public/assets/css/DeliveryPartner/` – `tokens.css`
  (colours), `chrome.css` (sidebar, top bar, footer), `pages.css` (page
  content). `public/assets/js/delivery-partner.js` only opens/closes the
  sidebar on a phone.

---

## 2. Screens

| Screen | Route(s) under `/deliveryPartner` | Controller::method | Model(s) | Tables |
|---|---|---|---|---|
| Dashboard | GET `/dashboard` | DeliveryPartnerDashboard::index | DeliveryPartnerDelivery | deliveries, online_orders, users |
| My deliveries | GET `/deliveries?status=&q=&page=` | DeliveryPartnerDelivery::index | DeliveryPartnerDelivery | deliveries, online_orders, users |
| Delivery details | GET `/deliveries/{id}` | show | DeliveryPartnerDelivery | deliveries, online_orders, online_order_items, medicines, payments, users, delivery_issues |
| Accept | POST `/deliveries/{id}/accept` | accept | DeliveryPartnerDelivery, AuditLog | deliveries, audit_log |
| In transit | POST `/deliveries/{id}/status` | updateStatus | DeliveryPartnerDelivery, Notification, AuditLog | deliveries, online_orders, notifications, audit_log |
| Confirm completion (+ COD) | POST `/deliveries/{id}/complete` | complete | DeliveryPartnerDelivery, Notification, AuditLog | deliveries, online_orders, payments, notifications, audit_log |
| Report issue | POST `/deliveries/{id}/issue` | reportIssue | DeliveryPartnerDelivery, Notification, AuditLog | delivery_issues, deliveries, online_orders, notifications, audit_log |
| History | GET `/history?page=` | history | DeliveryPartnerDelivery | deliveries, delivery_issues, online_orders, users |
| Notifications | GET `/notifications`, POST `/notifications/{id}/read`, `/notifications/read-all` | DeliveryPartnerNotification::* | DeliveryPartnerNotification | notifications |
| Profile | GET `/profile` | DeliveryPartnerProfile::index | User (shared), DeliveryPartnerProfile | users, delivery_partner_profiles |
| Edit profile / password | GET `/profile/edit`, POST `/profile`, POST `/profile/password` | edit / update / changePassword | User (shared), AuditLog | users, audit_log |

Shared pieces: `app/models/Notification.php` (`sendToCustomer`,
`sendToRole`; only INSERTs, so they run inside our transaction),
`app/models/AuditLog.php` (`record()`), `app/models/User.php`
(`updateProfile`, `changePassword`). The Admin side of deliveries is
`AdminDelivery` (assign); Step 6 added the customer's "partner assigned"
notification there.

---

## 3. The main flows in plain words

**The whole delivery (SPEC section 6, rule 5).**
1. Pharmacist marks a Delivery order ready: order `Ready_for_dispatch`,
   a `deliveries` row `Pending` with no partner.
2. Admin assigns a partner: delivery `Assigned`. The partner gets "New
   delivery assigned"; the customer gets "delivery partner assigned".
3. Partner **accepts**: `Assigned` -> `Accepted`.
4. Partner **starts the delivery**: `Accepted` -> `In_transit`, and the
   order becomes `Dispatched`. The customer is told it is on its way.
5. Partner **confirms completion**: `In_transit` -> `Delivered`,
   `delivered_at = NOW()`, order `Delivered`. The customer is asked to
   press "Confirm receipt", which makes the order `Completed`.
6. Or the partner **reports an issue**: delivery `Failed`.

**Only the next step is allowed.** Each action checks the exact current
status after locking the row. If it does not match, nothing is saved and
the partner sees what to do next, e.g. "You cannot confirm completion:
this delivery is Accepted. Start the delivery (In transit) first."
The `/status` route only accepts `In_transit`; Delivered and Failed have
their own forms (they need extra information).

**Confirm completion.** The receiver's name is required; a note is
optional. Both go into `deliveries.notes` ("Received by: ...",
"Note: ..."), added after any older notes.

**Cash on Delivery (COD).** COD = the order's payment is `Cash` and still
`Pending`. Then:
- "COD collected" must be ticked, otherwise nothing is saved;
- the amount collected is pre-filled with the order total; if it is
  different (compared in cents), a discrepancy note is required and is
  saved in `deliveries.notes` ("COD discrepancy: collected Rs. 80.00,
  order total Rs. 87.72. ...");
- the amount must be more than 0 (no cash = do not hand over the parcel;
  report an issue instead);
- the payment becomes `Successful` with the cash really collected,
  `collected_by` = the partner and `collected_at` = now; the delivery gets
  `is_payment_collected = 1` and `payment_amount`;
- a difference opens a `payment_issues` row for the Admin (migration 029):
  less cash = `Cod_shortfall`, more cash = `Refund_due`.
A Card / PayHere order shows "Nothing to collect".

**Report issue.** From Assigned, Accepted or In_transit. Type (one of the
`delivery_issues.issue_type` values) and description are required. In one
transaction: a `delivery_issues` row (`reported_by` = the partner), the
delivery `Failed` with `issue_description`, the order back from
`Dispatched` to `Ready_for_dispatch` (the parcel returns to the pharmacy),
and notifications for the customer, every Pharmacist and every Admin
(`sendToRole`). The Pharmacist sees the issue on the order details; the
Admin sees it on the delivery details and re-assigns the Failed delivery.
`Package_damaged` is different (migration 029): the damaged medicines are
written off (`InventoryBatch::releaseOrderAllocation(..., damaged: true)`),
and the order goes back to `Approved` so the Pharmacist packs fresh stock
before it can be assigned again. A delivery the pharmacy cancelled shows as
`Cancelled` in History and cannot be accepted.

**Only my own data.** Every query in `DeliveryPartnerDelivery` has
`delivery_agent_id = :partner` with the id from the session. Another
partner's delivery id gives a 404 on the details page and on every POST
(the controller loads "my delivery" first). The model checks again after
the lock, in case the Admin re-assigned it in between.

**History.** My `Delivered` and `Failed` deliveries, newest first. A Failed
delivery has no `delivered_at`, so it is dated by its latest issue report.
The COD column shows the cash collected.

**Dashboard.** COUNT queries grouped by status for my deliveries, plus
"Delivered today" (`DATE(delivered_at) = CURDATE()`). Each card links to
the list that shows the same rows. Below: my next 5 active deliveries,
oldest assignment first.

---

## 4. Transactions and locks (where and why)

| Action | Transaction | Lock |
|---|---|---|
| Accept | `DeliveryPartnerDelivery::accept()` | the delivery row (and its order row) `FOR UPDATE` (`lockDelivery()`) |
| In transit | `startTransit()` | the delivery and order rows |
| Confirm completion | `complete()` | the delivery and order rows, then the payment row `FOR UPDATE` |
| Report issue | `reportIssue()` | the delivery and order rows |
| Assign (Admin) | `AdminDelivery::assign()` | the delivery row |

Inside each transaction: the status change(s), the notifications and the
audit row. Any error rolls everything back, so a notification can never
exist for a change that was not saved.

**Why "Accept" twice can never work.** Both requests ask for the delivery
row `FOR UPDATE`. The first gets the lock, sees `Assigned`, saves
`Accepted` and commits. The second then reads `Accepted`, not `Assigned`,
and is refused.

---

## 5. Where validation, security and CSRF live

| What | Where |
|---|---|
| Role check | first line of every action: `requireRole(Status::ROLE_DELIVERY_PARTNER)` |
| CSRF | `verifyCsrf()` second line of every POST; `csrf_field()` in every form |
| Own deliveries only | `DeliveryPartnerDelivery` (`delivery_agent_id = :partner`), `findOr404()` in the controller, `lockDelivery()` in the model |
| Status rules (which step from which status) | `requireStatus()` inside each model method, after the lock |
| Receiver name, lengths, amount is a number, issue type and description | `DeliveryPartnerDeliveryController::complete()` / `reportIssue()` (form checks), again in the model |
| COD collected / discrepancy note | `DeliveryPartnerDelivery::complete()`, after the payment row is locked |
| Notifications only for the owner | `DeliveryPartnerNotification` (`user_id = :user`) |
| Profile input | `DeliveryPartnerProfileController::update()` / `changePassword()` |

---

## 6. Likely viva questions

1. **What can a Delivery Partner do?** See their own deliveries, accept
   one, mark it in transit, confirm it delivered (with COD), report an
   issue, see their history and notifications, and edit their profile.
   Nothing else (SPEC decision 14).
2. **Who assigns deliveries?** The Admin (SPEC decision 5). The partner
   cannot pick deliveries; they only see rows where `delivery_agent_id` is
   their own user id.
3. **How do you stop partner B opening partner A's delivery?** Every query
   has `delivery_agent_id = :partner` with the id from the session. If the
   row is not mine, `findForPartner()` returns null and the controller
   shows 404, for GET and POST.
4. **Why 404 and not 403?** A 404 does not even confirm that the delivery
   id exists, so nothing about other customers leaks.
5. **What are the delivery statuses?** Pending, Assigned, Accepted,
   In_transit, Delivered, Failed (the `deliveries.status` ENUM, used through
   `Status::DELIVERY_*` constants).
6. **How do you block a jump such as Accepted -> Delivered?** `complete()`
   locks the row and calls `requireStatus(In_transit)`. Any other status
   throws a RuntimeException with the next step, and nothing is saved.
7. **Why lock the row with `FOR UPDATE`?** So two requests (a double click,
   or the Admin re-assigning at the same time) cannot both pass the status
   check. The second waits, then sees the new status and is refused.
8. **Why a transaction for each action?** Several tables change together:
   delivery, order, payment, notifications, audit. All are saved or none.
9. **What happens to the order at each step?** In_transit -> order
   Dispatched; Delivered -> order Delivered; Failed -> order back to
   Ready_for_dispatch. The customer's "Confirm receipt" makes it Completed.
10. **Why send a Failed order back to Ready_for_dispatch?** The parcel goes
    back to the pharmacy and waits for a new partner; that is exactly what
    Ready_for_dispatch means, and the Admin's assign screen picks up Failed
    deliveries.
11. **How does Cash on Delivery work?** The payment row is Cash/Pending
    from checkout. At completion the partner ticks "COD collected" and
    enters the amount; the payment becomes Successful with the amount,
    `collected_by` and `collected_at`.
12. **What if the customer pays a different amount?** The partner must
    write a discrepancy note; it is saved in `deliveries.notes` with both
    amounts, and the payment records the money really collected.
13. **How do you compare money safely?** Both amounts are turned into
    whole cents (`round($amount * 100)`) before comparing, so 87.7 and
    87.70 are equal and float rounding cannot cause a false mismatch.
14. **Why is the payment row locked too?** So it cannot be changed by
    another request between our check (still Pending) and our update.
15. **Where is the receiver's name stored?** In `deliveries.notes`
    ("Received by: ..."), because the table has no separate column.
16. **What does "Report issue" save?** A `delivery_issues` row (type,
    description, `reported_by`, `reported_at`), the delivery Failed with
    `issue_description`, the order back to Ready_for_dispatch, and
    notifications.
17. **How do the Pharmacist and Admin find out?** `Notification::sendToRole()`
    writes one notification for every Active Pharmacist and every Active
    Admin, inside the same transaction. They also see the issue on their
    order / delivery details pages.
18. **Which notifications does the customer get?** Partner assigned (from
    `AdminDelivery::assign()`), out for delivery, delivered, and delivery
    problem; through `sendToCustomer()`, which respects the customer's
    "order notifications" setting.
19. **What goes into the audit log?** One row per write through
    `AuditLog::record()`: accept, in transit, delivered (with the COD
    amount), issue reported, profile and password changes. Module
    `Delivery` (or `User_management` for the profile).
20. **How are the dashboard numbers calculated?** `COUNT(*) ... GROUP BY
    status` for my deliveries and a `COUNT(*)` for Delivered today; each
    card links to the matching list.
21. **How does the history order Failed deliveries?** By
    `COALESCE(delivered_at, latest issue reported_at, assigned_at)`, so
    every finished delivery has a date.
22. **Why does the details page sum quantities?** After FEFO preparing, one
    medicine can be split over several batch rows; the partner only needs
    "medicine x quantity", so `SUM(quantity) GROUP BY medicine`.
23. **How does the partner change their profile safely?** Through the shared
    `User::saveOwnProfile()` (since the NIC change: NIC read only, a changed
    mobile needs the current password, email optional but unique if given) and
    `User::changePassword()` (current password checked with
    `password_verify`, new one stored with `password_hash`). The vehicle is
    read only; the Admin sets it.
24. **How does the bell show the unread count on every page?**
    `DeliveryPartnerBaseController::render()` adds it before every view;
    the top bar prints it.
25. **What was removed and why?** The old static screens with sample
    orders, the fake profile data and the JavaScript that built pages from
    a hard-coded list. Every screen now reads the database (CLAUDE.md:
    no sample data). Earnings, payouts and similar pages were never built
    (SPEC decision 14).

---

## 7. NIC login change (Nov 2026, SPEC decision 34)

Full record: `docs/NIC_CHANGE_PLAN.md`.

- **Login** with the NIC (old or new form) and the password; every failure
  shows "Invalid NIC or password." A partner account made by the Admin starts
  with a temporary password that must be changed at the first login.
- **Profile** (`DeliveryPartnerProfileController::update()` -> shared
  `User::saveOwnProfile()`): the NIC is shown read only (the Admin corrects
  it); a CHANGED mobile needs the current password; email is optional and
  shows "Not provided" when empty.
- The delivery screens are unchanged (the contact number on a delivery is
  still the customer's mobile).
