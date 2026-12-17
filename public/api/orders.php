<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Bootstrap.php';

use SampattuPay\OrderStore;

$store = new OrderStore();

sampattupay_json([
    'ok' => true,
    'orders' => $store->listOrders(),
    'webhookLogs' => $store->listWebhookLogs(),
]);
