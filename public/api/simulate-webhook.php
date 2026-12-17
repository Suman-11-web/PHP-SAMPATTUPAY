<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Bootstrap.php';

use SampattuPay\Env;
use SampattuPay\OrderStore;
use SampattuPay\WebhookVerifier;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    sampattupay_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$body = sampattupay_read_json_body();
$orderId = trim((string) ($body['orderId'] ?? ''));
if ($orderId === '') {
    sampattupay_json(['ok' => false, 'error' => 'Missing orderId.'], 400);
}

$store = new OrderStore();
$order = $store->getOrder($orderId);
if ($order === null) {
    sampattupay_json(['ok' => false, 'error' => 'Order not found.'], 404);
}

$secret = Env::get('SAMPATTUPAY_WEBHOOK_SECRET', 'whsec_local_php_sandbox_secret');
$eventId = 'evt_sim_' . bin2hex(random_bytes(5));
$utr = '4352' . (string) random_int(10000000, 99999999);
$reference = 'PLM-PHP-' . substr($orderId, -6);

$rawPayload = json_encode([
    'event_id' => $eventId,
    'event' => 'payment.approved',
    'order_id' => $orderId,
    'reference_code' => $reference,
    'utr' => $utr,
    'payer_name' => $order['customerName'] ?? 'Guest Customer',
    'upi_app' => 'PhonePe (HMAC-V2 Simulated)',
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

$rawBody = $rawPayload === false ? '{}' : $rawPayload;
$signed = WebhookVerifier::signPayload($rawBody, $secret);
$check = WebhookVerifier::verify($rawBody, $secret, $signed['signatureV2'], $signed['timestamp'], $signed['signatureV1']);

if (!$check['valid'] || $store->hasProcessedEvent($eventId)) {
    sampattupay_json(['ok' => false, 'error' => $check['reason']], 400);
}

$order['paymentStatus'] = 'PAID';
$order['payloomReference'] = $reference;
$order['utr'] = $utr;
$order['payerName'] = $order['customerName'] ?? 'Guest Customer';
$order['upiApp'] = 'PhonePe (HMAC-V2 Simulated)';
$order['updatedAt'] = gmdate('c');

$store->saveOrder($order);
$store->markEventProcessed($eventId);

$log = [
    'id' => bin2hex(random_bytes(6)),
    'eventId' => $eventId,
    'eventName' => 'payment.approved',
    'orderId' => $orderId,
    'signatureValid' => true,
    'signatureVersion' => $check['version'],
    'httpStatus' => 200,
    'note' => "Order {$orderId} marked PAID via PHP hash_equals V2 simulation",
    'createdAt' => gmdate('c'),
];
$store->appendWebhookLog($log);

sampattupay_json(['ok' => true, 'order' => $order, 'log' => $log]);
