<?php
/**
 * Status - every ENUM value in the database, in one place.
 *
 * WHY: the same word ('Pending', 'Available', ...) is used in many files.
 * Typing it by hand invites typos that MySQL silently rejects or that
 * make a WHERE clause match nothing. Using Status::ORDER_PREPARING means
 * a typo is a PHP error you see straight away.
 *
 * The values are copied exactly from the live database (docs/SCHEMA.md).
 * If a migration changes an ENUM, change it here too.
 *
 * Each group has its single values and a list of all of them, e.g.
 *   Status::BATCH_AVAILABLE                 'Available'
 *   Status::BATCH_STATUSES                  every batch status
 *   in_array($x, Status::BATCH_STATUSES, true)   to validate input
 */
class Status
{
    /* ---------- users.role ---------- */
    public const ROLE_CUSTOMER          = 'Customer';
    public const ROLE_PHARMACIST        = 'Pharmacist';
    public const ROLE_ADMIN             = 'Admin';
    public const ROLE_INVENTORY_MANAGER = 'Inventory_Manager';
    public const ROLE_DELIVERY_PARTNER  = 'Delivery_Partner';
    public const ROLES = ['Customer', 'Pharmacist', 'Admin', 'Inventory_Manager', 'Delivery_Partner'];

    /** Roles the Admin may create. Customers register themselves. */
    public const STAFF_ROLES = ['Pharmacist', 'Inventory_Manager', 'Delivery_Partner'];

    /* ---------- users.status ---------- */
    public const USER_ACTIVE    = 'Active';
    public const USER_INACTIVE  = 'Inactive';
    public const USER_SUSPENDED = 'Suspended';
    public const USER_STATUSES  = ['Active', 'Inactive', 'Suspended'];

    /* ---------- suppliers.status ---------- */
    public const SUPPLIER_ACTIVE   = 'Active';
    public const SUPPLIER_INACTIVE = 'Inactive';
    public const SUPPLIER_STATUSES = ['Active', 'Inactive'];

    /* ---------- medicines.status ---------- */
    public const MEDICINE_ACTIVE       = 'Active';
    public const MEDICINE_INACTIVE     = 'Inactive';
    public const MEDICINE_DISCONTINUED = 'Discontinued';
    public const MEDICINE_STATUSES     = ['Active', 'Inactive', 'Discontinued'];

    /* ---------- stock_batches.status ---------- */
    public const BATCH_AVAILABLE = 'Available';
    public const BATCH_EXPIRED   = 'Expired';
    public const BATCH_DEPLETED  = 'Depleted';
    public const BATCH_STATUSES  = ['Available', 'Expired', 'Depleted'];

    /* ---------- stock_changes.change_type ---------- */
    public const CHANGE_PURCHASE   = 'Purchase';
    public const CHANGE_SALE       = 'Sale';
    public const CHANGE_ADJUSTMENT = 'Adjustment';
    public const CHANGE_EXPIRED    = 'Expired';
    public const CHANGE_RETURN     = 'Return';
    public const CHANGE_OTHER      = 'Other';
    public const CHANGE_TYPES      = ['Purchase', 'Sale', 'Adjustment', 'Expired', 'Return', 'Other'];

    /* ---------- stock_changes.reference_type ---------- */
    public const REF_ONLINE_ORDER    = 'Online_Order';
    public const REF_PHYSICAL_ORDER  = 'Physical_Order';
    public const REF_PURCHASE_ORDER  = 'Purchase_Order';
    public const REF_SUPPLIER_RETURN = 'Supplier_Return';
    public const REFERENCE_TYPES     = ['Online_Order', 'Physical_Order', 'Purchase_Order', 'Supplier_Return'];

    /* ---------- purchase_orders.status ---------- */
    public const PO_PENDING   = 'Pending';
    public const PO_APPROVED  = 'Approved';
    public const PO_REJECTED  = 'Rejected';
    public const PO_RECEIVED  = 'Received';
    public const PO_CANCELLED = 'Cancelled';
    public const PO_STATUSES  = ['Pending', 'Approved', 'Rejected', 'Received', 'Cancelled'];

    /* ---------- supplier_returns.reason ---------- */
    public const RETURN_DAMAGED = 'Damaged';
    public const RETURN_EXPIRED = 'Expired';
    public const RETURN_OTHER   = 'Other';
    public const RETURN_REASONS = ['Damaged', 'Expired', 'Other'];

    /* ---------- stock_requests.status ---------- */
    public const REQUEST_PENDING  = 'Pending';
    public const REQUEST_RESOLVED = 'Resolved';
    public const REQUEST_STATUSES = ['Pending', 'Resolved'];

