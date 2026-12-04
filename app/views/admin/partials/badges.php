<?php
/**
 * Badge colours for status words, shared by the Orders, Deliveries,
 * Prescriptions, Dashboard and Feedback views. Display only: status => CSS class.
 * A view includes this file and prints
 *   <span class="badge <?= $orderBadge[$status] ?? 'badge-gray' ?>">
 */
$orderBadge = [
    Status::ORDER_PENDING_REVIEW     => 'badge-amber',
    Status::ORDER_APPROVED           => 'badge-cyan',
    Status::ORDER_PREPARING          => 'badge-cyan',
    Status::ORDER_READY_FOR_DISPATCH => 'badge-teal',
    Status::ORDER_READY_FOR_PICKUP   => 'badge-teal',
    Status::ORDER_DISPATCHED         => 'badge-teal',
    Status::ORDER_DELIVERED          => 'badge-green',
    Status::ORDER_COMPLETED          => 'badge-green',
    Status::ORDER_REJECTED           => 'badge-red',
    Status::ORDER_CANCELLED          => 'badge-gray',
];

$deliveryBadge = [
    Status::DELIVERY_PENDING    => 'badge-amber',
    Status::DELIVERY_ASSIGNED   => 'badge-cyan',
    Status::DELIVERY_ACCEPTED   => 'badge-cyan',
    Status::DELIVERY_IN_TRANSIT => 'badge-teal',
    Status::DELIVERY_DELIVERED  => 'badge-green',
    Status::DELIVERY_FAILED     => 'badge-red',
    Status::DELIVERY_CANCELLED  => 'badge-gray',
];

$paymentBadge = [
    Status::PAYMENT_PENDING    => 'badge-amber',
    Status::PAYMENT_SUCCESSFUL => 'badge-green',
    Status::PAYMENT_FAILED     => 'badge-red',
    Status::PAYMENT_REFUNDED   => 'badge-gray',
];

$rxBadge = [
    Status::RX_PENDING  => 'badge-amber',
    Status::RX_APPROVED => 'badge-green',
    Status::RX_PREPARED => 'badge-teal',
    Status::RX_REJECTED => 'badge-red',
];

$feedbackBadge = [
    Status::FEEDBACK_PENDING  => 'badge-amber',
    Status::FEEDBACK_RESOLVED => 'badge-green',
];

/** 'Ready_for_dispatch' -> 'Ready for dispatch' for display. */
$statusText = function (?string $value): string {
    return str_replace('_', ' ', (string) $value);
};
