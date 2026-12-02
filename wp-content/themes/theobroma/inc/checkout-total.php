<?php
/** Native order-pay uses the persisted order, never the visitor's unrelated shopping cart. */
declare(strict_types=1);

defined('ABSPATH') || (PHP_SAPI === 'cli') || exit;

function theobroma_checkout_total(): void {
    if (function_exists('is_checkout_pay_page') && is_checkout_pay_page()) {
        $key = $_GET['key'] ?? '';
        if (!is_string($key) || $key === '') {
            return;
        }
        $order = wc_get_order(absint(get_query_var('order-pay')));
        if (!$order instanceof WC_Order || !hash_equals($order->get_order_key(), wp_unslash($key))) {
            return;
        }
        $total = wc_price($order->get_total(), array('currency' => $order->get_currency()));
    } else {
        if (!function_exists('WC') || !WC()->cart) {
            return;
        }
        $total = WC()->cart->get_total();
    }
    ?>
    <div class="commerce-checkout-total"><span>Итоговая сумма:</span><strong><?php echo wp_kses_post($total); ?></strong></div>
    <?php
}
add_action('woocommerce_checkout_after_terms_and_conditions', 'theobroma_checkout_total');
