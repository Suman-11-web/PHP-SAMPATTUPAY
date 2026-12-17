<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Bootstrap.php';

use SampattuPay\OrderStore;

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

$statusLower = strtolower(trim((string) ($body['status'] ?? '')));
$nextStatus = ($order['paymentStatus'] === 'PAID' || $statusLower === 'approved' || $statusLower === 'paid')
    ? 'PAID'
    : 'UNDER_REVIEW';

$order['paymentStatus'] = $nextStatus;
if (!empty($body['referenceCode'])) {
    $order['payloomReference'] = (string) $body['referenceCode'];
}
if (!empty($body['utr'])) {
    $order['utr'] = (string) $body['utr'];
}
if (!empty($body['payerName'])) {
    $order['payerName'] = (string) $body['payerName'];
}
if (!empty($body['upiApp'])) {
    $order['upiApp'] = (string) $body['upiApp'];
}
if (!empty($body['receiptUrl'])) {
    $order['receiptUrl'] = (string) $body['receiptUrl'];
}
$order['updatedAt'] = gmdate('c');

$store->saveOrder($order);

sampattupay_json(['ok' => true, 'order' => $order]);
