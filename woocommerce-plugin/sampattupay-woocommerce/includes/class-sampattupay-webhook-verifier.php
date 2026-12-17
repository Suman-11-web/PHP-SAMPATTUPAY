<?php

declare(strict_types=1);

if (!defined('ABSPATH') && !defined('SAMPATTUPAY_UNIT_TEST')) {
    exit;
}

/**
 * Standalone timing-safe HMAC-SHA256 webhook verifier for WooCommerce.
 */
final class SampattuPay_WC_Webhook_Verifier
{
    /**
     * @return array{valid: bool, version: string, reason: string}
     */
    public static function verify(
        string $rawBody,
        string $secret,
        string $signatureV2 = '',
        string $timestamp = '',
        string $signatureV1 = '',
        int $toleranceSeconds = 300,
        ?int $nowSeconds = null
    ): array {
        if ($secret === '') {
            return ['valid' => false, 'version' => 'none', 'reason' => 'Webhook signing secret is not configured.'];
        }

        $now = $nowSeconds ?? time();
        $cleanV2 = strtolower(trim($signatureV2));
        $cleanTs = trim($timestamp);
        $cleanV1 = strtolower(trim($signatureV1));

        if ($cleanV2 !== '' && $cleanTs !== '') {
            if (!ctype_digit($cleanTs)) {
                return ['valid' => false, 'version' => 'v2', 'reason' => 'Invalid X-PayLoom-Timestamp header.'];
            }
            if (abs($now - (int) $cleanTs) > $toleranceSeconds) {
                return ['valid' => false, 'version' => 'v2', 'reason' => 'Timestamp outside replay window.'];
            }
            $expectedV2 = hash_hmac('sha256', "{$cleanTs}.{$rawBody}", $secret);
            if (hash_equals($expectedV2, $cleanV2)) {
                return ['valid' => true, 'version' => 'v2', 'reason' => 'Verified via X-PayLoom-Signature-V2.'];
            }
            return ['valid' => false, 'version' => 'v2', 'reason' => 'V2 HMAC signature mismatch.'];
        }

        if ($cleanV1 !== '') {
            $expectedV1 = hash_hmac('sha256', $rawBody, $secret);
            if (hash_equals($expectedV1, $cleanV1)) {
                return ['valid' => true, 'version' => 'v1', 'reason' => 'Verified via X-PayLoom-Signature (V1).'];
            }
            return ['valid' => false, 'version' => 'v1', 'reason' => 'V1 HMAC signature mismatch.'];
        }

        return ['valid' => false, 'version' => 'none', 'reason' => 'Missing webhook signature headers.'];
    }
}
