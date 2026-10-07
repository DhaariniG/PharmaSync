<?php
/**
 * Inventory Manager routes.  Owner: Zaidh.
 *
 * Paths are written WITHOUT the /InventoryManager segment - config/routes.php adds
 * it. So 'GET /dashboard' below is reachable at /InventoryManager/dashboard.
 *
 * Rules:
 *   - Controllers are FLAT in app/controllers/ and named
 *     InventoryManager<Feature>Controller.php
 *   - Views go in app/views/InventoryManager/<feature>/<page>.php
 *   - Stylesheets go in public/assets/css/InventoryManager/
 *   - Longer paths first: the first matching route wins.
 */
return [

    'GET  /'          => ['InventoryManagerDashboardController', 'index'],
    'GET  /dashboard' => ['InventoryManagerDashboardController', 'index'],

    // Stock & batches ('/batches/create' is listed before '/batches')
    'GET  /batches/create'      => ['InventoryManagerBatchController', 'create'],
    'GET  /batches/{id}/adjust' => ['InventoryManagerBatchController', 'adjust'],
    'POST /batches/{id}/adjust' => ['InventoryManagerBatchController', 'saveAdjustment'],
    'POST /batches'             => ['InventoryManagerBatchController', 'store'],
    'GET  /batches'             => ['InventoryManagerBatchController', 'index'],

    // Suppliers (no delete route: a supplier is deactivated, never removed)
    'GET  /suppliers/create'          => ['InventoryManagerSupplierController', 'create'],
    'GET  /suppliers/{id}/edit'       => ['InventoryManagerSupplierController', 'edit'],
    'POST /suppliers/{id}/update'     => ['InventoryManagerSupplierController', 'update'],
    'POST /suppliers/{id}/deactivate' => ['InventoryManagerSupplierController', 'deactivate'],
    'POST /suppliers/{id}/reactivate' => ['InventoryManagerSupplierController', 'reactivate'],
    'POST /suppliers'                 => ['InventoryManagerSupplierController', 'store'],
    'GET  /suppliers'                 => ['InventoryManagerSupplierController', 'index'],

    // Supplier returns
    'GET  /supplier-returns/create' => ['InventoryManagerSupplierReturnController', 'create'],
    'POST /supplier-returns'        => ['InventoryManagerSupplierReturnController', 'store'],
    'GET  /supplier-returns'        => ['InventoryManagerSupplierReturnController', 'index'],

    // Purchase orders (approve / reject is in the Admin module)
    'GET  /purchase-orders/create'       => ['InventoryManagerPurchaseOrderController', 'create'],
    'POST /purchase-orders/{id}/cancel'  => ['InventoryManagerPurchaseOrderController', 'cancel'],
    'GET  /purchase-orders/{id}/receive' => ['InventoryManagerPurchaseOrderController', 'receiveForm'],
    'POST /purchase-orders/{id}/receive' => ['InventoryManagerPurchaseOrderController', 'receive'],
    'POST /purchase-orders'              => ['InventoryManagerPurchaseOrderController', 'store'],
    'GET  /purchase-orders'              => ['InventoryManagerPurchaseOrderController', 'index'],

    // Out-of-stock "notify me" requests from customers
    'POST /stock-requests/{id}/resolve' => ['InventoryManagerStockRequestController', 'resolve'],
    'GET  /stock-requests'              => ['InventoryManagerStockRequestController', 'index'],

    // Alerts
    'GET  /low-stock'     => ['InventoryManagerAlertController', 'lowStock'],
    'GET  /expiry-alerts' => ['InventoryManagerAlertController', 'expiry'],

    // Activity
    'GET  /stock-movements' => ['InventoryManagerStockMovementController', 'index'],

    // Reports: each one has an HTML page and a CSV download with the same filters
    'GET  /reports/inventory/csv'      => ['InventoryManagerReportController', 'inventoryCsv'],
    'GET  /reports/inventory'          => ['InventoryManagerReportController', 'inventory'],
    'GET  /reports/expiry/csv'         => ['InventoryManagerReportController', 'expiryCsv'],
    'GET  /reports/expiry'             => ['InventoryManagerReportController', 'expiry'],
    'GET  /reports/stock-movement/csv' => ['InventoryManagerReportController', 'stockMovementCsv'],
    'GET  /reports/stock-movement'     => ['InventoryManagerReportController', 'stockMovement'],
    'GET  /reports'                    => ['InventoryManagerReportController', 'index'],

    // Own profile
    'POST /profile/password' => ['InventoryManagerProfileController', 'changePassword'],
    'POST /profile'          => ['InventoryManagerProfileController', 'update'],
    'GET  /profile'          => ['InventoryManagerProfileController', 'index'],

    // Notifications (read only here; other modules create them)
    'POST /notifications/read-all'  => ['InventoryManagerNotificationController', 'markAllRead'],
    'POST /notifications/{id}/read' => ['InventoryManagerNotificationController', 'markRead'],
    'GET  /notifications'           => ['InventoryManagerNotificationController', 'index'],

    // Medicines (real database CRUD). Most specific paths first:
    // '/medicines/create' must come before '/medicines/{id}/...'.
    'GET  /medicines/create'        => ['InventoryManagerMedicineController', 'create'],
    // No delete route: a medicine is deactivated (soft delete), never removed.
    'GET  /medicines/{id}/edit'       => ['InventoryManagerMedicineController', 'edit'],
    'POST /medicines/{id}/update'     => ['InventoryManagerMedicineController', 'update'],
    'POST /medicines/{id}/deactivate' => ['InventoryManagerMedicineController', 'deactivate'],
    'POST /medicines/{id}/reactivate' => ['InventoryManagerMedicineController', 'reactivate'],
    'POST /medicines'                 => ['InventoryManagerMedicineController', 'store'],
    'GET  /medicines'                 => ['InventoryManagerMedicineController', 'index'],

];
