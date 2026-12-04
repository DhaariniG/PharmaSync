<?php
/**
 * Pharmacist routes.  Owner: Pharmacist module owner.
 *
 * Paths are written WITHOUT the /pharmacist segment - config/routes.php adds
 * it. So 'GET /dashboard' below is reachable at /pharmacist/dashboard.
 *
 * Rules:
 *   - Controllers are FLAT in app/controllers/ and named
 *     Pharmacist<Feature>Controller.php
 *   - Views go in app/views/pharmacist/<feature>/<page>.php
 *   - Stylesheets go in public/assets/css/Pharmacist/
 *   - Longer paths first: the first matching route wins.
 */
return [

    'GET  /'          => ['PharmacistDashboardController', 'index'],
    'GET  /dashboard' => ['PharmacistDashboardController', 'index'],

    // Counter (physical) sales
    'GET  /sales/{id}/completed' => ['PharmacistSaleController', 'completed'],  // saleCompleted
    'GET  /sales/{id}/details'   => ['PharmacistSaleController', 'details'],
    'GET  /sales/{id}/bill'      => ['PharmacistSaleController', 'show'],       // viewBill
    'GET  /sales/{id}/edit'      => ['PharmacistSaleController', 'edit'],       // editSale
    'POST /sales/{id}/update'    => ['PharmacistSaleController', 'update'],     // updateSale
    'POST /sales/{id}/cancel'    => ['PharmacistSaleController', 'cancel'],     // cancelSale
    'POST /sales/check-nic'      => ['PharmacistSaleController', 'checkNic'],   // "Check NIC" (NIC change, D5)
    'POST /sales'                => ['PharmacistSaleController', 'store'],      // addSale

    // Customers: records and online access (NIC change, D6a)
    'GET  /customers/{id}/upgraded' => ['PharmacistCustomerController', 'upgraded'],
    'POST /customers/{id}/upgrade'  => ['PharmacistCustomerController', 'upgrade'],
    'POST /customers/{id}/update'   => ['PharmacistCustomerController', 'update'],
    'GET  /customers/{id}'          => ['PharmacistCustomerController', 'show'],
    'POST /customers'               => ['PharmacistCustomerController', 'store'],
    'GET  /customers'               => ['PharmacistCustomerController', 'index'],
    'GET  /sales'                => ['PharmacistSaleController', 'create'],     // sales

    // History (counter sales + online prescriptions)
    'GET  /history' => ['PharmacistHistoryController', 'index'],                // history

    // Prescriptions: queue, review, items, substitute (Alternative Review), decision
    'GET  /prescriptions/{id}/items/{item}/substitute'       => ['PharmacistPrescriptionController', 'substituteForm'],
    'POST /prescriptions/{id}/items/{item}/substitute'       => ['PharmacistPrescriptionController', 'setSubstitute'],
    'POST /prescriptions/{id}/items/{item}/clear-substitute' => ['PharmacistPrescriptionController', 'clearSubstitute'],
    'POST /prescriptions/{id}/items/{item}/remove'           => ['PharmacistPrescriptionController', 'removeItem'],
    'POST /prescriptions/{id}/items'                         => ['PharmacistPrescriptionController', 'addItem'],
    'POST /prescriptions/{id}/approve'                       => ['PharmacistPrescriptionController', 'approve'],
    'POST /prescriptions/{id}/reject'                        => ['PharmacistPrescriptionController', 'reject'],
    'GET  /prescriptions/{id}/file'                          => ['PharmacistPrescriptionController', 'file'],
    'GET  /prescriptions/{id}'                               => ['PharmacistPrescriptionController', 'show'],
    'GET  /prescriptions'                                    => ['PharmacistPrescriptionController', 'index'],

    // Medicines (read only)
    'GET  /medicines' => ['PharmacistMedicineController', 'index'],

    // Notifications (own rows only)
    'POST /notifications/read-all'  => ['PharmacistNotificationController', 'markAllRead'],
    'POST /notifications/{id}/read' => ['PharmacistNotificationController', 'markRead'],
    'GET  /notifications'           => ['PharmacistNotificationController', 'index'],

    // Online orders: review, FEFO preparing, ready, handover, invoice
    'POST /orders/{id}/items/{item}/reduce' => ['PharmacistOrderController', 'reduceLine'],
    'POST /orders/{id}/items/{item}/remove' => ['PharmacistOrderController', 'removeLine'],
    'POST /orders/{id}/approve'             => ['PharmacistOrderController', 'approve'],
    'POST /orders/{id}/reject'              => ['PharmacistOrderController', 'reject'],
    'POST /orders/{id}/prepare'             => ['PharmacistOrderController', 'startPreparing'],
    'POST /orders/{id}/ready'               => ['PharmacistOrderController', 'markReady'],
    'POST /orders/{id}/handover'            => ['PharmacistOrderController', 'handover'],
    'POST /orders/{id}/repick'              => ['PharmacistOrderController', 'repick'],
    'POST /orders/{id}/cancel-packed'       => ['PharmacistOrderController', 'cancelPacked'],
    'GET  /orders/{id}/invoice'             => ['PharmacistOrderController', 'invoice'],
    'GET  /orders/{id}'                     => ['PharmacistOrderController', 'show'],
    'GET  /orders'                          => ['PharmacistOrderController', 'index'],
    'GET  /pickup'                          => ['PharmacistOrderController', 'pickup'],

    // Delivery issues reported by Delivery Partners (read only, no POST route)
    'GET  /delivery-issues' => ['PharmacistDeliveryIssueController', 'index'],

    // Sales report (read only): HTML page and CSV download with the same filters
    'GET  /reports/sales/csv' => ['PharmacistReportController', 'salesCsv'],
    'GET  /reports/sales'     => ['PharmacistReportController', 'sales'],

    // Profile & settings (shared User model)
    'POST /settings/profile'  => ['PharmacistSettingsController', 'update'],
    'POST /settings/password' => ['PharmacistSettingsController', 'changePassword'],
    'GET  /settings'          => ['PharmacistSettingsController', 'index'],

];