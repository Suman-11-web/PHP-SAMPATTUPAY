<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Bootstrap.php';

use SampattuPay\OrderStore;

$orderId = trim((string) ($_GET['order_id'] ?? ''));
if ($orderId === '') {
    sampattupay_json(['ok' => false, 'error' => 'Missing order_id parameter.'], 400);
}

$store = new OrderStore();
$order = $store->getOrder($orderId);
if ($order === null) {
    sampattupay_json(['ok' => false, 'error' => 'Order not found.'], 404);
}

sampattupay_json([
    'ok' => true,
    'orderId' => $order['orderId'],
    'paymentStatus' => $order['paymentStatus'],
    'total' => $order['totals']['total'] ?? 0,
    'payloomReference' => $order['payloomReference'] ?? '',
    'utr' => $order['utr'] ?? '',
    'upiApp' => $order['upiApp'] ?? '',
    'updatedAt' => $order['updatedAt'] ?? '',
]);
