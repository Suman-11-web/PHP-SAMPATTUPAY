<?php

declare(strict_types=1);

namespace SampattuPay;

/**
 * Atomic flock()-protected JSON file store for Orders, idempotent event IDs, and Webhook Logs.
 */
final class OrderStore
{
    private string $filePath;

    public function __construct(?string $filePath = null)
    {
        $this->filePath = $filePath ?? dirname(__DIR__) . '/storage/store.json';
        $dir = dirname($this->filePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }

    /**
     * @return array{orders: array<string, array<string, mixed>>, processedEvents: array<string, string>, webhookLogs: array<int, array<string, mixed>>}
     */
    private function readAll(): array
    {
        $empty = ['orders' => [], 'processedEvents' => [], 'webhookLogs' => []];
        if (!is_file($this->filePath)) {
            return $empty;
        }
        $raw = @file_get_contents($this->filePath);
        if ($raw === false || trim($raw) === '') {
            return $empty;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $empty;
        }
        return [
            'orders' => is_array($decoded['orders'] ?? null) ? $decoded['orders'] : [],
            'processedEvents' => is_array($decoded['processedEvents'] ?? null) ? $decoded['processedEvents'] : [],
            'webhookLogs' => is_array($decoded['webhookLogs'] ?? null) ? $decoded['webhookLogs'] : [],
        ];
    }

    /**
     * @param callable(array<string, mixed>): array<string, mixed> $mutator
     * @return array<string, mixed>
     */
    private function mutate(callable $mutator): array
    {
        $fp = fopen($this->filePath, 'c+');
        if ($fp === false) {
            $state = $this->readAll();
            return $mutator($state);
        }

        try {
            flock($fp, LOCK_EX);
            $raw = stream_get_contents($fp);
            $decoded = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
            $state = is_array($decoded) ? [
                'orders' => is_array($decoded['orders'] ?? null) ? $decoded['orders'] : [],
                'processedEvents' => is_array($decoded['processedEvents'] ?? null) ? $decoded['processedEvents'] : [],
                'webhookLogs' => is_array($decoded['webhookLogs'] ?? null) ? $decoded['webhookLogs'] : [],
            ] : ['orders' => [], 'processedEvents' => [], 'webhookLogs' => []];

            $next = $mutator($state);

            ftruncate($fp, 0);
            rewind($fp);
            $encoded = json_encode($next, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($encoded !== false) {
                fwrite($fp, $encoded);
            }
            fflush($fp);
            return $next;
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    /**
     * @param array<string, mixed> $order
     */
    public function saveOrder(array $order): void
    {
        $orderId = (string) ($order['orderId'] ?? '');
        if ($orderId === '') {
            return;
        }
        $this->mutate(static function (array $state) use ($orderId, $order): array {
            $state['orders'][$orderId] = $order;
            return $state;
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getOrder(string $orderId): ?array
    {
        $state = $this->readAll();
        return isset($state['orders'][$orderId]) && is_array($state['orders'][$orderId])
            ? $state['orders'][$orderId]
            : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listOrders(): array
    {
        $state = $this->readAll();
        $orders = array_values($state['orders']);
        usort($orders, static fn (array $a, array $b): int => strcmp((string) ($b['createdAt'] ?? ''), (string) ($a['createdAt'] ?? '')));
        return $orders;
    }

    public function hasProcessedEvent(string $eventId): bool
    {
        if ($eventId === '') {
            return false;
        }
        $state = $this->readAll();
        return isset($state['processedEvents'][$eventId]);
    }

    public function markEventProcessed(string $eventId): void
    {
        if ($eventId === '') {
            return;
        }
        $this->mutate(static function (array $state) use ($eventId): array {
            $state['processedEvents'][$eventId] = gmdate('c');
            return $state;
        });
    }

    /**
     * @param array<string, mixed> $entry
     */
    public function appendWebhookLog(array $entry): void
    {
        $this->mutate(static function (array $state) use ($entry): array {
            array_unshift($state['webhookLogs'], $entry);
            $state['webhookLogs'] = array_slice($state['webhookLogs'], 0, 50);
            return $state;
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listWebhookLogs(): array
    {
        return $this->readAll()['webhookLogs'];
    }
}
