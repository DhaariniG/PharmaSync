# Migration 027 — live acceptance tests
Use a disposable XAMPP/MariaDB database after migrations 001–027. Use customer A and B, pharmacist, admin and delivery partner accounts. Confirm database values after each step. Do not manipulate production expiry timestamps.

| Scenario | Expected result |
|---|---|
| Place ASAP and store-pickup orders | Existing workflows continue; no proposal UI. Pickup schedule remains mandatory. |
| Schedule home delivery | Status pending, proposal fields NULL, count 0; prescription review available immediately. |
| Pharmacist proposes different date/slot with note | Original date/slot unchanged; status reschedule_proposed; count 1; deadline 48 hours from DB clock; customer banner shows both windows. |
| Customer A accepts | Original date/slot become proposed values; confirmed; proposal fields cleared; count stays 1. |
| Customer declines and requests new date | Original preference preserved; pending; proposal fields cleared; count stays 1; pharmacist notified. |
| Propose again, decline and request another | Count 2; pending; third proposal refused; customer may edit preferred date and pharmacist confirm directly. |
| Customer declines and cancels | Main order Cancelled and delivery status cancelled; pending payment Failed or successful payment Refunded (manual refund); proposal cleared. |
| Expired proposal | Set proposal_expires_at to NOW() - INTERVAL 1 SECOND on disposable test order, then run CLI expiry job; both statuses cancelled, payment handled, notifications created once. |
| Expiry without scheduler | Signed-in request processes due proposals. Without a sweep, response UPDATE still rejects past deadline. |
| Another customer submits valid response route | 404/no update. |
| Admin or customer tries pharmacist POST | 403/no update. |
| Noncustomer tries customer response POST | 403/no update. |
| Missing CSRF token | Request rejected. |
| Double-click Accept or use stale proposal number | First valid action only; stale or duplicate rejected. |
| Confirm/propose while awaiting response | Rejected. No count increment. |
| Race expiry against accept | Exactly one transition; no partial payment/delivery changes. |
| Invalid slot/date or 256-character pharmacist note | Rejected with no change. |
| Pending/proposed scheduled order attempts preparation/mark-ready/assignment/dispatch | Rejected. Prescription approval remains available. |
| Confirmed order dispatch | FEFO allocation checks still run; expired batch blocks dispatch. |
| Propose after stock already allocated | Dispatch blocked; if cancelled, no automatic stock return; notifications to pharmacist and inventory manager, cancellation notes. Existing prescription Prepared status requires pharmacist review. |
| Cancel assigned order via decline/expiry | Delivery marked Failed; partner notified; not assignable by admin; no dispatch. |
| Rejected pending order with proposal | Main order Rejected; delivery status cancelled; proposal cleared. |
| Proposal note contains HTML | Render as text; no script execution. |
| After migration, legacy active rescheduled row | pending, requires pharmacist confirmation; old preferred values preserved (earlier overwritten values cannot be recovered). |

Run the expiry worker manually from the project directory: `php tools/expire_delivery_proposals.php`. For unattended expiration schedule it every minute as described in README. Payment gateway refunds remain manual.
