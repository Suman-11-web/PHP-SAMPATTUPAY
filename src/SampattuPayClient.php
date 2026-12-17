<?php

declare(strict_types=1);

namespace SampattuPay;

/**
 * Zero-dependency PHP 8.2 cURL client for SampattuPay Gateway APIs.
 */
final class SampattuPayClient
{
    private string $baseUrl;
    private string $apiKey;
    private int $timeoutSeconds;

    public function __construct(?string $apiKey = null, ?string $baseUrl = null, int $timeoutSeconds = 12)
    {
        $this->apiKey = $apiKey ?? Env::get('SAMPATTUPAY_API_KEY', '');
        $this->baseUrl = rtrim($baseUrl ?? Env::get('SAMPATTUPAY_BASE_URL', 'https://payloom.pythonanywhere.com'), '/');
        $this->timeoutSeconds = $timeoutSeconds;
    }

    /**
     * Requests a server-side checkout session from the SampattuPay gateway via cURL.
     *
     * @param array{orderId: string, amount: float, title: string, customerName: string, customerEmail?: string, customerPhone?: string} $payload
     * @return array{ok: bool, httpStatus: int, data: array<string, mixed>, error: string}
     */
    public function createCheckoutSession(array $payload): array
    {
        return $this->request('POST', '/api/v1/checkout/sessions/', [
            'order_id' => $payload['orderId'],
            'amount' => round($payload['amount'], 2),
            'currency' => 'INR',
            'title' => $payload['title'],
            'customer_name' => $payload['customerName'],
            'customer_email' => $payload['customerEmail'] ?? '',
            'customer_phone' => $payload['customerPhone'] ?? '',
        ]);
    }

    /**
     * Queries live payment status for an order reference via cURL.
     *
     * @return array{ok: bool, httpStatus: int, data: array<string, mixed>, error: string}
     */
    public function getPaymentStatus(string $orderId): array
    {
        return $this->request('GET', '/api/v1/payments/status/?order_id=' . rawurlencode($orderId));
    }

    /**
     * Executes a hardened cURL JSON request with TLS verification and timeouts.
     *
     * @param array<string, mixed>|null $body
     * @return array{ok: bool, httpStatus: int, data: array<string, mixed>, error: string}
     */
    public function request(string $method, string $path, ?array $body = null): array
    {
        if (!function_exists('curl_init')) {
            return [
                'ok' => false,
                'httpStatus' => 0,
                'data' => [],
                'error' => 'PHP ext-curl is not enabled.',
            ];
        }

        $url = $this->baseUrl . $path;
        $ch = curl_init($url);
        if ($ch === false) {
            return [
                'ok' => false,
                'httpStatus' => 0,
                'data' => [],
                'error' => 'Failed to initialize cURL handle.',
            ];
        }

        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            'User-Agent: SampattuPay-PHP-Starter/1.0 (PHP ' . PHP_VERSION . ')',
        ];
        if ($this->apiKey !== '') {
            $headers[] = 'X-API-Key: ' . $this->apiKey;
            $headers[] = 'Authorization: Bearer ' . $this->apiKey;
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];

        if ($body !== null) {
            $encoded = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $options[CURLOPT_POSTFIELDS] = $encoded === false ? '{}' : $encoded;
        }

        curl_setopt_array($ch, $options);

        $raw = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            return [
                'ok' => false,
                'httpStatus' => $httpStatus,
                'data' => [],
                'error' => $curlError !== '' ? $curlError : 'cURL request failed.',
            ];
        }

        $decoded = json_decode((string) $raw, true);
        $data = is_array($decoded) ? $decoded : ['raw' => (string) $raw];

        return [
            'ok' => $httpStatus >= 200 && $httpStatus < 300,
            'httpStatus' => $httpStatus,
            'data' => $data,
            'error' => ($httpStatus >= 200 && $httpStatus < 300) ? '' : (string) ($data['error'] ?? $data['detail'] ?? "HTTP {$httpStatus}"),
        ];
    }
}
