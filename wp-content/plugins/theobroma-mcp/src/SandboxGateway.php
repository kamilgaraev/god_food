<?php
declare(strict_types=1);

namespace Theobroma\Mcp;

/** No provider SDK, financial call, payment-complete event, or order status transition. */
final class SandboxGateway extends \WC_Payment_Gateway
{
    public function __construct()
    {
        $this->id = Sandbox::GATEWAY;
        $this->method_title = 'MCP DEV: тестовая оплата';
        $this->method_description = Sandbox::WARNING;
        $this->title = 'Тестовая оплата — без списания';
        $this->description = Sandbox::WARNING;
        $this->has_fields = false;
        $this->enabled = 'yes';
        $this->supports = ['products'];
        add_action('woocommerce_thankyou_' . $this->id, [$this, 'thankyou']);
    }

    public function is_available()
    {
        // The narrow available-gateways filter restores this gateway only in MCP/order-pay scope.
        return Sandbox::enabled();
    }

    public function process_payment($order_id)
    {
        $order = wc_get_order((int) $order_id);
        if (!Sandbox::orderAllowed($order) || !$order->has_status('pending')
            || $order->is_paid() || !$order->needs_payment()) {
            wc_add_notice('Тестовая оплата недоступна для этого заказа.', 'error');
            return ['result' => 'failure'];
        }
        $order->update_meta_data('_theobroma_mcp_test_payment_checked', 'yes');
        $order->save();
        return ['result' => 'success', 'redirect' => $this->get_return_url($order)];
    }

    public function thankyou($order_id): void
    {
        $order = wc_get_order((int) $order_id);
        if (Sandbox::orderAllowed($order, false) && $order->get_meta('_theobroma_mcp_test_payment_checked', true) === 'yes') {
            echo '<div class="woocommerce-info" role="status">' . esc_html('Тестовая оплата проверена. Деньги не списывались. Заказ остаётся неоплаченным; реальная отправка не создаётся.') . '</div>';
        }
    }
}
