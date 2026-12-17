<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Bootstrap.php';

use SampattuPay\Env;
use SampattuPay\OrderStore;
use SampattuPay\WebhookVerifier;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    sampattupay_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

// Read the exact raw request body BEFORE JSON decoding so HMAC-SHA256 matches byte-for-byte.
$rawBody = file_get_contents('php://input');
if ($rawBody === false) {
    $rawBody = '';
}

$sigV2 = (string) ($_SERVER['HTTP_X_PAYLOOM_SIGNATURE_V2'] ?? '');
$sigV1 = (string) ($_SERVER['HTTP_X_PAYLOOM_SIGNATURE'] ?? '');
$timestamp = (string) ($_SERVER['HTTP_X_PAYLOOM_TIMESTAMP'] ?? '');
$headerEvent = (string) ($_SERVER['HTTP_X_PAYLOOM_EVENT'] ?? '');
$headerEventId = (string) ($_SERVER['HTTP_X_PAYLOOM_EVENT_ID'] ?? '');

$secret = Env::get('SAMPATTUPAY_WEBHOOK_SECRET', '');
$tolerance = Env::getInt('SAMPATTUPAY_WEBHOOK_TOLERANCE', 300);

$verification = WebhookVerifier::verify($rawBody, $secret, $sigV2, $timestamp, $sigV1, $tolerance);

$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    $payload = [];
}

$eventName = (string) ($payload['event'] ?? $headerEvent ?: 'unknown');
$eventId = (string) ($payload['event_id'] ?? $headerEventId ?: ('evt_' . substr(hash('sha256', $rawBody), 0, 12)));
$orderId = (string) ($payload['order_id'] ?? $payload['data']['order_id'] ?? 'unknown');

$store = new OrderStore();

if (!$verification['valid']) {
    $store->appendWebhookLog([
        'id' => bin2hex(random_bytes(6)),
        'eventId' => $eventId,
        'eventName' => $eventName,
        'orderId' => $orderId,
        'signatureValid' => false,
        'signatureVersion' => $verification['version'],
        'httpStatus' => 401,
        'note' => $verification['reason'],
        'createdAt' => gmdate('c'),
    ]);
    sampattupay_json(['ok' => false, 'error' => $verification['reason']], 401);
}

// Idempotent delivery deduplication
if ($store->hasProcessedEvent($eventId)) {
    $store->appendWebhookLog([
        'id' => bin2hex(random_bytes(6)),
        'eventId' => $eventId,
        'eventName' => $eventName,
        'orderId' => $orderId,
        'signatureValid' => true,
        'signatureVersion' => $verification['version'],
        'httpStatus' => 200,
        'note' => 'Duplicate event_id ignored idempotently.',
        'createdAt' => gmdate('c'),
    ]);
    sampattupay_json(['ok' => true, 'duplicate' => true, 'eventId' => $eventId]);
}

$order = $orderId !== 'unknown' ? $store->getOrder($orderId) : null;
$note = 'Verified webhook received (no matching local order).';

if ($order !== null) {
    $evLower = strtolower($eventName);
    if (in_array($evLower, ['payment.approved', 'payment.paid', 'payment.succeeded'], true)) {
        $order['paymentStatus'] = 'PAID';
        $order['payloomReference'] = (string) ($payload['reference_code'] ?? $payload['data']['reference_code'] ?? $order['payloomReference']);
        $order['utr'] = (string) ($payload['utr'] ?? $payload['data']['utr'] ?? $order['utr']);
        $order['payerName'] = (string) ($payload['payer_name'] ?? $payload['data']['payer_name'] ?? $order['payerName']);
        $order['upiApp'] = (string) ($payload['upi_app'] ?? $payload['data']['upi_app'] ?? $order['upiApp']);
        $order['updatedAt'] = gmdate('c');
        $store->saveOrder($order);
        $note = "Order {$orderId} marked PAID (UTR {$order['utr']}).";
    } elseif (in_array($evLower, ['payment.failed', 'payment.expired', 'payment.rejected'], true)) {
        if ($order['paymentStatus'] !== 'PAID') {
            $order['paymentStatus'] = 'FAILED';
            $order['updatedAt'] = gmdate('c');
            $store->saveOrder($order);
        }
        $note = "Order {$orderId} marked FAILED ({$eventName}).";
    }
}

$store->markEventProcessed($eventId);
$store->appendWebhookLog([
    'id' => bin2hex(random_bytes(6)),
    'eventId' => $eventId,
    'eventName' => $eventName,
    'orderId' => $orderId,
    'signatureValid' => true,
    'signatureVersion' => $verification['version'],
    'httpStatus' => 200,
    'note' => $note,
    'createdAt' => gmdate('c'),
]);

sampattupay_json([
    'ok' => true,
    'eventId' => $eventId,
    'orderId' => $orderId,
    'signatureVersion' => $verification['version'],
    'note' => $note,
]);