    /* ---------- drug_interactions.severity ---------- */
    public const SEVERITY_LOW      = 'Low';
    public const SEVERITY_MODERATE = 'Moderate';
    public const SEVERITY_HIGH     = 'High';
    public const SEVERITY_CRITICAL = 'Critical';
    public const SEVERITIES        = ['Low', 'Moderate', 'High', 'Critical'];

    /* ---------- prescriptions.status ---------- */
    public const RX_PENDING  = 'Pending';
    public const RX_APPROVED = 'Approved';
    public const RX_PREPARED = 'Prepared';
    public const RX_REJECTED = 'Rejected';
    public const RX_STATUSES = ['Pending', 'Approved', 'Prepared', 'Rejected'];

    /** An approved prescription can be ordered against for this long. */
    public const RX_VALID_HOURS = 24;

    /* ---------- prescription_items.fulfillment_status ---------- */
    public const RX_ITEM_PENDING              = 'Pending';
    public const RX_ITEM_AVAILABLE            = 'Available';
    public const RX_ITEM_SUBSTITUTE_SUGGESTED = 'Substitute_suggested';
    public const RX_ITEM_SUBSTITUTE_APPROVED  = 'Substitute_approved';
    public const RX_ITEM_AWAITING_RESTOCK     = 'Awaiting_restock';
    public const RX_ITEM_STATUSES = ['Pending', 'Available', 'Substitute_suggested', 'Substitute_approved', 'Awaiting_restock'];

    /* ---------- prescription_items.substitute_decision ---------- */
    public const SUBSTITUTE_PENDING          = 'Pending';
    public const SUBSTITUTE_APPROVED         = 'Approved';
    public const SUBSTITUTE_WAIT_FOR_RESTOCK = 'Wait_for_restock';
    public const SUBSTITUTE_DECISIONS        = ['Pending', 'Approved', 'Wait_for_restock'];

    /* ---------- online_orders.status ---------- */
    public const ORDER_PENDING_REVIEW     = 'Pending_review';
    public const ORDER_APPROVED           = 'Approved';
    public const ORDER_PREPARING          = 'Preparing';
    public const ORDER_READY_FOR_DISPATCH = 'Ready_for_dispatch';   // Delivery orders
    public const ORDER_READY_FOR_PICKUP   = 'Ready_for_pickup';     // Pickup orders
    public const ORDER_DISPATCHED         = 'Dispatched';
    public const ORDER_DELIVERED          = 'Delivered';
    public const ORDER_REJECTED           = 'Rejected';
    public const ORDER_CANCELLED          = 'Cancelled';
    public const ORDER_COMPLETED          = 'Completed';            // Pickup handed over
    public const ORDER_STATUSES = [
        'Pending_review', 'Approved', 'Preparing', 'Ready_for_dispatch', 'Ready_for_pickup',
        'Dispatched', 'Delivered', 'Rejected', 'Cancelled', 'Completed',
    ];

    /* ---------- online_orders.delivery_method ---------- */
    public const METHOD_PICKUP   = 'Pickup';
    public const METHOD_DELIVERY = 'Delivery';
    public const DELIVERY_METHODS = ['Pickup', 'Delivery'];

    /* ---------- payments.payment_method ---------- */
    public const PAY_CASH           = 'Cash';            // also Cash on Delivery
    public const PAY_CARD           = 'Card';
    public const PAY_ONLINE_GATEWAY = 'Online_Gateway';  // PayHere sandbox
    public const PAYMENT_METHODS    = ['Cash', 'Card', 'Online_Gateway'];

    /* ---------- payments.payment_status ---------- */
    public const PAYMENT_PENDING    = 'Pending';
    public const PAYMENT_SUCCESSFUL = 'Successful';      // = paid
    public const PAYMENT_FAILED     = 'Failed';
    public const PAYMENT_REFUNDED   = 'Refunded';
    public const PAYMENT_STATUSES   = ['Pending', 'Successful', 'Failed', 'Refunded'];

    /* ---------- deliveries.status ---------- */
    public const DELIVERY_PENDING    = 'Pending';
    public const DELIVERY_ASSIGNED   = 'Assigned';
    public const DELIVERY_ACCEPTED   = 'Accepted';
    public const DELIVERY_IN_TRANSIT = 'In_transit';
    public const DELIVERY_DELIVERED  = 'Delivered';
    public const DELIVERY_FAILED     = 'Failed';
    public const DELIVERY_CANCELLED  = 'Cancelled';       // the pharmacy cancelled a packed order (migration 029)
    public const DELIVERY_STATUSES   = ['Pending', 'Assigned', 'Accepted', 'In_transit', 'Delivered', 'Failed', 'Cancelled'];

