# Live XAMPP acceptance tests after migrations 025 and 026

Use a backup/test database, not real patient records. Import migration 025 after 024, then 026; do not reset the schema. Verify Apache can write to `storage/`. These tests require MariaDB and a browser; they are not claimed as passed by the CLI tests.

| Test | Steps | Expected |
|---|---|---|
| Offers | Create available, inactive, future, expired and exhausted promos in admin; open customer Dashboard and Cart | Only available promotions shown; Apply updates cart totals; invalid promos remain blocked at checkout |
| Expiry | Use approved test prescriptions with validity in 24h, 73h and in the past; sign in as their owner | Only the 24h prescription appears in warning, expired prescription remains unusable; another customer's prescriptions never shown |
| Mandatory scheduling | Checkout with Pickup but no slot; repeat with Delivery | Pickup blocked, Delivery unaffected |
| Reschedule | Customer A changes to another valid future slot | New date/time shown to customer/admin/pharmacist, pharmacist notification created |
| Reschedule guard | Try another user's order ID, delivery order, completed/cancelled order, and past slot | Rejected; original slot unchanged |
| Collection | Approve, prepare, mark ready for pickup; customer views order | Six-digit code visible to owner, not to staff; staff screen asks for code |
| Incorrect verification | Submit five wrong codes, then the right code | No handover or payment transition; attempts persist; code locked for 15 minutes |
| Successful handover | After lock expires, enter correct code and verify ID | Completed status, payment handled as before, verification timestamp set and verifier/nonce cleared |
| Replay | Re-submit same code after completion | Refused; no double payment or handover |
| Old ready order | Use a test ready order from before migration, owner clicks Generate collection code | Code created without changing status; handover then requires correct code |
| Online payment | Complete a sandbox-paid pickup and a cash pickup | Payment is not charged twice; cash recorded once; home delivery does not require a collection code |
| Persistence | Restart Apache; retain storage key and DB | Existing unexpired code remains identical |

| No pickup capacity | Place two or more orders for the same valid pickup slot | All can choose the slot; no full-slot warning or admin limit |
