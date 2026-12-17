# SampattuPay PHP 8.2 + WooCommerce Starter Kit

Official **PHP 8.2 + WooCommerce** starter kit for **SampattuPay** (Zero-Fee UPI Payment Gateway) containing:

1. **Standalone Zero-Dependency PHP 8.2 Storefront & API (`src/`, `public/`)** — native `ext-curl` gateway client, server-side checkout pricing, `hash_equals()` HMAC-SHA256 webhook verifier, atomic `flock()` JSON storage, live status polling, and Webhook Inspector UI.
2. **Installable HPOS-Ready WooCommerce Plugin (`woocommerce-plugin/sampattupay-woocommerce/`)** — declares `custom_order_tables` (HPOS) compatibility, uses WooCommerce CRUD APIs exclusively, embeds `payment.js` modal checkout + live AJAX polling, and verifies raw-body HMAC-SHA256 webhooks.

## Part 1: Run Standalone PHP 8.2 Storefront

Requirements: PHP 8.2+ with `ext-curl`, `ext-json`, and `ext-hash` (no Composer packages required).

```bash
cp .env.example .env
php -S 127.0.0.1:8080 -t public
```

Open port `8080` in your browser to test the ₹1 Live UPI Test Pass, Order Bump, promo codes (`PAYLOOM10`, `WELCOME200`, `FREESHIP`), and the Live Webhook Inspector.

### Run Unit Tests & Syntax Check

```bash
php tests/run_tests.php
find src public tests woocommerce-plugin -name '*.php' -exec php -l {} +
```

### Environment Variables

| Variable | Description |
| --- | --- |
| `SAMPATTUPAY_API_KEY` | Your SampattuPay Merchant Public Gateway Key (`pk_live_...` or `pk_test_...`) |
| `SAMPATTUPAY_WEBHOOK_SECRET` | Webhook signing secret from SampattuPay Merchant Dashboard → Webhooks |
| `SAMPATTUPAY_BASE_URL` | Gateway API base URL (default `https://payloom.pythonanywhere.com`) |
| `SAMPATTUPAY_SDK_URL` | Drop-in `payment.js` SDK URL |
| `SAMPATTUPAY_WEBHOOK_TOLERANCE` | Replay-window tolerance in seconds (default `300`) |
| `SAMPATTUPAY_STORE_NAME` | Storefront title |

## Part 2: Install HPOS-Ready WooCommerce Plugin

1. Upload `sampattupay-woocommerce.zip` (or zip `woocommerce-plugin/sampattupay-woocommerce/`) in **WordPress Admin → Plugins → Add New → Upload Plugin**.
2. Activate **SampattuPay Zero-Fee UPI for WooCommerce**.
3. Go to **WooCommerce → Settings → Payments → SampattuPay (Zero-Fee UPI)**.
4. Enter your **Gateway Public API Key** and **Webhook Signing Secret**.
5. Register the webhook path displayed in plugin settings inside your SampattuPay Merchant Dashboard → **Webhooks**:

```text
/?wc-api=wc_gateway_sampattupay
```

For the standalone PHP app, register:

```text
/api/webhook.php
```
