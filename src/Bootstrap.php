<?php

declare(strict_types=1);

// Zero-dependency PSR-4 autoloader so the project works even without running `composer install`.
spl_autoload_register(static function (string $class): void {
    $prefix = 'SampattuPay\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $path = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($path)) {
        require_once $path;
    }
});

\SampattuPay\Env::load();

/**
 * Sends a JSON HTTP response and terminates execution.
 *
 * @param array<string, mixed> $payload
 */
function sampattupay_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Reads a JSON request body safely.
 *
 * @return array<string, mixed>
 */
function sampattupay_read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}
