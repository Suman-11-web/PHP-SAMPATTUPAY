<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * HPOS-Ready SampattuPay WooCommerce Payment Gateway.
 *
 * Uses WooCommerce CRUD APIs ($order->get_meta / $order->update_meta_data / $order->save)
 * exclusively so it works seamlessly with both High-Performance Order Storage (HPOS)
 * and legacy post-based order tables.
 */
class WC_Gateway_SampattuPay extends WC_Payment_Gateway
{
    public string $api_key = '';
    public string $webhook_secret = '';
    public string $sdk_url = 'https://payloom.pythonanywhere.com/payment.js';
    public int $replay_tolerance = 300;
    public bool $debug_mode = false;

    public function __construct()
    {
        $this->id = 'sampattupay';
        $this->icon = '';
        $this->has_fields = false;
        $this->method_title = __('SampattuPay (Zero-Fee UPI)', 'sampattupay-woocommerce');
        $this->method_description = __(
            'Accept instant zero-fee UPI payments via SampattuPay embedded payment.js modal and HMAC-SHA256 webhooks. Fully HPOS-ready.',
            'sampattupay-woocommerce'
        );
        $this->supports = ['products'];

        $this->init_form_fields();
        $this->init_settings();

        $this->title = (string) $this->get_option('title', 'Pay via UPI (SampattuPay)');
        $this->description = (string) $this->get_option(
            'description',
            'Instant UPI checkout via PhonePe, Google Pay, Paytm, BHIM, or any UPI app with zero gateway fee.'
        );
        $this->enabled = (string) $this->get_option('enabled', 'yes');
        $this->api_key = trim((string) $this->get_option('api_key', ''));
        $this->webhook_secret = trim((string) $this->get_option('webhook_secret', ''));
        $this->sdk_url = trim((string) $this->get_option('sdk_url', 'https://payloom.pythonanywhere.com/payment.js'));
        $this->replay_tolerance = max(60, (int) $this->get_option('replay_tolerance', '300'));
        $this->debug_mode = $this->get_option('debug_mode', 'no') === 'yes';

        add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
        add_action('woocommerce_receipt_' . $this->id, [$this, 'receipt_page']);
        add_action('woocommerce_api_wc_gateway_sampattupay', [$this, 'handle_webhook']);
        add_action('wp_ajax_sampattupay_check_status', [$this, 'ajax_check_status']);
        add_action('wp_ajax_nopriv_sampattupay_check_status', [$this, 'ajax_check_status']);
        add_action('woocommerce_admin_order_data_after_billing_address', [$this, 'render_admin_order_meta']);
    }

    public function init_form_fields(): void
    {
        $webhookUrl = add_query_arg('wc-api', 'wc_gateway_sampattupay', home_url('/'));

        $this->form_fields = [
            'enabled' => [
                'title' => __('Enable/Disable', 'sampattupay-woocommerce'),
                'type' => 'checkbox',
                'label' => __('Enable SampattuPay UPI Checkout', 'sampattupay-woocommerce'),
                'default' => 'yes',
            ],
            'title' => [
                'title' => __('Checkout Title', 'sampattupay-woocommerce'),
                'type' => 'text',
                'default' => __('Pay via UPI (SampattuPay)', 'sampattupay-woocommerce'),
                'desc_tip' => true,
                'description' => __('Displayed to customers on the WooCommerce checkout page.', 'sampattupay-woocommerce'),
            ],
            'description' => [
                'title' => __('Description', 'sampattupay-woocommerce'),
                'type' => 'textarea',
                'default' => __('Instant zero-fee UPI payment via PhonePe, Google Pay, Paytm, or BHIM.', 'sampattupay-woocommerce'),
            ],
            'api_key' => [
                'title' => __('Gateway Public API Key', 'sampattupay-woocommerce'),
                'type' => 'text',
                'default' => '',
                'placeholder' => 'pk_live_...',
                'description' => __('Copy your Public Gateway Key from SampattuPay Merchant Dashboard.', 'sampattupay-woocommerce'),
            ],
            'webhook_secret' => [
                'title' => __('Webhook Signing Secret', 'sampattupay-woocommerce'),
                'type' => 'password',
                'default' => '',
                'description' => sprintf(
                    /* translators: %s: Webhook URL */
                    __('Register this webhook URL in SampattuPay Dashboard: <code>%s</code>', 'sampattupay-woocommerce'),
                    esc_html($webhookUrl)
                ),
            ],
            'sdk_url' => [
                'title' => __('Drop-in payment.js SDK URL', 'sampattupay-woocommerce'),
                'type' => 'text',
                'default' => 'https://payloom.pythonanywhere.com/payment.js',
            ],
            'replay_tolerance' => [
                'title' => __('Webhook Replay Tolerance (Seconds)', 'sampattupay-woocommerce'),
                'type' => 'number',
                'default' => '300',
            ],
            'debug_mode' => [
                'title' => __('Debug Logging', 'sampattupay-woocommerce'),
                'type' => 'checkbox',
                'label' => __('Write webhook and payment events to WooCommerce Status Logs', 'sampattupay-woocommerce'),
                'default' => 'no',
            ],
        ];
    }

