# Delivery preference acceptance tests (XAMPP)

Use a test database, import migrations through 026, and use two separate customer accounts plus pharmacist, admin and delivery partner accounts. Use a non-prescription medicine for basic checkout tests, then repeat with a valid approved prescription. For forged POSTs, use browser developer tools or a test HTTP client with a valid session and CSRF token unless testing CSRF itself. Dates are relative to the application's Asia/Colombo date. These are live test instructions, not claimed execution results.

| Test | Steps | Expected result |
|---|---|---|
| ASAP order | Select home delivery, saved address, ASAP, cash; place order | Success, delivery_type=asap, preferred_date/slot/customer_note NULL, delivery_status=pending. Normal order review. |
| Scheduled order | Choose later date, tomorrow, afternoon, note 'Ring the bell'; place | Stored scheduled/date/afternoon/note, pending; shows in My Orders and pharmacist queue sorted by date. |
| Date lower/upper bounds | Try today, yesterday, day 15, impossible date, empty date; forge POST | All rejected, no order created. Tomorrow and day 14 accepted. |
| Invalid slot | Forge preferred_slot=night or omit it | Rejected; no order created. |
| Note too long | Forge 256 non-whitespace characters | Rejected; 255 accepted. |
| XSS | Put `<script>alert(1)</script>` in note; view both roles | Text displayed literally, no script runs. |
| Owner edit | Before confirmation change date, slot, note | Saved and pharmacist notified. |
| Customer edit after confirmation | Pharmacist confirms; customer sends edited values via direct POST | Error, unchanged database fields; edit form hidden. Also test rescheduled/dispatched/delivered. |
| IDOR | Customer B requests or posts to A's order | 404 or forbidden, no changes. |
| Non-pharmacist confirms | With customer/admin/delivery-partner login and valid CSRF token POST pharmacist decision URL | HTTP 403, no status change. |
| CSRF | Omit or corrupt CSRF token on either edit or pharmacist decision | Refused, no database changes. |
| Pharmacist proposes | Select new valid date/window and note; submit | Status reschedule_proposed; original preference unchanged; proposed window, expiry and pharmacist note visible. See DELIVERY_PROPOSAL_TEST_PLAN.md for acceptance and cancellation. |
| Invalid proposal | Submit invalid date, slot, missing/overlong note | Rejected and unchanged. |
| Concurrent edit/confirm | Submit customer edit and pharmacist confirmation simultaneously | Row locking serializes requests. If confirmation wins, edit fails. |
| Pickup address | Select home delivery, then store pickup; place valid pickup without address | Both address forms and delivery preference hidden/disabled; no delivery address stored; valid pickup slot still required. |
| No pickup capacity | Several customers place orders for same valid pickup slot | All allowed; no capacity setting in admin. |
| Prescription immediate | Attempt scheduled Rx purchase with no approved usable prescription; then valid prescription | Invalid purchase rejected immediately. Valid order joins normal review immediately; delivery preference does not approve prescriptions. |
| Dispatch valid | Confirm scheduled preference, approve, prepare via FEFO, mark ready, assign partner, accept and start transit | Recheck allocated ledger and expiry, no second stock deduction; delivery_status=dispatched. Confirm delivery => delivered. |
| Dispatch pending | Try to start transit for scheduled request before pharmacist decision | Rejected; no dispatch status change. |
| Dispatch expiry | After preparation, in a test DB set allocated batch expiry below minimum shelf life; try to start transit | Rejected, delivery and order statuses unchanged; pharmacist must review packed stock. |
| Dispatch stock mismatch | In test database alter or remove a stock ledger entry for the order; start transit | Rejected; no stock deduction or status change. |
| Depleted allocated batch | Prepare using last available units of unexpired batch, then dispatch | Valid ledger and expiry permit dispatch even though remaining unallocated quantity is zero. |
| Delivery failure | Report issue after dispatch, then reassign and retry | Original workflow returns order to ready; preference retained; stock rechecked again. |
| Regression | Promo checkout, pickup rescheduling, pickup code verification, NIC login, existing ASAP order | Existing behavior preserved. |

The dispatch check uses already-issued FEFO stock because this system deducts it at preparation. It does not automatically replace packed medicines or predict arrival times. Legacy records lacking FEFO allocation evidence must be reconciled by pharmacy staff before dispatch.
