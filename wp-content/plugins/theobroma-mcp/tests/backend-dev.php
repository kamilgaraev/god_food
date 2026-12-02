<?php
/** Run ONLY inside DEV WordPress: php -r 'require "/var/www/html/wp-load.php"; require ".../tests/backend-dev.php";' */
declare(strict_types=1);
use Theobroma\Mcp\Shop;
if (!defined('THEOBROMA_MCP_DEV') || THEOBROMA_MCP_DEV !== true || wp_parse_url(home_url(), PHP_URL_HOST) !== 'theobroma.uit-dev.ru') { throw new RuntimeException('DEV host and explicit DEV constant required'); }
if (get_current_user_id() !== 0) { throw new RuntimeException('Guest context required'); }
require_once __DIR__ . '/../src/Shop.php';
$checks = 0;
$mailAttempts = 0;
$blockedMutations = 0;
$orders = [];
$products = [];
$principals = [];
$shop = new Shop();
function mcp_check(bool $ok, string $message): void { global $checks; ++$checks; if (!$ok) { throw new RuntimeException($message); } }
function mcp_reject(callable $fn, string $label): void { global $checks; try { $fn(); } catch (InvalidArgumentException) { ++$checks; return; } throw new RuntimeException('Expected rejection: ' . $label); }
$blockMail = static function ($return) use (&$mailAttempts) { ++$mailAttempts; return false; };
$blockHttp = static function ($pre, array $args, string $url) use (&$blockedMutations) {
    $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
    $path = (string) wp_parse_url($url, PHP_URL_PATH);
    // Quotes/auth/points are permitted; any financial call or CDEK shipment mutation is blocked.
    if (str_contains($host, 'yookassa') || str_contains($host, 'yoomoney') || (str_contains($host, 'cdek') && preg_match('~/(orders|intakes|print)(/|$)~', $path)) || (str_contains($host, 'ozon') && preg_match('~/(create|delete|cancel)(/|$)~i', $path))) {
        ++$blockedMutations;
        return new WP_Error('mcp_test_external_mutation_blocked', 'DEV smoke test blocked an external mutation');
    }
    return $pre;
};
add_filter('pre_wp_mail', $blockMail, PHP_INT_MAX);
add_filter('pre_http_request', $blockHttp, PHP_INT_MAX, 3);
$run = bin2hex(random_bytes(6));
$a = 'mcp_smoke_a_' . $run;
$b = 'mcp_smoke_b_' . $run;
$c = 'mcp_smoke_limit_' . $run;
$principals = [$a, $b, $c];
$owner = static fn(string $principal): string => hash_hmac('sha256', $principal, wp_salt('auth'));
$keyMethod = new ReflectionMethod(Shop::class, 'key');
$key = static fn(string $principal, string $cartId): string => $keyMethod->invoke(null, $owner($principal), $cartId);
$created = [];
$providerFixture = getenv('MCP_SMOKE_PROVIDER_FIXTURE') === '1';
$fixtureHttp = static function ($pre, array $args, string $url) {
    if (wp_parse_url($url, PHP_URL_HOST) !== 'api.cdek.ru') { return $pre; }
    $path = wp_parse_url($url, PHP_URL_PATH);
    parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $params);
    $body = match ($path) {
        '/v2/location/cities' => [['code' => 44, 'city' => 'Москва', 'country_code' => 'RU']],
        '/v2/deliverypoints' => [['code' => $params['code'] ?? 'MCP-DEV-PVZ', 'is_reception' => true, 'is_handout' => true, 'name' => 'MCP deterministic pickup fixture', 'location' => ['city_code' => 44, 'country_code' => 'RU', 'address_full' => 'Москва, тестовый пункт', 'latitude' => 55.75, 'longitude' => 37.61]]],
        '/v2/calculator/tarifflist' => ['tariff_codes' => [['tariff_code' => 139, 'delivery_mode' => 2, 'delivery_sum' => 350, 'period_min' => 2, 'period_max' => 3], ['tariff_code' => 136, 'delivery_mode' => 4, 'delivery_sum' => 350, 'period_min' => 2, 'period_max' => 3]]],
        '/v2/calculator/tariff' => ['currency' => 'RUB', 'total_sum' => 350, 'delivery_sum' => 350],
        default => null,
    };
    if ($body === null) { return $pre; }
    return ['headers' => [], 'body' => wp_json_encode($body), 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
};
$fixtureGateway = static function (array $available): array {
    if (class_exists(\Theobroma\Mcp\Sandbox::class) && \Theobroma\Mcp\Sandbox::active()) { return $available; }
    $all = WC()->payment_gateways()->payment_gateways();
    return isset($all['yookassa_epl']) && $all['yookassa_epl']->enabled === 'yes' ? ['yookassa_epl' => $all['yookassa_epl']] : [];
};
$fixtureToken = static fn() => ['token' => 'mcp-dev-deterministic-fixture', 'expires_at' => time() + 3600];
if ($providerFixture) {
    // Test-process dependency injection only; persistent staging safeguards are untouched.
    add_filter('pre_http_request', $fixtureHttp, PHP_INT_MAX, 3);
    add_filter('woocommerce_available_payment_gateways', $fixtureGateway, PHP_INT_MAX);
    add_filter('pre_transient_theobroma_cdek_access_token', $fixtureToken, PHP_INT_MAX);
}
try {
    $fixture = new WC_Product_Simple();
    $fixture->set_name('MCP DEV smoke ' . $run);
    $fixture->set_status('publish');
    $fixture->set_catalog_visibility('visible');
    $fixture->set_sku('mcp-test-' . $run);
    $fixture->set_regular_price('123.45');
    $fixture->set_price('123.45');
    $fixture->set_manage_stock(true);
    $fixture->set_stock_quantity(2);
    $fixture->set_weight((string) wc_get_weight(0.2, get_option('woocommerce_weight_unit', 'kg'), 'kg'));
    $fixture->set_length('10');
    $fixture->set_width('10');
    $fixture->set_height('3');
    $fixture->set_tax_status('taxable');
    $fixtureId = $fixture->save();
    $products[] = $fixtureId;
    $hidden = new WC_Product_Simple();
    $hidden->set_name('MCP hidden ' . $run);
    $hidden->set_status('draft');
    $hidden->set_regular_price('1');
    $products[] = $hidden->save();
    mcp_reject(fn() => $shop->dispatch('get_product', ['product_id' => $hidden->get_id()], 'anonymous'), 'draft exposure');
    $public = $shop->dispatch('search_products', ['query' => 'MCP DEV smoke ' . $run], 'anonymous');
    mcp_check(count($public['products']) === 1 && $public['products'][0]['product_id'] === $fixtureId, 'Public catalog fixture search');
    mcp_check(!isset($public['products'][0]['variations']), 'Compact public search');
    mcp_reject(fn() => $shop->dispatch('create_cart', [], 'anonymous'), 'anonymous cart');
    $new = function (string $principal, int $quantity = 2) use ($shop, $fixtureId, &$created): array {
        $cart = $shop->dispatch('create_cart', ['items' => [['product_id' => $fixtureId, 'quantity' => $quantity]]], $principal);
        $created[] = [$principal, $cart['cart_id']];
        return $cart;
    };
    $cartA = $new($a);
    $cartB = $new($b);
    mcp_check($cartA['cart_id'] !== $cartB['cart_id'], 'Distinct random carts');
    mcp_reject(fn() => $shop->dispatch('get_cart', ['cart_id' => $cartA['cart_id']], $b), 'cross-principal cart read');
    mcp_reject(fn() => $shop->dispatch('update_cart', ['cart_id' => $cartA['cart_id'], 'items' => [['product_id' => $fixtureId, 'quantity' => 1, 'price' => '0.01']]], $a), 'price injection');
    $beforeInvalid = $shop->dispatch('get_cart', ['cart_id' => $cartA['cart_id']], $a);
    mcp_reject(fn() => $shop->dispatch('update_cart', ['cart_id' => $cartA['cart_id'], 'items' => [['product_id' => $fixtureId, 'quantity' => 3]]], $a), 'insufficient quantity');
    $afterInvalid = $shop->dispatch('get_cart', ['cart_id' => $cartA['cart_id']], $a);
    mcp_check($beforeInvalid['items'] === $afterInvalid['items'], 'Invalid replacement preserves original cart');
    $options = $shop->dispatch('get_delivery_options', [], $a);
    $gatewayId = in_array('theobroma_mcp_test', array_column($options['payment_methods'], 'id'), true) ? 'theobroma_mcp_test' : 'yookassa_epl';
    mcp_check(in_array($gatewayId, array_column($options['payment_methods'], 'id'), true), 'Supported checkout gateway is available');
    $points = $shop->dispatch('find_pickup_points', ['provider' => 'cdek', 'country' => 'RU', 'city' => 'Москва'], $a);
    mcp_check(!empty($points['points'][0]['id']), 'Server-validated CDEK pickup points');
    $input = ['customer' => ['first_name' => 'Тест', 'last_name' => 'Покупатель', 'phone' => '+79991234567', 'email' => 'mcp-test-' . $run . '@example.invalid'], 'destination' => ['country' => 'RU', 'state' => '', 'city' => 'Москва', 'postcode' => '101000', 'address' => '', 'address_2' => ''], 'delivery' => ['provider' => 'cdek', 'kind' => 'pickup', 'point_id' => $points['points'][0]['id']], 'payment_method' => $gatewayId];
    $quote = fn(array $cart, string $principal): array => $shop->dispatch('quote_checkout', ['cart_id' => $cart['cart_id']] + $input, $principal);
    $confirm = fn(array $cart, array $q, string $principal): array => $shop->dispatch('confirm_checkout', ['cart_id' => $cart['cart_id'], 'quote_id' => $q['quote_id'], 'confirmed' => true, 'terms_accepted' => true, 'privacy_accepted' => true], $principal);
    $qA = $quote($cartA, $a);
    mcp_check($qA['summary']['shipping_included'] && $qA['summary']['delivery']['provider'] === 'cdek' && (float) $qA['summary']['totals']['total'] > 0, 'Canonical CDEK quote');
    mcp_check(!str_contains(wp_json_encode($qA), 'create_payload'), 'Shipping provider internals hidden');
    mcp_reject(fn() => $shop->dispatch('confirm_checkout', ['cart_id' => $cartA['cart_id'], 'quote_id' => $qA['quote_id'], 'confirmed' => true, 'terms_accepted' => true, 'privacy_accepted' => false], $a), 'explicit privacy confirmation');
    $expired = get_option($key($a, $cartA['cart_id']));
    $expired['quote']['expires'] = time() - 1;
    update_option($key($a, $cartA['cart_id']), $expired, false);
    mcp_reject(fn() => $confirm($cartA, $qA, $a), 'expired quote');
    $qA = $quote($cartA, $a);
    $fixture->set_regular_price('124.45');
    $fixture->set_price('124.45');
    $fixture->save();
    mcp_reject(fn() => $confirm($cartA, $qA, $a), 'changed canonical price');
    $fixture->set_regular_price('123.45');
    $fixture->set_price('123.45');
    $fixture->save();
    $qA = $quote($cartA, $a);
    $qB = $quote($cartB, $b);
    // Unrelated pending orders must not interfere with owner/quote lookup under CPT storage.
    $unrelated = wc_create_order(['customer_id' => 0]);
    $unrelated->update_meta_data('_mcp_smoke_run', $run);
    $unrelated->save();
    $orders[] = $unrelated->get_id();
    $result = $confirm($cartA, $qA, $a);
    $orders[] = $result['order_id'];
    $order = wc_get_order($result['order_id']);
    mcp_check($order->has_status('pending') && !$order->is_paid() && $order->get_customer_id() === 0, 'Native pending guest order');
    mcp_check($order->get_meta('_theobroma_mcp_ready', true) === 'yes', 'Order completed backend creation');
    mcp_check(!empty($order->get_meta('_theobroma_mcp_consent', true)['privacy_accepted']), 'Explicit consent recorded');
    mcp_check(!(int) $order->get_meta('_theobroma_1c_revision', true), 'Unpaid order is not queued as paid for 1C');
    mcp_check(wc_get_held_stock_quantity($fixture) === 2, 'Last units reserved atomically');
    global $wpdb;
    $reservationSeconds = (int) $wpdb->get_var($wpdb->prepare("SELECT TIMESTAMPDIFF(SECOND, NOW(), expires) FROM {$wpdb->prefix}wc_reserved_stock WHERE order_id = %d LIMIT 1", $order->get_id()));
    mcp_check($reservationSeconds > 0 && $reservationSeconds <= 1200, 'Native SQL stock hold expires within payment deadline');
    $url = wp_parse_url($result['payment_url']);
    parse_str($url['query'] ?? '', $payQuery);
    mcp_check(isset($payQuery['key']) && !isset($payQuery['email']) && ($url['host'] ?? '') === wp_parse_url(home_url(), PHP_URL_HOST), 'Native payment URL has order key and no email');
    $expiry = (int) $order->get_meta('_theobroma_mcp_payment_expires_at', true);
    mcp_check($expiry > time() && $expiry <= time() + 1200, 'Bounded payment expiry stored');
    $order->update_meta_data('_theobroma_mcp_payment_expires_at', time() - 1);
    $order->save();
    mcp_check(!$order->needs_payment(), 'Native expired payment link is blocked by permanent Woo filter');
    Shop::expireOrder($order->get_id());
    $order = wc_get_order($order->get_id());
    mcp_check($order->has_status('pending') && !$order->is_paid(), 'Expiry does not overwrite order status');
    mcp_check(wc_get_held_stock_quantity($fixture) === 0, 'Expiry releases only native stock reservation rows');
    $expiredStatus = $shop->dispatch('get_order_status', ['cart_id' => $cartA['cart_id']], $a);
    mcp_check($expiredStatus['payment_url'] === null && !$expiredStatus['payment_requires_human_action'], 'Expired order status does not return a pay URL');
    $order->update_meta_data('_theobroma_mcp_payment_expires_at', $expiry);
    $order->save();
    wc_reserve_stock_for_order($order);
    $privatePath = '/tmp/mcp-test-pay-private.json';
    if (getenv('MCP_SMOKE_RETAIN_ORDER') === '1') {
        file_put_contents($privatePath, wp_json_encode(['order_id' => $order->get_id(), 'payment_url' => $result['payment_url'], 'run' => $run]));
        chmod($privatePath, 0600);
    }
    $replay = $confirm($cartA, $qA, $a);
    mcp_check($replay['order_id'] === $result['order_id'], 'Repeated confirmation returns same order after quote data is discarded');
    $saved = get_option($key($a, $cartA['cart_id']));
    mcp_check(array_keys($saved['quote']) === ['id'] && !str_contains(wp_json_encode($saved), '@example.invalid'), 'Contact draft erased after order creation');
    $recovery = $saved;
    $recovery['order_id'] = 0;
    // Simulate process loss after Woo saved ready order but before cart mapping was acknowledged.
    $recovery['quote'] = ['id' => $qA['quote_id'], 'expires' => time() + 100, 'revision' => $saved['revision']];
    update_option($key($a, $cartA['cart_id']), $recovery, false);
    $recovered = $confirm($cartA, $qA, $a);
    mcp_check($recovered['order_id'] === $result['order_id'], 'Crash recovery finds only owner and quote order');
    mcp_reject(fn() => $shop->dispatch('get_order_status', ['cart_id' => $cartA['cart_id']], $b), 'cross-principal order read');
    mcp_reject(fn() => $confirm($cartB, $qB, $b), 'second customer cannot reserve same last units');
    $lockName = 'tbmcp_' . substr($owner($c), 0, 56);
    $secondDb = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
    mcp_check((string) $secondDb->get_var($secondDb->prepare('SELECT GET_LOCK(%s, 0)', $lockName)) === '1', 'Independent DB connection acquires principal lock');
    mcp_reject(fn() => $shop->dispatch('create_cart', [], $c), 'concurrent mutation lock');
    $secondDb->close();
    for ($i = 0; $i < 10; ++$i) { $empty = $shop->dispatch('create_cart', [], $c); $created[] = [$c, $empty['cart_id']]; }
    mcp_reject(fn() => $shop->dispatch('create_cart', [], $c), 'active cart cap');
    mcp_check($blockedMutations === 0, 'Backend attempted zero payment or shipment HTTP requests');
    mcp_check($mailAttempts === 0, 'Pending checkout attempted zero emails');
    mcp_check(get_current_user_id() === 0, 'Global user remains guest');
    echo wp_json_encode(['provider_fixture' => $providerFixture, 'passed' => $checks, 'payment_requests' => $blockedMutations, 'mail_attempts' => $mailAttempts, 'pending_order_id' => $result['order_id'], 'private_payment_file' => $privatePath, 'run' => $run]) . "\n";
} finally {
    // Parent may request retaining the pending synthetic order briefly to inspect its native payment page.
    $retain = getenv('MCP_SMOKE_RETAIN_ORDER') === '1' && isset($result['order_id']);
    foreach ($orders as $id) {
        $order = wc_get_order($id);
        if (!$order) { continue; }
        if ($retain && $order->get_meta('_theobroma_mcp_owner', true) === $owner($a)) { continue; }
        if ($order->get_meta('_mcp_smoke_run', true) === $run || in_array($order->get_meta('_theobroma_mcp_owner', true), array_map($owner, $principals), true)) { wc_release_stock_for_order($order); wp_clear_scheduled_hook('theobroma_mcp_expire_order', [$id]); $order->delete(true); }
    }
    foreach ($created as [$principal, $cartId]) { delete_option($key($principal, $cartId)); }
    foreach ($products as $id) { $p = wc_get_product($id); if ($p && (!$retain || $id !== ($fixtureId ?? 0))) { $p->delete(true); } }
    if ($providerFixture) { remove_filter('pre_http_request', $fixtureHttp, PHP_INT_MAX); remove_filter('woocommerce_available_payment_gateways', $fixtureGateway, PHP_INT_MAX); remove_filter('pre_transient_theobroma_cdek_access_token', $fixtureToken, PHP_INT_MAX); }
    remove_filter('pre_wp_mail', $blockMail, PHP_INT_MAX);
    remove_filter('pre_http_request', $blockHttp, PHP_INT_MAX);
}