    /* ---------- payment_issues (migration 029) ---------- */
    public const PAYMENT_ISSUE_REFUND_DUE    = 'Refund_due';      // the pharmacy owes the customer money
    public const PAYMENT_ISSUE_COD_SHORTFALL = 'Cod_shortfall';   // less cash was collected than the total
    public const PAYMENT_ISSUE_TYPES         = ['Refund_due', 'Cod_shortfall'];
    public const PAYMENT_ISSUE_OPEN          = 'Open';
    public const PAYMENT_ISSUE_RESOLVED      = 'Resolved';
    public const PAYMENT_ISSUE_STATUSES      = ['Open', 'Resolved'];

    /* ---------- delivery_issues.issue_type ---------- */
    public const ISSUE_WRONG_ADDRESS        = 'Wrong_address';
    public const ISSUE_CUSTOMER_UNAVAILABLE = 'Customer_unavailable';
    public const ISSUE_PACKAGE_DAMAGED      = 'Package_damaged';
    public const ISSUE_OTHER                = 'Other';
    public const ISSUE_TYPES = ['Wrong_address', 'Customer_unavailable', 'Package_damaged', 'Other'];

    /* ---------- delivery_partner_profiles ---------- */
    public const VEHICLE_TYPES        = ['Motorcycle', 'Three_wheeler', 'Car', 'Van', 'Other'];
    public const PARTNER_AVAILABLE    = 'Available';
    public const PARTNER_UNAVAILABLE  = 'Unavailable';
    public const PARTNER_ON_DELIVERY  = 'On_delivery';
    public const PARTNER_AVAILABILITY = ['Available', 'Unavailable', 'On_delivery'];

    /* ---------- feedback ---------- */
    public const FEEDBACK_TYPE_FEEDBACK  = 'Feedback';
    public const FEEDBACK_TYPE_COMPLAINT = 'Complaint';
    public const FEEDBACK_TYPES          = ['Feedback', 'Complaint'];
    public const FEEDBACK_PENDING        = 'Pending';
    public const FEEDBACK_RESOLVED       = 'Resolved';
    public const FEEDBACK_STATUSES       = ['Pending', 'Resolved'];

    /* ---------- family_members / family_member_health_flags ---------- */
    public const RELATIONSHIP_SELF = 'Self';   // the account holder's own family_members row
    public const RELATIONSHIPS = ['Self', 'Father', 'Mother', 'Spouse', 'Child', 'Sibling', 'Other'];
    public const FLAG_ALLERGY   = 'allergy';     // lowercase in the schema
    public const FLAG_CONDITION = 'condition';
    public const FLAG_TYPES    = ['allergy', 'condition'];   // lowercase in the schema

    /* ---------- otp_codes.purpose / sms_outbox.purpose (migration 020) ---------- */
    public const OTP_RESET_PASSWORD = 'Reset_password';   // forgot password
    public const OTP_CLAIM_ACCOUNT  = 'Claim_account';    // register for a NIC that has a record but no password
    public const OTP_PURPOSES       = ['Reset_password', 'Claim_account'];

    /* ---------- audit_log.action ---------- */
    public const ACTION_CREATE          = 'Create';
    public const ACTION_UPDATE          = 'Update';
    public const ACTION_DELETE          = 'Delete';
    public const ACTION_LOGIN           = 'Login';
    public const ACTION_LOGOUT          = 'Logout';
    public const ACTION_APPROVE         = 'Approve';
    public const ACTION_REJECT          = 'Reject';
    public const ACTION_ASSIGN          = 'Assign';
    public const ACTION_GENERATE_REPORT = 'Generate_report';
    public const ACTION_OTHER           = 'Other';
    public const AUDIT_ACTIONS = [
        'Create', 'Update', 'Delete', 'Login', 'Logout', 'Approve', 'Reject', 'Assign', 'Generate_report', 'Other',
    ];

    /* ---------- audit_log.module ---------- */
    public const MODULE_AUTHENTICATION  = 'Authentication';
    public const MODULE_INVENTORY       = 'Inventory';
    public const MODULE_PRESCRIPTION    = 'Prescription';
    public const MODULE_ORDER           = 'Order';
    public const MODULE_DELIVERY        = 'Delivery';
    public const MODULE_SUPPLIER        = 'Supplier';
    public const MODULE_REPORT          = 'Report';
    public const MODULE_USER_MANAGEMENT = 'User_management';
    public const AUDIT_MODULES = [
        'Authentication', 'Inventory', 'Prescription', 'Order', 'Delivery', 'Supplier', 'Report', 'User_management',
    ];
}
