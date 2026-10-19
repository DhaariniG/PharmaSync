<?php
/**
 * Delivery Partner routes.  Owner: Delivery Partner module owner.
 *
 * Paths are written WITHOUT the /deliveryPartner segment - config/routes.php adds
 * it. So 'GET /dashboard' below is reachable at /deliveryPartner/dashboard.
 *
 * Rules:
 *   - Controllers are FLAT in app/controllers/ and named
 *     DeliveryPartner<Feature>Controller.php
 *   - Views go in app/views/deliveryPartner/<feature>/<page>.php
 *   - Stylesheets go in public/assets/css/DeliveryPartner/
 *   - Longer paths first: the first matching route wins.
 * Scope is fixed by SPEC decision 14 (no earnings, payouts, documents, support).
 */
return [

    'GET  /'          => ['DeliveryPartnerDashboardController', 'index'],
    'GET  /dashboard' => ['DeliveryPartnerDashboardController', 'index'],

    // My deliveries: list, details, accept, in transit, complete (+ COD), report issue
    'POST /deliveries/{id}/accept'   => ['DeliveryPartnerDeliveryController', 'accept'],
    'POST /deliveries/{id}/status'   => ['DeliveryPartnerDeliveryController', 'updateStatus'],
    'POST /deliveries/{id}/complete' => ['DeliveryPartnerDeliveryController', 'complete'],
    'POST /deliveries/{id}/issue'    => ['DeliveryPartnerDeliveryController', 'reportIssue'],
    'GET  /deliveries/{id}'          => ['DeliveryPartnerDeliveryController', 'show'],
    'GET  /deliveries'               => ['DeliveryPartnerDeliveryController', 'index'],
    'GET  /history'                  => ['DeliveryPartnerDeliveryController', 'history'],

    // Notifications (own rows only)
    'POST /notifications/read-all'  => ['DeliveryPartnerNotificationController', 'markAllRead'],
    'POST /notifications/{id}/read' => ['DeliveryPartnerNotificationController', 'markRead'],
    'GET  /notifications'           => ['DeliveryPartnerNotificationController', 'index'],

    // Profile (shared User model)
    'POST /profile/password' => ['DeliveryPartnerProfileController', 'changePassword'],
    'GET  /profile/edit'     => ['DeliveryPartnerProfileController', 'edit'],
    'POST /profile'          => ['DeliveryPartnerProfileController', 'update'],
    'GET  /profile'          => ['DeliveryPartnerProfileController', 'index'],

];
