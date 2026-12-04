<?php
/** Admin routes. Paths are written without the /admin segment. */
return [
    'GET  /'                    => ['AdminDashboardController', 'index'],
    'GET  /dashboard'           => ['AdminDashboardController', 'index'],

    // Notifications (own rows only)
    'POST /notifications/read-all'  => ['AdminNotificationController', 'markAllRead'],
    'POST /notifications/{id}/read' => ['AdminNotificationController', 'markRead'],
    'GET  /notifications'           => ['AdminNotificationController', 'index'],

    'GET  /accounts/create' => ['AdminAccountController', 'create'],
    'POST /accounts/create' => ['AdminAccountController', 'store'],

    'GET  /accounts/detail' => ['AdminAccountController', 'detail'],
    'POST /accounts/update' => ['AdminAccountController', 'update'],
    // Correct a mistyped NIC (NIC change, decision C7), audited with masked values.
    'POST /accounts/nic'    => ['AdminAccountController', 'correctNic'],
    // No delete route: accounts are deactivated (soft delete), never removed.
    'POST /accounts/deactivate' => ['AdminAccountController', 'deactivate'],
    'POST /accounts/reactivate' => ['AdminAccountController', 'reactivate'],

    'GET  /accounts'        => ['AdminAccountController', 'index'],

    // Orders: monitor only (no POST route).
    'GET  /orders/detail'       => ['AdminOrderController', 'detail'],
    'GET  /orders'              => ['AdminOrderController', 'index'],

    // Promo code management (Admin only).
    'GET  /promo-codes/detail' => ['AdminPromoCodeController', 'detail'],
    'POST /promo-codes/create' => ['AdminPromoCodeController', 'create'],
    'POST /promo-codes/update' => ['AdminPromoCodeController', 'update'],
    'POST /promo-codes/toggle' => ['AdminPromoCodeController', 'toggle'],
    'POST /promo-codes/delete' => ['AdminPromoCodeController', 'delete'],
    'GET  /promo-codes'        => ['AdminPromoCodeController', 'index'],

    // Prescriptions: view only (no POST route). Only the Pharmacist approves or rejects.
    'GET  /prescriptions/show'  => ['AdminPrescriptionController', 'show'],
    'GET  /prescriptions/file'  => ['AdminPrescriptionController', 'file'],
    'GET  /prescriptions'       => ['AdminPrescriptionController', 'index'],

    // Deliveries: the Admin assigns and monitors.
    'GET  /deliveries/create'          => ['AdminDeliveryController', 'create'],
    'POST /deliveries/assign'          => ['AdminDeliveryController', 'assign'],
    'POST /deliveries/create-pending'  => ['AdminDeliveryController', 'createPending'],
    'GET  /deliveries/detail'          => ['AdminDeliveryController', 'detail'],
    'GET  /deliveries'                 => ['AdminDeliveryController', 'index'],

    // Inventory and suppliers are read-only for Admin; the Inventory
    // Manager adds and edits them and raises purchase orders.
    'GET  /inventory/detail'    => ['AdminInventoryController', 'detail'],
    'GET  /inventory'           => ['AdminInventoryController', 'index'],

    // Purchase orders: Admin only approves or rejects (never creates, edits or receives).
    'POST /purchase-orders/approve' => ['AdminPurchaseOrderController', 'approve'],
    'POST /purchase-orders/reject'  => ['AdminPurchaseOrderController', 'reject'],
    'GET  /purchase-orders'         => ['AdminPurchaseOrderController', 'index'],

    // Audit logs: read only - there is no edit or delete route on purpose.
    'GET  /audit-logs' => ['AdminAuditLogController', 'index'],

    // SMS inbox (demo, read only): the "SMS" one-time codes (NIC change, D10)
    'GET  /sms-inbox'  => ['AdminSmsController', 'index'],

    'GET  /suppliers/detail'    => ['AdminSupplierController', 'detail'],
    'GET  /suppliers'           => ['AdminSupplierController', 'index'],

    // Reports: each one has an HTML page and a CSV download with the same filters.
    'GET  /reports/sales'               => ['AdminReportController', 'sales'],
    'GET  /reports/sales/csv'           => ['AdminReportController', 'salesCsv'],
    'GET  /reports/turnover'            => ['AdminReportController', 'turnover'],
    'GET  /reports/turnover/csv'        => ['AdminReportController', 'turnoverCsv'],
    'GET  /reports/stock-movement'      => ['AdminReportController', 'stockMovement'],
    'GET  /reports/stock-movement/csv'  => ['AdminReportController', 'stockMovementCsv'],
    'GET  /reports/expiry'              => ['AdminReportController', 'expiry'],
    'GET  /reports/expiry/csv'          => ['AdminReportController', 'expiryCsv'],
    'GET  /reports/user-activity'       => ['AdminReportController', 'userActivity'],
    'GET  /reports/user-activity/csv'   => ['AdminReportController', 'userActivityCsv'],
    'GET  /reports/delivery'            => ['AdminReportController', 'delivery'],
    'GET  /reports/delivery/csv'        => ['AdminReportController', 'deliveryCsv'],
    'GET  /reports'                     => ['AdminReportController', 'index'],

    'GET  /settings'            => ['AdminSettingsController', 'index'],
    'POST /settings'            => ['AdminSettingsController', 'update'],

    'GET  /profile'             => ['AdminProfileController', 'index'],
    'POST /profile'             => ['AdminProfileController', 'update'],
    'POST /profile/password'    => ['AdminProfileController', 'changePassword'],

    // Feedback: read, and mark resolved. Nothing is deleted.
    'POST /feedback/resolve'    => ['AdminFeedbackController', 'resolve'],
    'GET  /feedback'            => ['AdminFeedbackController', 'index'],

    // Payment issues (migration 029): refunds due and cash shortfalls.
    'POST /payment-issues/resolve' => ['AdminPaymentIssueController', 'resolve'],
    'GET  /payment-issues'         => ['AdminPaymentIssueController', 'index'],
];
