<?php

declare(strict_types=1);

namespace SampattuPay;

/**
 * Zero-dependency .env loader for PHP 8.2+.
 */
final class Env
{
    private static bool $loaded = false;

    public static function load(?string $filePath = null): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;

        $path = $filePath ?? dirname(__DIR__) . '/.env';
        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $pos));
            $value = trim(substr($trimmed, $pos + 1));
            $value = trim($value, "\"'");

            if ($key !== '' && getenv($key) === false) {
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
            }
        }
    }

    public static function get(string $key, string $default = ''): string
    {
        self::load();
        $val = getenv($key);
        if ($val === false || $val === '') {
            return $default;
        }
        return (string) $val;
    }

    public static function getInt(string $key, int $default): int
    {
        $raw = self::get($key, (string) $default);
        return is_numeric($raw) ? (int) $raw : $default;
    }

    public static function isLiveKeyConfigured(): bool
    {
        $key = self::get('SAMPATTUPAY_API_KEY', '');
        return $key !== '' && !str_contains($key, 'replace_with_your_gateway_key');
    }
}
