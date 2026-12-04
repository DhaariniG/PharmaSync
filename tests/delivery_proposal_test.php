<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/config.php';
require_once APP_PATH . '/core/Status.php';
require_once APP_PATH . '/core/Model.php';
require_once APP_PATH . '/models/DeliveryPreference.php';
function check(bool $ok, string $label): void { if (!$ok) throw new RuntimeException('FAIL: '.$label); echo 'PASS: '.$label.PHP_EOL; }
$o = ['delivery_method' => Status::METHOD_DELIVERY, 'delivery_type' => 'scheduled', 'status' => Status::ORDER_PENDING_REVIEW, 'delivery_status' => 'pending', 'reschedule_count' => 0];
check(DeliveryPreference::canEdit($o), 'pending editable');
check(DeliveryPreference::canPropose($o), 'first proposal allowed');
check(DeliveryPreference::canPropose(array_replace($o,['reschedule_count'=>1])), 'second proposal allowed');
check(!DeliveryPreference::canPropose(array_replace($o,['reschedule_count'=>2])), 'third proposal blocked');
$p = array_replace($o,['delivery_status'=>'reschedule_proposed','reschedule_count'=>1]);
check(DeliveryPreference::awaitingResponse($p), 'response waiting');
check(!DeliveryPreference::canManage($p), 'pharmacist cannot override outstanding proposal');
check(!DeliveryPreference::canEdit($p), 'customer cannot edit original while proposal pending');
check(!DeliveryPreference::readyToDispatch($p), 'proposal cannot dispatch');
check(!DeliveryPreference::readyToDispatch($o), 'pending scheduled cannot dispatch');
$c = array_replace($o,['delivery_status'=>'confirmed']);
check(DeliveryPreference::readyToDispatch($c), 'confirmed scheduled can dispatch subject to stock');
check(!DeliveryPreference::canEdit($c), 'confirmed not editable');
check(DeliveryPreference::canPropose($c), 'confirmed can receive proposal before dispatch');
check(DeliveryPreference::readyToDispatch(array_replace($o,['delivery_type'=>'asap'])), 'ASAP allowed');
foreach (['cancelled','rescheduled','dispatched','delivered'] as $status) check(!DeliveryPreference::readyToDispatch(array_replace($o,['delivery_status'=>$status])), 'dispatch blocked: '.$status);
foreach ([Status::ORDER_CANCELLED,Status::ORDER_REJECTED,Status::ORDER_DISPATCHED,Status::ORDER_COMPLETED] as $status) check(!DeliveryPreference::awaitingResponse(array_replace($p,['status'=>$status])), 'no response after '.$status);
check(!DeliveryPreference::awaitingResponse(array_replace($p,['delivery_method'=>Status::METHOD_PICKUP])), 'pickup unaffected');
$routes = require CONFIG_PATH . '/routes.php';
check(($routes['POST /customer/orders/delivery-proposal/{id}'] ?? null) === ['CustomerOrderController','respondDeliveryProposal'], 'response POST route');
