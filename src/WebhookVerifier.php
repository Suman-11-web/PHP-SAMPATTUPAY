<?php

declare(strict_types=1);

namespace SampattuPay;

/**
 * Timing-safe HMAC-SHA256 webhook signature verifier using PHP's native hash_equals().
 * Supports:
 *  - V2: X-PayLoom-Signature-V2 = HMAC-SHA256(secret, "{timestamp}.{rawBody}") with replay-window protection
 *  - V1: X-PayLoom-Signature    = HMAC-SHA256(secret, "{rawBody}") legacy fallback
 */
final class WebhookVerifier
{
    /**
     * @return array{timestamp: string, signatureV1: string, signatureV2: string}
     */
    public static function signPayload(string $rawBody, string $secret, ?int $timestamp = null): array
    {
        $ts = (string) ($timestamp ?? time());
        $v1 = hash_hmac('sha256', $rawBody, $secret);
        $v2 = hash_hmac('sha256', "{$ts}.{$rawBody}", $secret);

        return [
            'timestamp' => $ts,
            'signatureV1' => $v1,
            'signatureV2' => $v2,
        ];
    }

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
            return [
                'valid' => false,
                'version' => 'none',
                'reason' => 'SAMPATTUPAY_WEBHOOK_SECRET is not configured.',
            ];
        }

        $now = $nowSeconds ?? time();
        $cleanV2 = strtolower(trim($signatureV2));
        $cleanTs = trim($timestamp);
        $cleanV1 = strtolower(trim($signatureV1));

        if ($cleanV2 !== '' && $cleanTs !== '') {
            if (!ctype_digit($cleanTs)) {
                return [
                    'valid' => false,
                    'version' => 'v2',
                    'reason' => 'Invalid X-PayLoom-Timestamp header.',
                ];
            }

            $tsInt = (int) $cleanTs;
            if (abs($now - $tsInt) > $toleranceSeconds) {
                return [
                    'valid' => false,
                    'version' => 'v2',
                    'reason' => 'Webhook timestamp is outside the allowed replay window.',
                ];
            }

            $expectedV2 = hash_hmac('sha256', "{$cleanTs}.{$rawBody}", $secret);
            if (hash_equals($expectedV2, $cleanV2)) {
                return [
                    'valid' => true,
                    'version' => 'v2',
                    'reason' => 'Verified via X-PayLoom-Signature-V2 (hash_equals).',
                ];
            }

            return [
                'valid' => false,
                'version' => 'v2',
                'reason' => 'X-PayLoom-Signature-V2 mismatch.',
            ];
        }

        if ($cleanV1 !== '') {
            $expectedV1 = hash_hmac('sha256', $rawBody, $secret);
            if (hash_equals($expectedV1, $cleanV1)) {
                return [
                    'valid' => true,
                    'version' => 'v1',
                    'reason' => 'Verified via X-PayLoom-Signature (V1 fallback).',
                ];
            }

            return [
                'valid' => false,
                'version' => 'v1',
                'reason' => 'X-PayLoom-Signature mismatch.',
            ];
        }

        return [
            'valid' => false,
            'version' => 'none',
            'reason' => 'Missing X-PayLoom-Signature-V2 / X-PayLoom-Signature headers.',
        ];
    }
}
