<?php
/**
 * Customer routes.  Owner: Mithun.
 *
 * Paths here are written WITHOUT the /customer segment - config/routes.php
 * adds it. So 'GET /cart' below is reachable at /customer/cart.
 *
 * Guests (not logged in) can open the landing page, catalog, search,
 * product pages and alternatives - see CustomerGuestAccess. The cart
 * and "Notify me" need a login.
 * Every other page needs a signed-in Customer and sends guests to the
 * login page, then back here.
 */
return [

    // --- Dashboard ---
    'GET  /'                    => ['CustomerDashboardController', 'index'],
    'GET  /dashboard'           => ['CustomerDashboardController', 'index'],

    // --- Public landing page (also shown at the site root for guests) ---
    'GET  /home'                => ['CustomerHomeController', 'index'],

    // --- Catalog / Search ---
    'GET  /catalog'              => ['CustomerCatalogController', 'index'],
    'GET  /search'               => ['CustomerCatalogController', 'search'],
    'GET  /alternate/{id}'       => ['CustomerCatalogController', 'alternate'],

    // --- Product ---
    'GET  /product/{id}'         => ['CustomerProductController', 'show'],

    // --- "Notify me when available" (login required) ---
    'POST /stock-request'        => ['CustomerStockRequestController', 'store'],

    // --- Cart (login required) ---
    'GET  /cart/resume'           => ['CustomerCartController', 'resume'],
    'GET  /cart'                  => ['CustomerCartController', 'index'],
    'POST /cart/add'              => ['CustomerCartController', 'add'],
    'POST /cart/update'           => ['CustomerCartController', 'update'],
    'POST /cart/remove'           => ['CustomerCartController', 'remove'],
    'POST /cart/apply-promo'      => ['CustomerCartController', 'applyPromo'],
    'POST /cart/clear'            => ['CustomerCartController', 'clear'],

    // --- Checkout ---
    'GET  /checkout'              => ['CustomerCheckoutController', 'index'],
    'POST /checkout/place-order'  => ['CustomerCheckoutController', 'placeOrder'],
    'POST /checkout/add-address'  => ['CustomerCheckoutController', 'addAddress'],

    // --- Orders (every id is checked against the logged-in customer) ---
    'GET  /order/confirmation/{id}'     => ['CustomerOrderController', 'confirmation'],
    'GET  /orders'                      => ['CustomerOrderController', 'index'],
    'GET  /orders/receipt/{id}'         => ['CustomerOrderController', 'receipt'],
    'GET  /orders/counter/{id}'         => ['CustomerOrderController', 'counter'],   // own counter purchase (NIC change, D11)
    'GET  /orders/{id}'                 => ['CustomerOrderController', 'show'],
    'POST /orders/reschedule/{id}'      => ['CustomerOrderController', 'reschedule'],
    'POST /orders/pickup-code/{id}'     => ['CustomerOrderController', 'renewPickupCode'],
    'POST /orders/cancel/{id}'          => ['CustomerOrderController', 'cancel'],
    'POST /orders/confirm-receipt/{id}' => ['CustomerOrderController', 'confirmReceipt'],
    'POST /orders/reorder/{id}'         => ['CustomerOrderController', 'reorder'],

    // --- PayHere sandbox (online payment) ---
    // notify is called by PayHere's server: no login, no CSRF; the md5sig
    // signature is the protection (CustomerPaymentController::notify).
    'POST /payhere/notify'      => ['CustomerPaymentController', 'notify'],
    'GET  /payhere/pay/{id}'    => ['CustomerPaymentController', 'pay'],
    'GET  /payhere/return/{id}' => ['CustomerPaymentController', 'returned'],
    'GET  /payhere/cancel/{id}' => ['CustomerPaymentController', 'cancelled'],

    // --- Prescriptions (every id is checked against the logged-in customer) ---
    'GET  /prescriptions'            => ['CustomerPrescriptionController', 'index'],
    'GET  /prescription/upload'      => ['CustomerPrescriptionController', 'uploadForm'],
    'POST /prescription/upload'      => ['CustomerPrescriptionController', 'upload'],
    'GET  /prescription/status/{id}' => ['CustomerPrescriptionController', 'show'],
    'GET  /prescription/file/{id}'   => ['CustomerPrescriptionController', 'file'],
    'POST /prescription/order/{id}'  => ['CustomerPrescriptionController', 'orderItems'],

    // --- Profile ---
    'GET  /profile'                => ['CustomerProfileController', 'show'],
    'POST /profile/update'         => ['CustomerProfileController', 'update'],
    'POST /profile/password'       => ['CustomerProfileController', 'changePassword'],

    // Family members: the four CRUD operations for this module.
    // READ one, then CREATE, UPDATE, DELETE.
    'GET  /profile/member/{id}'         => ['CustomerProfileController', 'editMember'],
    'POST /profile/add-member'          => ['CustomerProfileController', 'addFamilyMember'],
    'POST /profile/update-member/{id}'  => ['CustomerProfileController', 'updateFamilyMember'],
    'POST /profile/delete-member/{id}'  => ['CustomerProfileController', 'deleteFamilyMember'],

    // Allergies and chronic conditions, recorded against one family member.
    'POST /profile/member/{id}/add-flag' => ['CustomerProfileController', 'addMemberFlag'],
    'POST /profile/delete-flag'          => ['CustomerProfileController', 'deleteMemberFlag'],

    // Shortcuts for the account holder's own health profile card. They write
    // to the 'Self' family member, so there is only one place the data lives.
    'POST /profile/add-allergy'    => ['CustomerProfileController', 'addAllergy'],
    'POST /profile/add-condition'  => ['CustomerProfileController', 'addCondition'],

    // Addresses: create, update, delete, and choosing the default.
    'POST /profile/add-address'          => ['CustomerProfileController', 'addAddress'],
    'POST /profile/update-address/{id}'  => ['CustomerProfileController', 'updateAddress'],
    'POST /profile/delete-address/{id}'  => ['CustomerProfileController', 'deleteAddress'],
    'POST /profile/default-address/{id}' => ['CustomerProfileController', 'setDefaultAddress'],

    // --- Settings (only what customer_settings stores) ---
    'GET  /settings'               => ['CustomerSettingsController', 'index'],
    'POST /settings/notifications' => ['CustomerSettingsController', 'saveNotifications'],

    // --- Notifications (notifications table, own rows only) ---
    'GET  /notifications'           => ['CustomerNotificationController', 'index'],
    'POST /notifications/read-all'  => ['CustomerNotificationController', 'markAllRead'],
    'POST /notifications/read/{id}' => ['CustomerNotificationController', 'markRead'],

    // --- Feedback and complaints ---
    'GET  /feedback'                => ['CustomerFeedbackController', 'index'],
    'POST /feedback'                => ['CustomerFeedbackController', 'store'],

];
