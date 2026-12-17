<?php

declare(strict_types=1);

namespace SampattuPay;

/**
 * Server-authoritative product catalog, order bump, promo codes, and INR pricing math.
 */
final class Catalog
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function products(): array
    {
        return [
            [
                'id' => 'prod-live-test',
                'slug' => 'sampattupay-live-test-pass',
                'name' => 'SampattuPay ₹1 Live UPI Test Pass',
                'category' => 'Developer',
                'price' => 1.00,
                'mrp' => 10.00,
                'rating' => 5.0,
                'badge' => '₹1 Live Test',
                'accent' => 'linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%)',
                'icon' => '⚡',
                'isDigital' => true,
                'description' => 'Verify zero-dependency PHP 8.2 cURL checkout, payment.js modal, and hash_equals HMAC-SHA256 webhooks live for ₹1.',
            ],
            [
                'id' => 'prod-keyboard',
                'slug' => 'aero-75-keyboard',
                'name' => 'Aero 75% Aluminum Mechanical Keyboard',
                'category' => 'Workspace',
                'price' => 3499.00,
                'mrp' => 4999.00,
                'rating' => 4.9,
                'badge' => 'Bestseller',
                'accent' => 'linear-gradient(135deg, #0f172a 0%, #334155 100%)',
                'icon' => '⌨️',
                'isDigital' => false,
                'description' => 'Tri-mode wireless gasket-mount mechanical keyboard with hot-swappable tactile switches and 4000mAh battery.',
            ],
            [
                'id' => 'prod-anc',
                'slug' => 'pulse-anc-headphones',
                'name' => 'Pulse Studio Adaptive ANC Headphones',
                'category' => 'Audio',
                'price' => 2799.00,
                'mrp' => 3999.00,
                'rating' => 4.8,
                'badge' => '30% OFF',
                'accent' => 'linear-gradient(135deg, #1e1b4b 0%, #4338ca 100%)',
                'icon' => '🎧',
                'isDigital' => false,
                'description' => '45dB hybrid active noise cancellation, 40mm titanium drivers, and 48-hour USB-C battery life.',
            ],
            [
                'id' => 'prod-watch',
                'slug' => 'chrono-amoled-watch',
                'name' => 'Chrono Ultra AMOLED Smart Watch',
                'category' => 'Wearables',
                'price' => 2499.00,
                'mrp' => 3699.00,
                'rating' => 4.7,
                'badge' => 'New',
                'accent' => 'linear-gradient(135deg, #064e3b 0%, #059669 100%)',
                'icon' => '⌚',
                'isDigital' => false,
                'description' => '1.43-inch 60Hz always-on AMOLED sapphire display with dual-band GPS and 5 ATM water resistance.',
            ],
            [
                'id' => 'prod-gan',
                'slug' => 'nova-65w-gan-charger',
                'name' => 'Nova 65W 3-Port GaN Fast Charger',
                'category' => 'Power',
                'price' => 1499.00,
                'mrp' => 2199.00,
                'rating' => 4.9,
                'badge' => 'Top Rated',
                'accent' => 'linear-gradient(135deg, #7c2d12 0%, #ea580c 100%)',
                'icon' => '🔌',
                'isDigital' => false,
                'description' => 'Pocket-sized 65W Gallium Nitride PD 3.0 charger for laptops, tablets, and smartphones.',
            ],
            [
                'id' => 'prod-lamp',
                'slug' => 'lumina-desk-lamp',
                'name' => 'Lumina CRI 95+ Architect Desk Lamp',
                'category' => 'Workspace',
                'price' => 1699.00,
                'mrp' => 2499.00,
                'rating' => 4.8,
                'badge' => 'Studio Pick',
                'accent' => 'linear-gradient(135deg, #3b0764 0%, #9333ea 100%)',
                'icon' => '💡',
                'isDigital' => false,
                'description' => 'Flicker-free asymmetric studio desk bar with 5 color temperatures and integrated USB-C output.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findBySlug(string $slug): ?array
    {
        foreach (self::products() as $product) {
            if ($product['slug'] === $slug) {
                return $product;
            }
        }
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function orderBump(): array
    {
        return [
            'id' => 'priority-shield',
            'title' => 'Priority Express Dispatch + 1-Year Accidental Shield',
            'subtitle' => 'Same-day insured shipping with instant 1-tap replacement protection',
            'price' => 99.00,
            'originalPrice' => 249.00,
            'badge' => '60% OFF',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function promoCodes(): array
    {
        return [
            ['code' => 'PAYLOOM10', 'type' => 'percent', 'value' => 10, 'minOrder' => 500, 'label' => '10% off orders ₹500+'],
            ['code' => 'WELCOME200', 'type' => 'flat', 'value' => 200, 'minOrder' => 1000, 'label' => '₹200 off orders ₹1,000+'],
            ['code' => 'FREESHIP', 'type' => 'freeship', 'value' => 0, 'minOrder' => 1, 'label' => 'Free express shipping'],
        ];
    }

    /**
     * @param array<int, array{slug: string, price: float, quantity: int, isDigital?: bool}> $items
     * @return array{itemsSubtotal: float, bumpSubtotal: float, subtotal: float, discount: float, shipping: float, total: float}
     */
    public static function calculateTotals(
        array $items,
        bool $includeOrderBump = false,
        string $promoCode = '',
        float $freeShippingThreshold = 999.0,
        float $standardShippingFee = 49.0
    ): array {
        $itemsSubtotal = 0.0;
        $isDigitalOnly = count($items) > 0 && !$includeOrderBump;

        foreach ($items as $item) {
            $itemsSubtotal += ((float) $item['price']) * ((int) $item['quantity']);
            $digital = (bool) ($item['isDigital'] ?? ($item['slug'] === 'sampattupay-live-test-pass'));
            if (!$digital) {
                $isDigitalOnly = false;
            }
        }

        $itemsSubtotal = round($itemsSubtotal, 2);
        $bumpSubtotal = ($includeOrderBump && count($items) > 0) ? (float) self::orderBump()['price'] : 0.0;
        $subtotal = round($itemsSubtotal + $bumpSubtotal, 2);

        $cleanCode = strtoupper(trim($promoCode));
        $promo = null;
        foreach (self::promoCodes() as $candidate) {
            if ($candidate['code'] === $cleanCode) {
                $promo = $candidate;
                break;
            }
        }

        $discount = 0.0;
        $freeShipByPromo = false;

        if ($promo !== null && $subtotal >= (float) $promo['minOrder']) {
            if ($promo['type'] === 'percent') {
                $discount = round(($subtotal * (float) $promo['value']) / 100, 2);
            } elseif ($promo['type'] === 'flat') {
                $discount = round(min($subtotal, (float) $promo['value']), 2);
            } elseif ($promo['type'] === 'freeship') {
                $freeShipByPromo = true;
            }
        }

        $afterDiscount = max(0.0, round($subtotal - $discount, 2));
        $shipping = (count($items) === 0 || $isDigitalOnly || $freeShipByPromo || $afterDiscount >= $freeShippingThreshold)
            ? 0.0
            : $standardShippingFee;

        $total = count($items) === 0 ? 0.0 : round(max(1.0, $afterDiscount + $shipping), 2);

        return [
            'itemsSubtotal' => $itemsSubtotal,
            'bumpSubtotal' => $bumpSubtotal,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'shipping' => $shipping,
            'total' => $total,
        ];
    }

    public static function formatInr(float $amount): string
    {
        $decimals = (floor($amount) == $amount) ? 0 : 2;
        return '₹' . number_format($amount, $decimals, '.', ',');
    }
}
