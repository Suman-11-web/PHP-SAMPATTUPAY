<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Bootstrap.php';

use SampattuPay\Catalog;
use SampattuPay\Env;
use SampattuPay\OrderStore;
use SampattuPay\SampattuPayClient;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    sampattupay_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$body = sampattupay_read_json_body();
$rawItems = $body['items'] ?? [];
if (!is_array($rawItems) || count($rawItems) === 0) {
    sampattupay_json(['ok' => false, 'error' => 'Cart is empty.'], 400);
}

$resolvedItems = [];
foreach ($rawItems as $item) {
    if (!is_array($item) || empty($item['slug'])) {
        continue;
    }
    $product = Catalog::findBySlug((string) $item['slug']);
    if ($product === null) {
        sampattupay_json(['ok' => false, 'error' => 'Unknown product: ' . (string) $item['slug']], 400);
    }
    $qty = max(1, min(20, (int) ($item['quantity'] ?? 1)));
    $resolvedItems[] = [
        'slug' => (string) $product['slug'],
        'name' => (string) $product['name'],
        'price' => (float) $product['price'],
        'quantity' => $qty,
        'isDigital' => (bool) $product['isDigital'],
    ];
}

if (count($resolvedItems) === 0) {
    sampattupay_json(['ok' => false, 'error' => 'No valid items in cart.'], 400);
}

$includeBump = !empty($body['includeOrderBump']);
$promoCode = strtoupper(trim((string) ($body['promoCode'] ?? '')));
$totals = Catalog::calculateTotals($resolvedItems, $includeBump, $promoCode);

$orderId = 'ORD-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
$nowIso = gmdate('c');
$storeName = Env::get('SAMPATTUPAY_STORE_NAME', 'SampattuPay PHP Store');
$apiKey = Env::get('SAMPATTUPAY_API_KEY', 'pk_test_replace_with_your_gateway_key');
$sdkUrl = Env::get('SAMPATTUPAY_SDK_URL', 'https://payloom.pythonanywhere.com/payment.js');

$order = [
    'orderId' => $orderId,
    'customerName' => substr(trim((string) ($body['customerName'] ?? 'Guest Customer')), 0, 120),
    'customerEmail' => substr(trim((string) ($body['customerEmail'] ?? 'customer@example.com')), 0, 160),
    'customerPhone' => substr(trim((string) ($body['customerPhone'] ?? '9876543210')), 0, 32),
    'shippingAddress' => substr(trim((string) ($body['shippingAddress'] ?? 'Bengaluru, India')), 0, 300),
    'items' => array_map(
        static fn (array $i): array => [
            'slug' => $i['slug'],
            'name' => $i['name'],
            'price' => $i['price'],
            'quantity' => $i['quantity'],
        ],
        $resolvedItems
    ),
    'includeOrderBump' => $includeBump,
    'promoCode' => $promoCode,
    'totals' => $totals,
    'paymentStatus' => 'PENDING',
    'payloomReference' => '',
    'utr' => '',
    'payerName' => '',
    'upiApp' => '',
    'receiptUrl' => '',
    'createdAt' => $nowIso,
    'updatedAt' => $nowIso,
];

$gatewaySession = null;
if (Env::isLiveKeyConfigured()) {
    $client = new SampattuPayClient();
    $res = $client->createCheckoutSession([
        'orderId' => $orderId,
        'amount' => $totals['total'],
        'title' => "{$storeName} · {$orderId}",
        'customerName' => $order['customerName'],
        'customerEmail' => $order['customerEmail'],
        'customerPhone' => $order['customerPhone'],
    ]);
    if ($res['ok']) {
        $gatewaySession = $res['data'];
        if (!empty($res['data']['reference_code'])) {
            $order['payloomReference'] = (string) $res['data']['reference_code'];
        }
    }
}

$store = new OrderStore();
$store->saveOrder($order);

sampattupay_json([
    'ok' => true,
    'order' => $order,
    'gatewaySession' => $gatewaySession,
    'modalConfig' => [
        'apiKey' => $apiKey,
        'sdkUrl' => $sdkUrl,
        'amount' => $totals['total'],
        'title' => "{$storeName} · {$orderId}",
        'orderId' => $orderId,
        'customerName' => $order['customerName'],
    ],
], 201);
