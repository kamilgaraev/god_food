<?php
/**
 * Plugin Name: Theobroma Customer MCP
 * Description: Покупательский MCP-сервер магазина: каталог, корзина, доставка и подтверждённые заказы.
 * Version: 1.3.0
 * Requires at least: 6.7
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Author: Theobroma
 */
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}
define('THEOBROMA_MCP_DIR', __DIR__);
foreach (['Auth.php', 'GuestAccess.php', 'HomePromo.php', 'PickupSearch.php', 'Shop.php', 'Protocol.php', 'Admin.php', 'OAuth.php', 'Sandbox.php'] as $file) {
    if (is_file(__DIR__ . '/src/' . $file)) {
        require_once __DIR__ . '/src/' . $file;
    }
}

/** Use one transport implementation for the short URL and the WordPress REST route. */
function theobroma_mcp_http_response(?WP_REST_Request $request = null): array
{
    $headers = $request !== null ? $request->get_headers() : (function_exists('getallheaders') ? getallheaders() : []);
    // CGI may omit Authorization from getallheaders; never accept credentials in query strings.
    if (!isset($headers['authorization']) && !isset($headers['Authorization'])) {
        $headers['authorization'] = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    }
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > \Theobroma\Mcp\Protocol::MAX_BYTES) {
        $raw = str_repeat(' ', \Theobroma\Mcp\Protocol::MAX_BYTES + 1);
    } else {
        $raw = $request !== null ? $request->get_body() : (string) file_get_contents('php://input', false, null, 0, \Theobroma\Mcp\Protocol::MAX_BYTES + 1);
    }
    return (new \Theobroma\Mcp\Protocol())->handle(
        $_SERVER['REQUEST_METHOD'] ?? 'GET', $headers, $raw, (string) ($_SERVER['REMOTE_ADDR'] ?? '')
    );
}

add_action('plugins_loaded', static function (): void {
    \Theobroma\Mcp\Admin::boot();
    if (class_exists(\Theobroma\Mcp\OAuth::class)) {
        \Theobroma\Mcp\OAuth::boot();
    }
});

add_action('rest_api_init', static function (): void {
    register_rest_route('theobroma-mcp/v1', '/mcp', [
        'methods' => 'GET, POST, DELETE, OPTIONS', 'permission_callback' => '__return_true',
        'callback' => static function (WP_REST_Request $request): WP_REST_Response {
            $response = theobroma_mcp_http_response($request);
            return new WP_REST_Response($response['body'], $response['status'], $response['headers']);
        },
    ]);
});

// REST responses with no body must not serialize JSON null (notification acknowledgement).
add_filter('rest_pre_serve_request', static function (bool $served, $result, WP_REST_Request $request): bool {
    return $request->get_route() === '/theobroma-mcp/v1/mcp' && $result->get_status() === 202 ? true : $served;
}, 10, 3);

add_action('parse_request', static function (WP $wp): void {
    if (trim((string) $wp->request, '/') !== 'mcp') {
        return;
    }
    $response = theobroma_mcp_http_response();
    status_header($response['status']);
    foreach ($response['headers'] as $name => $value) {
        header($name . ': ' . $value);
    }
    if ($response['body'] !== null) {
        header('Content-Type: application/json; charset=utf-8');
        echo wp_json_encode($response['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    exit;
}, 0);

add_action('theobroma_mcp_shop_cleanup', [\Theobroma\Mcp\Shop::class, 'cleanup']);
if (!wp_next_scheduled('theobroma_mcp_shop_cleanup')) { wp_schedule_event(time() + 3600, 'hourly', 'theobroma_mcp_shop_cleanup'); }

\Theobroma\Mcp\Shop::boot();

\Theobroma\Mcp\Sandbox::boot();

\Theobroma\Mcp\HomePromo::boot();
