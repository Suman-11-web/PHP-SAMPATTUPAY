<?php

declare(strict_types=1);

define('SAMPATTUPAY_UNIT_TEST', true);

require_once dirname(__DIR__) . '/src/Bootstrap.php';
require_once dirname(__DIR__) . '/woocommerce-plugin/sampattupay-woocommerce/includes/class-sampattupay-webhook-verifier.php';

use SampattuPay\Catalog;
use SampattuPay\OrderStore;
use SampattuPay\WebhookVerifier;

$passed = 0;
$failed = 0;

function run_test(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "✔ {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "✘ {$name}: {$e->getMessage()}\n";
    }
}

function assert_same(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        $eStr = var_export($expected, true);
        $aStr = var_export($actual, true);
        throw new RuntimeException(($msg !== '' ? "{$msg} — " : '') . "Expected {$eStr}, got {$aStr}");
    }
}

run_test('verifies valid V2 HMAC-SHA256 signature via hash_equals within replay window', static function (): void {
    $secret = 'whsec_php82_test_secret';
    $rawBody = json_encode(['event_id' => 'evt_1', 'event' => 'payment.approved', 'order_id' => 'ORD-100', 'utr' => '435212345678'], JSON_THROW_ON_ERROR);
    $now = 1766000000;
    $signed = WebhookVerifier::signPayload($rawBody, $secret, $now);

    $res = WebhookVerifier::verify($rawBody, $secret, $signed['signatureV2'], $signed['timestamp'], $signed['signatureV1'], 300, $now + 20);
    assert_same(true, $res['valid']);
    assert_same('v2', $res['version']);

    $wcRes = SampattuPay_WC_Webhook_Verifier::verify($rawBody, $secret, $signed['signatureV2'], $signed['timestamp'], $signed['signatureV1'], 300, $now + 20);
    assert_same(true, $wcRes['valid']);
    assert_same('v2', $wcRes['version']);
});

run_test('rejects tampered payload and stale replay timestamps', static function (): void {
    $secret = 'whsec_php82_test_secret';
    $rawBody = json_encode(['order_id' => 'ORD-101', 'amount' => 1], JSON_THROW_ON_ERROR);
    $now = 1766000000;
    $signed = WebhookVerifier::signPayload($rawBody, $secret, $now);

    $tampered = WebhookVerifier::verify('{"order_id":"ORD-101","amount":9999}', $secret, $signed['signatureV2'], $signed['timestamp'], '', 300, $now + 5);
    assert_same(false, $tampered['valid']);

    $replayed = WebhookVerifier::verify($rawBody, $secret, $signed['signatureV2'], $signed['timestamp'], '', 300, $now + 601);
    assert_same(false, $replayed['valid']);
});

run_test('supports V1 HMAC-SHA256 fallback verification', static function (): void {
    $secret = 'whsec_php82_test_secret';
    $rawBody = '{"event":"payment.approved","order_id":"ORD-V1"}';
    $signed = WebhookVerifier::signPayload($rawBody, $secret);

    $res = WebhookVerifier::verify($rawBody, $secret, '', '', $signed['signatureV1']);
    assert_same(true, $res['valid']);
    assert_same('v1', $res['version']);
});

run_test('calculates digital ₹1 pass with zero shipping and promo + order bump math accurately', static function (): void {
    $digitalTotals = Catalog::calculateTotals([
        ['slug' => 'sampattupay-live-test-pass', 'price' => 1.0, 'quantity' => 1, 'isDigital' => true],
    ]);
    assert_same(0.0, $digitalTotals['shipping'], 'Digital pass should have free shipping');
    assert_same(1.0, $digitalTotals['total']);

    $physicalTotals = Catalog::calculateTotals(
        [['slug' => 'nova-65w-gan-charger', 'price' => 1499.0, 'quantity' => 1, 'isDigital' => false]],
        true,
        'PAYLOOM10'
    );
    assert_same(1598.0, $physicalTotals['subtotal']);
    assert_same(159.8, $physicalTotals['discount']);
    assert_same(0.0, $physicalTotals['shipping']);
    assert_same(1438.2, $physicalTotals['total']);
});

run_test('persists orders atomically and deduplicates processed event IDs', static function (): void {
    $tmpFile = sys_get_temp_dir() . '/sampattupay_php_test_' . bin2hex(random_bytes(4)) . '.json';
    try {
        $store = new OrderStore($tmpFile);
        $store->saveOrder(['orderId' => 'ORD-TEST-1', 'paymentStatus' => 'PENDING', 'createdAt' => gmdate('c')]);
        $fetched = $store->getOrder('ORD-TEST-1');
        assert_same('PENDING', $fetched['paymentStatus'] ?? null);

        assert_same(false, $store->hasProcessedEvent('evt_dup_1'));
        $store->markEventProcessed('evt_dup_1');
        assert_same(true, $store->hasProcessedEvent('evt_dup_1'));
    } finally {
        @unlink($tmpFile);
    }
});

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
