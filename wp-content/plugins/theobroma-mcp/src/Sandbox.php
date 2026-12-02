<?php
declare(strict_types=1);

namespace Theobroma\Mcp;

/** Local fixtures, never a proxy to production carrier/payment APIs. */
final class Sandbox
{
    public const GATEWAY = 'theobroma_mcp_test';
    public const WARNING = 'Тестовый сценарий DEV: доставка СДЭК и оплата имитируются. Деньги не списываются, реальная отправка не создаётся. Заказ останется неоплаченным.';
    private static int $depth = 0;

    public static function boot(): void
    {
        add_action('theobroma_mcp_context_enter', [self::class, 'enter']);
        add_action('theobroma_mcp_context_leave', [self::class, 'leave']);
        add_action('woocommerce_loaded', [self::class, 'loadGateway']);
        add_filter('woocommerce_payment_gateways', [self::class, 'registerGateway']);
        add_filter('woocommerce_available_payment_gateways', [self::class, 'availableGateways'], PHP_INT_MAX);
        // Loaded after the unchanged staging guard. Only exact fixture paths can replace its WP_Error.
        add_filter('pre_http_request', [self::class, 'fixture'], PHP_INT_MAX, 3);
        add_filter('pre_transient_theobroma_cdek_access_token', [self::class, 'fixtureToken'], PHP_INT_MAX);
    }

    public static function enabled(): bool
    {
        return defined('THEOBROMA_MCP_DEV') && THEOBROMA_MCP_DEV === true
            && getenv('THEOBROMA_ENVIRONMENT') === 'staging'
            && strtolower((string) parse_url(home_url('/'), PHP_URL_HOST)) === 'theobroma.uit-dev.ru'
            && (bool) get_option('theobroma_mcp_sandbox', false);
    }

    public static function active(): bool { return self::enabled() && self::$depth > 0; }
    public static function enter(): void { ++self::$depth; }
    public static function leave(): void { self::$depth = max(0, self::$depth - 1); }

    public static function loadGateway(): void
    {
        if (class_exists('WC_Payment_Gateway') && !class_exists(SandboxGateway::class, false)) {
            require_once __DIR__ . '/SandboxGateway.php';
        }
    }

    public static function registerGateway(array $gateways): array
    {
        if (!self::enabled()) { return $gateways; }
        self::loadGateway();
        if (class_exists(SandboxGateway::class, false)) {
            $gateways[] = SandboxGateway::class;
        }
        return $gateways;
    }

    /** Native order-pay remains protected by its original WooCommerce order key. */
    public static function orderAllowed($order, bool $requireKey = true): bool
    {
        if (!self::enabled() || !$order instanceof \WC_Order
            || $order->get_meta('_theobroma_mcp_sandbox', true) !== 'yes'
            || $order->get_meta('_theobroma_mcp_ready', true) !== 'yes'
            || $order->get_payment_method() !== self::GATEWAY) {
            return false;
        }
        if (!$requireKey) { return true; }
        $key = $_GET['key'] ?? $_POST['key'] ?? '';
        return is_string($key) && $key !== '' && hash_equals($order->get_order_key(), wp_unslash($key));
    }

    private static function nativePayOrder()
    {
        if (!function_exists('is_wc_endpoint_url') || !is_wc_endpoint_url('order-pay')) { return null; }
        $id = (int) get_query_var('order-pay');
        return $id > 0 ? wc_get_order($id) : null;
    }

    public static function availableGateways(array $gateways): array
    {
        if (!self::enabled()) { unset($gateways[self::GATEWAY]); return $gateways; }
        $allowed = self::active() || self::orderAllowed(self::nativePayOrder());
        if (!$allowed) { unset($gateways[self::GATEWAY]); return $gateways; }
        $all = WC()->payment_gateways()->payment_gateways();
        // Only a test gateway is restored after staging empties the gateway list.
        return isset($all[self::GATEWAY]) ? [self::GATEWAY => $all[self::GATEWAY]] : [];
    }

    public static function fixtureToken($pre)
    {
        return self::active() ? ['token' => 'mcp-local-sandbox-not-a-provider-credential', 'expires_at' => time() + 3600] : $pre;
    }

    public static function fixture($pre, array $args, string $url)
    {
        if (!self::active()) { return $pre; }
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || strtolower($parts['host'] ?? '') !== 'api.cdek.ru'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || (isset($parts['port']) && $parts['port'] !== 443)) {
            return $pre;
        }
        $method = strtoupper((string) ($args['method'] ?? 'GET'));
        $path = $parts['path'] ?? '';
        $query = [];
        parse_str($parts['query'] ?? '', $query);
        $city = ['code' => 44, 'city' => 'Москва', 'country_code' => 'RU'];
        $body = null;
        if ($method === 'GET' && $path === '/v2/location/cities') {
            $body = [$city];
        } elseif ($method === 'GET' && $path === '/v2/deliverypoints') {
            $code = $query['code'] ?? 'MCP-DEV-PVZ';
            if (!is_string($code) || !preg_match('/^[A-Za-z0-9_-]{1,60}$/D', $code)) { return $pre; }
            $body = [[
                'code' => $code, 'name' => 'Тестовый ПВЗ СДЭК — без реальной отправки', 'type' => 'PVZ',
                'is_reception' => true, 'is_handout' => true, 'have_cashless' => true, 'have_cash' => false,
                'location' => ['city_code' => 44, 'city' => 'Москва', 'country_code' => 'RU', 'address' => 'Тестовый пункт DEV', 'address_full' => 'Москва, тестовый пункт DEV', 'latitude' => 55.75, 'longitude' => 37.61],
            ]];
        } elseif ($method === 'POST' && $path === '/v2/calculator/tarifflist') {
            $body = ['tariff_codes' => [
                ['tariff_code' => 139, 'delivery_mode' => 2, 'delivery_sum' => 350, 'period_min' => 2, 'period_max' => 3],
                ['tariff_code' => 136, 'delivery_mode' => 4, 'delivery_sum' => 350, 'period_min' => 2, 'period_max' => 3],
            ]];
        } elseif ($method === 'POST' && $path === '/v2/calculator/tariff') {
            $body = ['delivery_sum' => 350, 'total_sum' => 350, 'period_min' => 2, 'period_max' => 3, 'currency' => 'RUB'];
        }
        if ($body === null) { return $pre; }
        return ['headers' => ['X-Theobroma-MCP-Sandbox' => 'yes'], 'body' => wp_json_encode($body), 'response' => ['code' => 200, 'message' => 'Local DEV sandbox fixture'], 'cookies' => [], 'filename' => null];
    }
}
