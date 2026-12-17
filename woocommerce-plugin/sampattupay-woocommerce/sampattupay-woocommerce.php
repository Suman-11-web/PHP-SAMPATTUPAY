<?php

/**
 * Plugin Name: SampattuPay Zero-Fee UPI for WooCommerce
 * Description: Accept zero-fee direct UPI payments in WooCommerce with embedded payment.js checkout, live status polling, hash_equals() HMAC-SHA256 webhooks, and full HPOS (High-Performance Order Storage) compatibility.
 * Version: 1.0.0
 * Author: SampattuPay
 * Requires at least: 6.2
 * Requires PHP: 8.2
 * WC requires at least: 7.0
 * WC tested up to: 9.5
 * License: MIT
 * Text Domain: sampattupay-woocommerce
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('SAMPATTUPAY_WC_VERSION', '1.0.0');
define('SAMPATTUPAY_WC_PLUGIN_FILE', __FILE__);
define('SAMPATTUPAY_WC_PLUGIN_DIR', plugin_dir_path(__FILE__));

/**
 * Declare WooCommerce High-Performance Order Storage (HPOS / custom_order_tables) compatibility.
 */
add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            __FILE__,
            true
        );
    }
});

/**
 * Initialize the gateway class after all plugins are loaded.
 */
add_action('plugins_loaded', static function (): void {
    if (!class_exists('WC_Payment_Gateway')) {
        return;
    }

    require_once SAMPATTUPAY_WC_PLUGIN_DIR . 'includes/class-sampattupay-webhook-verifier.php';
    require_once SAMPATTUPAY_WC_PLUGIN_DIR . 'includes/class-wc-gateway-sampattupay.php';

    add_filter('woocommerce_payment_gateways', static function (array $gateways): array {
        $gateways[] = 'WC_Gateway_SampattuPay';
        return $gateways;
    });
}, 11);

/**
 * Add direct Settings link on the WordPress Plugins page.
 */
add_filter('plugin_action_links_' . plugin_basename(__FILE__), static function (array $links): array {
    $settingsUrl = admin_url('admin.php?page=wc-settings&tab=checkout&section=sampattupay');
    $settingsLink = '<a href="' . esc_url($settingsUrl) . '">' . esc_html__('Settings', 'sampattupay-woocommerce') . '</a>';
    array_unshift($links, $settingsLink);
    return $links;
});
