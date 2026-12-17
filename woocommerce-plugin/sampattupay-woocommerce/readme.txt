=== SampattuPay Zero-Fee UPI for WooCommerce ===
Contributors: sampattupay
Tags: upi, woocommerce, payment-gateway, india, hpos
Requires at least: 6.2
Tested up to: 6.7
Requires PHP: 8.2
WC requires at least: 7.0
WC tested up to: 9.5
Stable tag: 1.0.0
License: MIT

Accept zero-fee direct UPI payments in WooCommerce with embedded payment.js checkout, live polling, hash_equals() HMAC-SHA256 webhooks, and full HPOS compatibility.

== Installation ==

1. Upload `sampattupay-woocommerce.zip` via WordPress Admin -> Plugins -> Add New -> Upload Plugin.
2. Activate the plugin.
3. Navigate to WooCommerce -> Settings -> Payments -> SampattuPay (Zero-Fee UPI).
4. Enter your Gateway Public API Key and Webhook Signing Secret from your SampattuPay Merchant Dashboard.
5. Copy the displayed Webhook URL (`/?wc-api=wc_gateway_sampattupay`) into SampattuPay Merchant Dashboard -> Webhooks.

== Changelog ==

= 1.0.0 =
* Initial release with HPOS (`custom_order_tables`) compatibility, embedded `payment.js` modal, live AJAX status polling, and `hash_equals()` HMAC-SHA256 V2/V1 webhook verification.