    /**
     * HPOS-safe order processing: marks order pending and redirects to the embedded UPI modal receipt page.
     *
     * @param int $order_id
     * @return array{result: string, redirect: string}
     */
    public function process_payment($order_id): array
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            wc_add_notice(__('Unable to locate WooCommerce order.', 'sampattupay-woocommerce'), 'error');
            return ['result' => 'fail', 'redirect' => ''];
        }

        $merchantOrderRef = 'WC-' . $order->get_id() . '-' . strtoupper(substr(md5((string) $order->get_order_key()), 0, 6));
        $order->update_meta_data('_sampattupay_order_ref', $merchantOrderRef);
        $order->update_status('pending', __('Awaiting SampattuPay UPI payment confirmation.', 'sampattupay-woocommerce'));
        $order->save();

        return [
            'result' => 'success',
            'redirect' => $order->get_checkout_payment_url(true),
        ];
    }

    /**
     * Renders the embedded SampattuPay payment.js modal and live status polling on the order-pay page.
     *
     * @param int $order_id
     */
    public function receipt_page($order_id): void
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            echo '<p>' . esc_html__('Order not found.', 'sampattupay-woocommerce') . '</p>';
            return;
        }

        $orderRef = (string) $order->get_meta('_sampattupay_order_ref', true);
        if ($orderRef === '') {
            $orderRef = 'WC-' . $order->get_id();
        }

        $amount = (float) $order->get_total();
        $customerName = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
        if ($customerName === '') {
            $customerName = 'WooCommerce Customer';
        }

        $ajaxUrl = admin_url('admin-ajax.php');
        $nonce = wp_create_nonce('sampattupay_status_' . $order->get_id());
        $thankYouUrl = $this->get_return_url($order);

        echo '<div id="sampattupay-wc-box" style="max-width:520px;margin:20px auto;padding:24px;border:1px solid #e2e8f0;border-radius:16px;background:#fff;text-align:center;">';
        echo '<h3 style="margin-bottom:8px;">' . esc_html__('Complete Your UPI Payment', 'sampattupay-woocommerce') . '</h3>';
        echo '<p style="color:#475569;margin-bottom:16px;">' . esc_html(sprintf('Order #%d · Amount: ₹%.2f', $order->get_id(), $amount)) . '</p>';
        echo '<button type="button" id="sampattupay-launch-btn" class="button alt" style="padding:12px 22px;border-radius:10px;background:#4f46e5;color:#fff;border:none;cursor:pointer;font-weight:700;">' . esc_html__('Pay Now via SampattuPay UPI', 'sampattupay-woocommerce') . '</button>';
        echo '<p id="sampattupay-wc-status" style="margin-top:14px;font-size:13px;color:#4f46e5;font-weight:600;">' . esc_html__('Launching secure UPI modal...', 'sampattupay-woocommerce') . '</p>';
        echo '</div>';

        wp_enqueue_script('sampattupay-sdk', esc_url($this->sdk_url), [], SAMPATTUPAY_WC_VERSION, true);

        $configJson = wp_json_encode([
            'apiKey' => $this->api_key,
            'amount' => $amount,
            'title' => get_bloginfo('name') . ' · Order #' . $order->get_id(),
            'orderId' => $orderRef,
            'wcOrderId' => $order->get_id(),
            'customerName' => $customerName,
            'ajaxUrl' => $ajaxUrl,
            'nonce' => $nonce,
            'thankYouUrl' => $thankYouUrl,
        ]);

        echo '<script>
        (function() {
            var cfg = ' . $configJson . ';
            var statusEl = document.getElementById("sampattupay-wc-status");
            var pollTimer = null;

            function pollOrderStatus() {
                if (pollTimer) clearInterval(pollTimer);
                pollTimer = setInterval(function() {
                    var body = new URLSearchParams({
                        action: "sampattupay_check_status",
                        order_id: String(cfg.wcOrderId),
                        nonce: cfg.nonce
                    });
                    fetch(cfg.ajaxUrl, { method: "POST", body: body, credentials: "same-origin" })
                        .then(function(r) { return r.json(); })
                        .then(function(res) {
                            if (res && res.success && res.data && res.data.paid) {
                                clearInterval(pollTimer);
                                statusEl.textContent = "Payment verified! Redirecting to order confirmation...";
                                window.location.href = res.data.redirect || cfg.thankYouUrl;
                            }
                        })
                        .catch(function() {});
                }, 2500);
            }

            function openModal() {
                if (!window.PaymentGateway || typeof window.PaymentGateway.pay !== "function") {
                    statusEl.textContent = "Loading payment.js SDK... click Pay Now if it does not open automatically.";
                    return;
                }
                statusEl.textContent = "UPI modal open — waiting for confirmation...";
                pollOrderStatus();
                window.PaymentGateway.pay({
                    apiKey: cfg.apiKey,
                    amount: cfg.amount,
                    title: cfg.title,
                    orderId: cfg.orderId,
                    customerName: cfg.customerName,
                    onPaid: function() {
                        statusEl.textContent = "Payment received! Confirming with server...";
                        setTimeout(function() { window.location.href = cfg.thankYouUrl; }, 1200);
                    },
                    onCancel: function() {
                        statusEl.textContent = "Payment cancelled. Click Pay Now to try again.";
                    }
                });
            }

            var btn = document.getElementById("sampattupay-launch-btn");
            if (btn) btn.addEventListener("click", openModal);
            window.addEventListener("load", function() { setTimeout(openModal, 350); });
        })();
        </script>';
    }

    /**
     * AJAX status endpoint for live checkout polling (HPOS-safe).
     */
    public function ajax_check_status(): void
    {
        $orderId = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash((string) $_POST['nonce'])) : '';

        if ($orderId <= 0 || !wp_verify_nonce($nonce, 'sampattupay_status_' . $orderId)) {
            wp_send_json_error(['message' => 'Invalid request'], 403);
        }

        $order = wc_get_order($orderId);
        if (!$order) {
            wp_send_json_error(['message' => 'Order not found'], 404);
        }

        wp_send_json_success([
            'paid' => $order->is_paid(),
            'status' => $order->get_status(),
            'redirect' => $this->get_return_url($order),
        ]);
    }

    /**
     * Raw-body HMAC-SHA256 webhook handler registered at ?wc-api=wc_gateway_sampattupay.
     */
    public function handle_webhook(): void
    {
        $rawBody = file_get_contents('php://input');
        if ($rawBody === false) {
            $rawBody = '';
        }

        $sigV2 = isset($_SERVER['HTTP_X_PAYLOOM_SIGNATURE_V2']) ? (string) $_SERVER['HTTP_X_PAYLOOM_SIGNATURE_V2'] : '';
        $sigV1 = isset($_SERVER['HTTP_X_PAYLOOM_SIGNATURE']) ? (string) $_SERVER['HTTP_X_PAYLOOM_SIGNATURE'] : '';
        $timestamp = isset($_SERVER['HTTP_X_PAYLOOM_TIMESTAMP']) ? (string) $_SERVER['HTTP_X_PAYLOOM_TIMESTAMP'] : '';
        $headerEvent = isset($_SERVER['HTTP_X_PAYLOOM_EVENT']) ? (string) $_SERVER['HTTP_X_PAYLOOM_EVENT'] : '';
        $headerEventId = isset($_SERVER['HTTP_X_PAYLOOM_EVENT_ID']) ? (string) $_SERVER['HTTP_X_PAYLOOM_EVENT_ID'] : '';

        $check = SampattuPay_WC_Webhook_Verifier::verify(
            $rawBody,
            $this->webhook_secret,
            $sigV2,
            $timestamp,
            $sigV1,
            $this->replay_tolerance
        );

        if (!$check['valid']) {
            $this->log('Webhook rejected: ' . $check['reason']);
            status_header(401);
            wp_send_json(['ok' => false, 'error' => $check['reason']], 401);
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            status_header(400);
            wp_send_json(['ok' => false, 'error' => 'Invalid JSON payload.'], 400);
        }

        $event = strtolower((string) ($payload['event'] ?? $headerEvent));
        $eventId = (string) ($payload['event_id'] ?? $headerEventId);
        $orderRef = (string) ($payload['order_id'] ?? $payload['data']['order_id'] ?? '');
        $utr = sanitize_text_field((string) ($payload['utr'] ?? $payload['data']['utr'] ?? ''));
        $referenceCode = sanitize_text_field((string) ($payload['reference_code'] ?? $payload['data']['reference_code'] ?? ''));
        $upiApp = sanitize_text_field((string) ($payload['upi_app'] ?? $payload['data']['upi_app'] ?? ''));

        $order = $this->find_order_by_reference($orderRef);
        if (!$order) {
            $this->log("Webhook verified ({$event}) but no matching WooCommerce order for {$orderRef}");
            wp_send_json(['ok' => true, 'matched' => false], 200);
        }

        // HPOS-safe idempotency check
        $lastEventId = (string) $order->get_meta('_sampattupay_event_id', true);
        if ($eventId !== '' && $lastEventId === $eventId) {
            wp_send_json(['ok' => true, 'duplicate' => true], 200);
        }

        if (in_array($event, ['payment.approved', 'payment.paid', 'payment.succeeded'], true)) {
            if (!$order->is_paid()) {
                $order->payment_complete($utr !== '' ? $utr : $referenceCode);
                $order->add_order_note(sprintf(
                    'SampattuPay UPI payment verified (%s). UTR: %s | Ref: %s | App: %s',
                    strtoupper($check['version']),
                    $utr ?: 'N/A',
                    $referenceCode ?: 'N/A',
                    $upiApp ?: 'UPI'
                ));
            }
            $order->update_meta_data('_sampattupay_utr', $utr);
            $order->update_meta_data('_sampattupay_reference', $referenceCode);
            $order->update_meta_data('_sampattupay_upi_app', $upiApp);
            if ($eventId !== '') {
                $order->update_meta_data('_sampattupay_event_id', $eventId);
            }
            $order->save();
            $this->log("Order #{$order->get_id()} marked PAID via webhook (UTR: {$utr}).");
        } elseif (in_array($event, ['payment.failed', 'payment.expired', 'payment.rejected'], true)) {
            if (!$order->is_paid()) {
                $order->update_status('failed', sprintf('SampattuPay webhook reported %s.', $event));
                if ($eventId !== '') {
                    $order->update_meta_data('_sampattupay_event_id', $eventId);
                }
                $order->save();
            }
        }

        wp_send_json(['ok' => true, 'order_id' => $order->get_id()], 200);
    }

    /**
     * Locates a WooCommerce order by WC-{id}-... reference or HPOS meta query.
     */
    private function find_order_by_reference(string $orderRef): ?\WC_Order
    {
        if ($orderRef === '') {
            return null;
        }

        if (preg_match('/^WC-(\d+)/', $orderRef, $matches) === 1) {
            $order = wc_get_order((int) $matches[1]);
            if ($order instanceof \WC_Order) {
                return $order;
            }
        }

        $orders = wc_get_orders([
            'limit' => 1,
            'meta_key' => '_sampattupay_order_ref',
            'meta_value' => $orderRef,
        ]);

        if (is_array($orders) && isset($orders[0]) && $orders[0] instanceof \WC_Order) {
            return $orders[0];
        }

        return null;
    }

    /**
     * Displays verified SampattuPay UTR & Reference inside WooCommerce Admin Order screen (HPOS-safe).
     */
    public function render_admin_order_meta(\WC_Order $order): void
    {
        if ($order->get_payment_method() !== $this->id) {
            return;
        }

        $utr = (string) $order->get_meta('_sampattupay_utr', true);
        $ref = (string) $order->get_meta('_sampattupay_reference', true);
        $app = (string) $order->get_meta('_sampattupay_upi_app', true);

        echo '<div style="margin-top:12px;padding:10px 12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">';
        echo '<strong>' . esc_html__('SampattuPay UPI Verification', 'sampattupay-woocommerce') . '</strong><br />';
        echo 'UTR: <code>' . esc_html($utr ?: 'Pending') . '</code><br />';
        echo 'Reference: <code>' . esc_html($ref ?: 'Pending') . '</code><br />';
        echo 'UPI App: ' . esc_html($app ?: '—');
        echo '</div>';
    }

    private function log(string $message): void
    {
        if ($this->debug_mode && function_exists('wc_get_logger')) {
            wc_get_logger()->info($message, ['source' => 'sampattupay']);
        }
    }
}
