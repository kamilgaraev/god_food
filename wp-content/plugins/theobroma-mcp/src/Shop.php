<?php

declare(strict_types=1);

namespace Theobroma\Mcp;

use InvalidArgumentException;
use Theobroma\Commerce\Checkout\DeliverySelectionStore;
use Theobroma\Commerce\Rest\DeliveryCheckoutController;

/** Guest shopping only. All prices, delivery payloads and order transitions are server-owned. */
final class Shop
{
    private const PREFIX = '_theobroma_mcp_cart_';
    private const TTL = 3600;
    private const ORDER_TTL = 2592000;
    private const QUOTE_TTL = 900;
    private const PAYMENT_TTL = 1200;
    private const MAX_LINES = 30;
    private const MAX_QUANTITY = 50;

    public static function publicTools(): array { return ['search_products', 'get_product']; }

    /** Remains registered even when MCP transport is disabled: native pay links must still expire. */
    public static function boot(): void
    {
        add_filter('woocommerce_order_needs_payment', [self::class, 'needsPayment'], PHP_INT_MAX, 2);
        add_filter('woocommerce_order_hold_stock_minutes', [self::class, 'holdMinutes'], PHP_INT_MAX, 2);
        add_action('theobroma_mcp_expire_order', [self::class, 'expireOrder']);
        add_filter('woocommerce_cancel_unpaid_order', [self::class, 'cancelUnpaid'], PHP_INT_MAX, 2);
    }

    public static function holdMinutes(int $minutes, \WC_Order $order): int
    {
        if (self::liveEnvironment()) { return $minutes; }
        $expires = (int) $order->get_meta('_theobroma_mcp_payment_expires_at', true);
        return $expires > 0 ? max(1, (int) ceil(($expires - time()) / 60)) : $minutes;
    }

    private static function liveEnvironment(): bool
    {
        return getenv('THEOBROMA_ENVIRONMENT') === 'production'
            && strtolower((string)parse_url(home_url('/'), PHP_URL_HOST)) === 'theobroma.one';
    }

    /** Woo otherwise limits unpaid cancellation to created_via checkout/store-api. */
    public static function cancelUnpaid(bool $cancel, \WC_Order $order): bool
    {
        if ($order->get_created_via() === 'theobroma-mcp' && $order->get_meta('_theobroma_mcp_ready', true) === 'yes'
            && !$order->is_paid() && $order->has_status('pending')) { return true; }
        return $cancel;
    }

    public static function needsPayment(bool $needsPayment, \WC_Order $order): bool
    {
        $expires = (int) $order->get_meta('_theobroma_mcp_payment_expires_at', true);
        return $expires > 0 && !$order->is_paid() && $expires <= time() ? false : $needsPayment;
    }

    public static function expireOrder(int $orderId): void
    {
        $order = wc_get_order($orderId);
        if (!$order instanceof \WC_Order || $order->get_meta('_theobroma_mcp_ready', true) !== 'yes' || $order->is_paid() || !$order->has_status(['pending', 'failed'])) { return; }
        $expires = (int) $order->get_meta('_theobroma_mcp_payment_expires_at', true);
        if ($expires <= 0 || $expires > time()) { return; }
        // A provider redirect may remain payable after the native URL deadline.
        // Live orders retain the store's ordinary Woo reservation/unpaid-order policy.
        if (self::liveEnvironment()) { return; }
        // DEV sandbox releases only reservation rows; no order status transition.
        // WooCommerce's ordinary unpaid-order lifecycle remains responsible for later cancellation.
        wc_release_stock_for_order($order);
    }


    public static function tools(): array
    {
        $str = static fn(int $max = 200): array => ['type' => 'string', 'maxLength' => $max];
        $id = ['type' => 'integer', 'minimum' => 1];
        $cart = ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$'];
        $line = self::object(['product_id' => $id, 'quantity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_QUANTITY]], ['product_id', 'quantity']);
        $items = ['type' => 'array', 'maxItems' => self::MAX_LINES, 'items' => $line];
        $customer = self::object(array_fill_keys(['first_name', 'last_name', 'phone', 'email'], $str()), ['first_name', 'last_name', 'phone', 'email']);
        $destination = self::object(array_fill_keys(['country', 'state', 'city', 'postcode', 'address', 'address_2'], $str()), ['country', 'city']);
        $delivery = self::object(['provider' => ['type' => 'string', 'enum' => ['cdek', 'ozon', 'local_pickup']], 'kind' => ['type' => 'string', 'enum' => ['pickup']], 'point_id' => $str(100), 'rate_id' => $str(100)], ['provider', 'kind']);
        $definitions = [
            ['search_products', 'Search the public published catalog; returned prices are current and may change before checkout.', ['query' => $str(100), 'page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 30]], [], true],
            ['get_product', 'Read a public product and its available variation IDs. Choose a variation ID for variable products.', ['product_id' => $id], ['product_id'], true],
            ['create_cart', 'Create an isolated guest cart for this bearer credential. Coupons and loyalty redemption are unsupported.', ['items' => $items], [], false],
            ['update_cart', 'Replace all cart lines with this list; an empty list clears the cart. Invalidates any checkout quote.', ['cart_id' => $cart, 'items' => $items], ['cart_id', 'items'], false],
            ['get_cart', 'Read this credential’s cart, refreshing canonical product prices and availability.', ['cart_id' => $cart], ['cart_id'], true],
            ['get_delivery_options', 'List supported delivery providers, countries and online payment methods. A quote verifies actual destination availability.', [], [], true],
            ['find_pickup_points', 'Find nearest CDEK and Ozon pickup points by country, city and address; omit provider to compare both. Returns distance in meters (straight line). Show the nearest suitable pickup address for purchaser confirmation. Without address, supply provider and (for Ozon) map viewport.', ['provider' => ['type' => 'string', 'enum' => ['cdek', 'ozon']], 'country' => $str(2), 'city' => $str(100), 'address' => $str(200), 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20], 'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000], 'left_bottom_lat' => ['type' => 'number', 'minimum' => -90, 'maximum' => 90], 'left_bottom_long' => ['type' => 'number', 'minimum' => -180, 'maximum' => 180], 'right_top_lat' => ['type' => 'number', 'minimum' => -90, 'maximum' => 90], 'right_top_long' => ['type' => 'number', 'minimum' => -180, 'maximum' => 180]], ['country', 'city'], true],
            ['quote_checkout', 'Calculate a server-priced checkout valid 15 minutes. Show the complete returned summary and terms/privacy links to the human and ask for explicit confirmation. No order or payment is created.', ['cart_id' => $cart, 'customer' => $customer, 'destination' => $destination, 'delivery' => $delivery, 'payment_method' => $str(100)], ['cart_id', 'customer', 'destination', 'delivery', 'payment_method'], false],
            ['confirm_checkout', 'Only after the human explicitly accepts this exact quote and the terms/privacy: create one pending guest WooCommerce order and return its native payment page. Never pays or creates a shipment. Repeating the same quote returns the same order.', ['cart_id' => $cart, 'quote_id' => $cart, 'confirmed' => ['type' => 'boolean', 'const' => true], 'terms_accepted' => ['type' => 'boolean', 'const' => true], 'privacy_accepted' => ['type' => 'boolean', 'const' => true]], ['cart_id', 'quote_id', 'confirmed', 'terms_accepted', 'privacy_accepted'], false],
            ['get_order_status', 'Read status of an order created from this cart by this credential. Never accepts an arbitrary order number.', ['cart_id' => $cart], ['cart_id'], true],
        ];
        return array_map(static fn(array $d): array => ['name' => $d[0], 'description' => $d[1], 'inputSchema' => self::object($d[2], $d[3]), 'annotations' => ['readOnlyHint' => $d[4], 'destructiveHint' => false, 'idempotentHint' => $d[4] || in_array($d[0], ['update_cart', 'confirm_checkout'], true), 'openWorldHint' => true]], $definitions);
    }

    private static function object(array $properties, array $required): array { return ['type' => 'object', 'properties' => $properties ?: (object) [], 'required' => $required, 'additionalProperties' => false]; }

    public function dispatch(string $tool, array $args, string $principal): array
    {
        $result = $this->dispatchInternal($tool, $args, $principal);
        if (class_exists(Sandbox::class) && Sandbox::enabled()) {
            $result['test_mode'] = true;
            $result['warning'] = 'Тестовый режим DEV: доставка и оплата имитируются. Деньги не списываются, реальные отправления не создаются.';
        }
        return $result;
    }

    private function dispatchInternal(string $tool, array $args, string $principal): array
    {
        $definition = null;
        foreach (self::tools() as $candidate) { if ($candidate['name'] === $tool) { $definition = $candidate; break; } }
        if (!$definition) { self::fail('Неизвестный инструмент.'); }
        self::validate($args, $definition['inputSchema']);
        if (!function_exists('WC') || !class_exists('WC_Cart')) { self::fail('Магазин временно недоступен.'); }
        if (in_array($tool, self::publicTools(), true)) {
            return $tool === 'search_products' ? $this->search($args) : $this->product((int) $args['product_id']);
        }
        if ($principal === '' || $principal === 'anonymous') { self::fail('Для корзины требуется отдельный гостевой ключ.'); }
        // Never attach a guest order to a logged-in browser user or an administrator.
        if (get_current_user_id() !== 0) { self::fail('Используйте гостевой MCP-ключ без авторизации WordPress.'); }
        $owner = hash_hmac('sha256', $principal, wp_salt('auth'));
        global $wpdb;
        $lock = 'tbmcp_' . substr($owner, 0, 56);
        // Connection-scoped lock is released by MySQL even if PHP dies. Never steal an active operation.
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== '1') { self::fail('Операция корзины уже выполняется. Повторите позже.'); }
        try {
            if ($tool === 'get_delivery_options' || $tool === 'find_pickup_points') {
                return $this->context([], $owner, fn(): array => $tool === 'get_delivery_options' ? $this->deliveryOptions() : $this->points($args));
            }
            if ($tool === 'create_cart') {
                $this->checkCartLimit($owner);
                $cartId = bin2hex(random_bytes(16));
                $state = ['id' => $cartId, 'owner' => $owner, 'expires' => time() + self::TTL, 'items' => $args['items'] ?? [], 'revision' => 1, 'quote' => null, 'order_id' => 0];
            } else {
                $cartId = $args['cart_id'];
                $state = get_option(self::key($owner, $cartId), null);
                if (!is_array($state) || !hash_equals($owner, (string) ($state['owner'] ?? '')) || (int) ($state['expires'] ?? 0) < time()) { self::fail('Корзина не найдена или срок доступа истёк.'); }
            }
            $key = self::key($owner, $cartId);
            if ($tool === 'get_order_status') { return $this->orderResult($state, $owner); }
            if ($tool === 'confirm_checkout' && (int) $state['order_id'] > 0) {
                if (!hash_equals((string) ($state['quote']['id'] ?? ''), $args['quote_id'])) { self::fail('Заказ уже создан по другому расчёту.'); }
                return $this->orderResult($state, $owner);
            }
            if ($tool === 'confirm_checkout' && is_array($state['quote']) && hash_equals((string) $state['quote']['id'], $args['quote_id'])) {
                // Recover before stock checks: a successfully saved order may already hold every unit.
                $existing = $this->existingOrders($owner, $args['quote_id']);
                if ($existing) {
                    if (count($existing) !== 1 || $existing[0]->get_meta('_theobroma_mcp_ready', true) !== 'yes') { self::fail('Заказ уже начал создаваться. Обратитесь в магазин, прежде чем повторять оформление.'); }
                    $state['order_id'] = $existing[0]->get_id();
                    $state['quote'] = ['id' => $args['quote_id']];
                    $state['expires'] = time() + self::ORDER_TTL;
                    update_option($key, $state, false);
                    return $this->orderResult($state, $owner);
                }
            }
            if ((int) $state['order_id'] > 0) { self::fail('Для нового заказа создайте новую корзину.'); }
            if ($tool === 'update_cart') { $state['items'] = $args['items']; $state['quote'] = null; ++$state['revision']; }
            // Store only after successful validation; a bad replacement never damages the previous cart.
            $result = $this->context($state, $owner, function () use ($tool, $args, $owner, $key, &$state): array {
                $this->loadItems($state['items']);
                if ($tool === 'quote_checkout') { return $this->quote($args, $state); }
                if ($tool === 'confirm_checkout') { return $this->confirm($args, $state, $owner, $key); }
                WC()->cart->calculate_totals();
                return $this->cartResult($state);
            });
            if (!update_option($key, $state, false) && get_option($key) !== $state) { self::fail('Не удалось сохранить корзину. Повторите позже.'); }
            return $result;
        } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
    }

    private static function key(string $owner, string $cartId): string { return self::PREFIX . substr($owner, 0, 32) . '_' . $cartId; }
    private static function fail(string $message): never { throw new InvalidArgumentException($message); }

    /** Strict runtime validation, including nested unknown fields, independent of the MCP client. */
    private static function validate(mixed $value, array $schema, string $path = 'arguments'): void
    {
        $type = $schema['type'];
        $valid = match ($type) { 'object' => is_array($value) && ($value === [] || !array_is_list($value)), 'array' => is_array($value) && array_is_list($value), 'integer' => is_int($value), 'number' => (is_int($value) || is_float($value)) && is_finite((float) $value), 'boolean' => is_bool($value), 'string' => is_string($value), default => false };
        if (!$valid) { self::fail('Некорректный тип поля ' . $path . '.'); }
        if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) { self::fail('Недопустимое значение поля ' . $path . '.'); }
        if (array_key_exists('const', $schema) && $value !== $schema['const']) { self::fail('Требуется явное подтверждение поля ' . $path . '.'); }
        if (isset($schema['minimum']) && $value < $schema['minimum'] || isset($schema['maximum']) && $value > $schema['maximum']) { self::fail('Значение поля ' . $path . ' вне допустимого диапазона.'); }
        if ($type === 'string' && (mb_strlen($value, 'UTF-8') > ($schema['maxLength'] ?? 1000) || isset($schema['pattern']) && !preg_match('/' . $schema['pattern'] . '/D', $value))) { self::fail('Некорректное поле ' . $path . '.'); }
        if ($type === 'object') {
            foreach ($schema['required'] as $required) { if (!array_key_exists($required, $value)) { self::fail('Обязательное поле ' . $path . '.' . $required . '.'); } }
            foreach ($value as $key => $child) {
                if (!array_key_exists($key, (array) $schema['properties'])) { self::fail('Неподдерживаемое поле в ' . $path . '.'); }
                self::validate($child, $schema['properties'][$key], $path . '.' . $key);
            }
        }
        if ($type === 'array') {
            if (count($value) > ($schema['maxItems'] ?? 100)) { self::fail('Слишком много позиций.'); }
            foreach ($value as $child) { self::validate($child, $schema['items'], $path . '[]'); }
        }
    }

    private function search(array $args): array
    {
        $query = new \WP_Query(['post_type' => 'product', 'post_status' => 'publish', 's' => sanitize_text_field($args['query'] ?? ''), 'posts_per_page' => $args['limit'] ?? 12, 'paged' => $args['page'] ?? 1, 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids', 'tax_query' => [['taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => ['exclude-from-catalog'], 'operator' => 'NOT IN']]]);
        $products = [];
        foreach ($query->posts as $id) { try { $products[] = $this->product((int) $id, false); } catch (InvalidArgumentException) {} }
        return ['products' => $products, 'page' => $args['page'] ?? 1, 'pages' => (int) $query->max_num_pages];
    }

    private function publicProduct(int $id): \WC_Product
    {
        $product = wc_get_product($id);
        if (!$product instanceof \WC_Product || $product->get_status() !== 'publish') { self::fail('Товар недоступен.'); }
        $parent = $product->is_type('variation') ? wc_get_product($product->get_parent_id()) : $product;
        if (!$parent || $parent->get_status() !== 'publish' || $parent->get_catalog_visibility() === 'hidden' || post_password_required($parent->get_id())) { self::fail('Товар недоступен.'); }
        return $product;
    }

    private function product(int $id, bool $includeVariations = true): array
    {
        $p = $this->publicProduct($id);
        $data = ['product_id' => $p->get_id(), 'name' => self::text($p->get_name()), 'type' => $p->get_type(), 'url' => $p->get_permalink(), 'description' => self::text($p->get_short_description() ?: $p->get_description(), 5000), 'currency' => get_woocommerce_currency(), 'price' => $p->get_price() === '' ? null : self::money(wc_get_price_to_display($p)), 'currency_minor_unit' => wc_get_price_decimals(), 'in_stock' => $p->is_in_stock(), 'purchasable' => $p->is_purchasable(), 'attributes' => [], 'images' => []];
        foreach (array_slice(array_unique(array_filter(array_merge([$p->get_image_id()], $p->get_gallery_image_ids()))), 0, 6) as $image) { $url = wp_get_attachment_image_url($image, 'large'); if ($url) { $data['images'][] = $url; } }
        if ($p->is_type('variation')) { $data['attributes'] = $p->get_variation_attributes(); $data['parent_id'] = $p->get_parent_id(); }
        if ($p->is_type('variable')) {
            $data['variation_count'] = count($p->get_children());
            if ($includeVariations) {
                $data['variations'] = [];
                foreach (array_slice($p->get_children(), 0, 50) as $variationId) {
                    try {
                        $v = $this->publicProduct((int) $variationId);
                        $data['variations'][] = ['product_id' => $v->get_id(), 'attributes' => $v->get_variation_attributes(), 'price' => $v->get_price() === '' ? null : self::money(wc_get_price_to_display($v)), 'in_stock' => $v->is_in_stock(), 'purchasable' => $v->is_purchasable()];
                    } catch (InvalidArgumentException) {}
                }
                $data['variations_truncated'] = $data['variation_count'] > 50;
            }
        }
        return $data;
    }

    private static function termsUrl(): string { return function_exists('theobroma_page_url') ? theobroma_page_url('Публичная оферта') : wc_get_page_permalink('terms'); }
    private static function privacyUrl(): string { return function_exists('theobroma_page_url') ? theobroma_page_url('Политика конфиденциальности') : get_privacy_policy_url(); }

    private static function money(mixed $value): string { return wc_format_decimal($value, wc_get_price_decimals()); }

    private static function text(string $value, int $limit = 1000): string { return mb_substr(html_entity_decode(wp_strip_all_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 0, $limit); }

    private function loadItems(array $items): void
    {
        $seen = [];
        foreach ($items as $line) {
            $p = $this->publicProduct($line['product_id']);
            if (!in_array($p->get_type(), ['simple', 'variation'], true) || !$p->is_purchasable() || !$p->is_in_stock() || $p->is_virtual() || $p->is_downloadable()) { self::fail('В корзине недоступный товар. Выберите продаваемый физический товар или конкретный вариант.'); }
            if (isset($seen[$p->get_id()])) { self::fail('Объедините одинаковые товары в одну позицию.'); }
            $seen[$p->get_id()] = true;
            $quantity = $line['quantity'];
            if ($p->is_sold_individually() && $quantity !== 1 || !$p->has_enough_stock($quantity)) { self::fail('Запрошенное количество товара недоступно.'); }
            $variation = $p->is_type('variation');
            $productId = $variation ? $p->get_parent_id() : $p->get_id();
            $variationId = $variation ? $p->get_id() : 0;
            $attributes = $variation ? $p->get_variation_attributes() : [];
            // Attributes with "any" require a choice; accepting them would create an ambiguous variant.
            if (in_array('', $attributes, true)) { self::fail('Для этого варианта требуется выбор на странице товара.'); }
            if (!apply_filters('woocommerce_add_to_cart_validation', true, $productId, $quantity, $variationId, $attributes) || !WC()->cart->add_to_cart($productId, $quantity, $variationId, $attributes)) { self::fail('Не удалось добавить товар. Проверьте доступность на сайте.'); }
        }
        $errors = WC()->cart->check_cart_item_stock();
        if (is_wp_error($errors)) { self::fail('Недостаточно свободного остатка товаров.'); }
    }

    private function cartResult(array $state): array
    {
        $lines = [];
        foreach (WC()->cart->get_cart() as $line) { $lines[] = ['product_id' => $line['variation_id'] ?: $line['product_id'], 'name' => self::text($line['data']->get_name()), 'quantity' => (int) $line['quantity'], 'subtotal' => self::money($line['line_subtotal']), 'total' => self::money($line['line_total']), 'tax' => self::money($line['line_tax'])]; }
        $totals = WC()->cart->get_totals();
        return ['cart_id' => $state['id'], 'revision' => $state['revision'], 'expires_at' => gmdate('c', $state['expires']), 'currency' => get_woocommerce_currency(), 'currency_minor_unit' => wc_get_price_decimals(), 'items' => $lines, 'totals' => array_map([self::class, 'money'], array_intersect_key($totals, array_flip(['subtotal', 'subtotal_tax', 'discount_total', 'discount_tax', 'shipping_total', 'shipping_tax', 'cart_contents_total', 'cart_contents_tax', 'fee_total', 'fee_tax', 'total', 'total_tax']))), 'shipping_included' => false];
    }

    /** The only supported integration is the hosted online redirect. No gateway API is called here. */
    private function gateways(bool $availableOnly = true): array
    {
        $result = [];
        foreach (($availableOnly ? WC()->payment_gateways()->get_available_payment_gateways() : WC()->payment_gateways()->payment_gateways()) as $id => $gateway) {
            if (class_exists(Sandbox::class) && Sandbox::active()) {
                if ($id === 'theobroma_mcp_test' && $gateway->enabled === 'yes') { $result[$id] = $gateway; }
            } elseif ($id === 'yookassa_epl' && $gateway->enabled === 'yes' && is_a($gateway, 'YooKassaGatewayEPL')) { $result[$id] = $gateway; }
        }
        return $result;
    }

    private function deliveryOptions(): array
    {
        $settings = (array) get_option('theobroma_commerce_settings', []);
        $providers = [];
        if ($this->localPickupEnabled()) { $providers[] = ['provider' => 'local_pickup', 'kinds' => ['pickup'], 'availability' => 'A quote verifies the configured pickup zone for your destination.']; }
        if (class_exists('Cdek\\CdekApi') || ($settings['cdek_enabled'] ?? '') === 'yes') { $providers[] = ['provider' => 'cdek', 'kinds' => ['pickup']]; }
        $ozonSecret = defined('THEOBROMA_OZON_CLIENT_SECRET') ? (string)constant('THEOBROMA_OZON_CLIENT_SECRET') : (string)($settings['ozon_client_secret'] ?? '');
        $ozonId = defined('THEOBROMA_OZON_CLIENT_ID') ? (string)constant('THEOBROMA_OZON_CLIENT_ID') : (string)($settings['ozon_client_id'] ?? '');
        if (trim($ozonId) !== '' && trim($ozonSecret) !== '') { $providers[] = ['provider' => 'ozon', 'kinds' => ['pickup'], 'availability' => 'Available only for a cart whose every product has an Ozon SKU; a quote verifies eligibility and destination.']; }
        return ['providers' => $providers, 'countries' => array_intersect_key(WC()->countries->get_shipping_countries(), WC()->countries->get_allowed_countries()), 'payment_methods' => array_values(array_map(static fn($g): array => ['id' => $g->id, 'title' => self::text($g->get_title())], $this->gateways(false))), 'unsupported' => ['coupons', 'loyalty_redemption', 'cash_on_delivery', 'saved_payment_methods', 'subscriptions'], 'terms_url' => self::termsUrl(), 'privacy_url' => self::privacyUrl()];
    }

    private function localPickupEnabled(): bool
    {
        if (!class_exists('WC_Shipping_Zones') || !class_exists('WC_Shipping_Zone')) { return false; }
        $zones = \WC_Shipping_Zones::get_zones();
        $zones[] = ['shipping_methods' => (new \WC_Shipping_Zone(0))->get_shipping_methods(true)];
        foreach ($zones as $zone) {
            foreach ((array)($zone['shipping_methods'] ?? []) as $method) {
                if ($method->id === 'local_pickup' && $method->enabled === 'yes') { return true; }
            }
        }
        return false;
    }

    private function points(array $args): array
    {
        $country = strtoupper(trim($args['country']));
        if (!isset(WC()->countries->get_shipping_countries()[$country]) || !isset(WC()->countries->get_allowed_countries()[$country]) || trim($args['city']) === '') { self::fail('Выберите доступную страну и город доставки.'); }
        $args['country'] = $country;
        $providers = array_values(array_intersect(['cdek','ozon'], array_column($this->deliveryOptions()['providers'], 'provider')));
        if (trim($args['address'] ?? '') !== '') {
            return PickupSearch::find($args, $providers, function(array $input): array {
                $request = new \WP_REST_Request('GET');
                $request->set_query_params(['country'=>$input['country'], 'query'=>$input['city'].', '.$input['address'], 'type'=>'address']);
                $response = (new DeliveryCheckoutController())->suggestions($request);
                if (is_wp_error($response)) { self::fail('Поиск адреса временно недоступен. Повторите позже.'); }
                return PickupSearch::selectAddress($input, (array)($response->get_data()['suggestions'] ?? []));
            }, fn(string $provider, array $viewport): array => $this->loadPoints(array_merge($args, $viewport, ['provider'=>$provider])));
        }
        if (!isset($args['provider']) || !in_array($args['provider'], $providers, true)) { self::fail('Укажите адрес для поиска ближайших ПВЗ или доступную службу доставки.'); }
        $points = $this->loadPoints($args);
        $offset = $args['offset'] ?? 0;
        return ['provider'=>$args['provider'], 'points'=>array_slice($points,$offset,100), 'total'=>count($points), 'next_offset'=>count($points)>$offset+100 ? $offset+100 : null];
    }

    private function loadPoints(array $args): array
    {
        $country = $args['country'];
        try {
            if ($args['provider'] === 'cdek' && class_exists('Cdek\\CdekApi') && !(class_exists(Sandbox::class) && Sandbox::active())) {
                $api = new \Cdek\CdekApi();
                $city = $api->cityGet(sanitize_text_field($args['city']), '', $country);
                if (!is_array($city) || empty($city['code'])) { self::fail('Город службы доставки не найден.'); }
                $raw = json_decode($api->officeListRaw((string) $city['code']), true);
                if (!is_array($raw)) { self::fail('Пункты выдачи временно недоступны.'); }
                $points = [];
                foreach ($raw as $p) {
                    if (!is_array($p) || empty($p['code']) || ($p['location']['country_code'] ?? '') !== $country || (int) ($p['location']['city_code'] ?? 0) !== (int) $city['code']) { continue; }
                    $points[] = $this->officialPoint($p);
                }
            } else {
                $request = new \WP_REST_Request('GET');
                $request->set_query_params($args);
                $response = (new DeliveryCheckoutController())->points($request);
                if (is_wp_error($response)) { self::fail('Пункты выдачи временно недоступны. Проверьте город и службу доставки.'); }
                $points = (array) ($response->get_data()['points'] ?? []);
                $points = array_map(fn(array $p): array => $this->safePoint($p), $points);
            }
        } catch (\Throwable) { self::fail('Пункты выдачи временно недоступны. Проверьте город и службу доставки.'); }
        return $points;
    }

    private function officialPoint(array $p): array
    {
        return $this->safePoint(['id' => $p['code'] ?? '', 'name' => $p['name'] ?? '', 'address' => $p['location']['address_full'] ?? $p['location']['address'] ?? '', 'latitude' => $p['location']['latitude'] ?? null, 'longitude' => $p['location']['longitude'] ?? null]);
    }

    private function safePoint(array $p): array
    {
        return ['id' => self::text((string) ($p['id'] ?? ''), 100), 'name' => self::text((string) ($p['name'] ?? ''), 200), 'address' => self::text((string) ($p['address'] ?? ''), 500), 'latitude' => isset($p['latitude']) ? (float) $p['latitude'] : null, 'longitude' => isset($p['longitude']) ? (float) $p['longitude'] : null];
    }

    private function checkoutInput(array $args): array
    {
        $customer = array_map('sanitize_text_field', $args['customer']);
        foreach ($customer as $value) { if (trim($value) === '') { self::fail('Заполните имя, фамилию, телефон и электронную почту.'); } }
        if (!is_email($customer['email']) || !\WC_Validation::is_phone($customer['phone'])) { self::fail('Проверьте телефон и электронную почту.'); }
        $destination = array_merge(array_fill_keys(['country', 'state', 'city', 'postcode', 'address', 'address_2'], ''), array_map('sanitize_text_field', $args['destination']));
        $destination['country'] = strtoupper($destination['country']);
        if (!isset(WC()->countries->get_shipping_countries()[$destination['country']]) || !isset(WC()->countries->get_allowed_countries()[$destination['country']]) || trim($destination['city']) === '') { self::fail('Выберите доступную страну и город доставки.'); }
        $delivery = $args['delivery'];
        if ($delivery['kind'] !== 'pickup') { self::fail('Доставка доступна только до ПВЗ. Выберите ближайший пункт через find_pickup_points.'); }
        if ($delivery['provider'] === 'local_pickup' && $delivery['kind'] !== 'pickup') { self::fail('Самовывоз доступен только в режиме pickup.'); }
        if ($delivery['provider'] !== 'local_pickup' && $delivery['kind'] === 'pickup' && empty($delivery['point_id'])) { self::fail('Выберите пункт выдачи.'); }
        return ['customer' => $customer, 'destination' => $destination, 'delivery' => $delivery, 'payment_method' => $args['payment_method']];
    }

    private function setCustomer(array $input): void
    {
        $address = array_merge($input['customer'], $input['destination']);
        $address['address_1'] = $address['address'];
        unset($address['address']);
        foreach ($address as $field => $value) {
            foreach (['billing', 'shipping'] as $prefix) {
                $method = 'set_' . $prefix . '_' . $field;
                if (is_callable([WC()->customer, $method])) { WC()->customer->$method($value); }
            }
            // Official CDEK getters first read these isolated session values.
            WC()->session->set('official_cdek_' . $field, $value);
        }
        WC()->customer->set_calculated_shipping(true);
        add_filter('woocommerce_cart_ready_to_calc_shipping', '__return_true', PHP_INT_MAX);
        WC()->session->set('chosen_payment_method', $input['payment_method']);
    }

    private function prepareDelivery(array $input, bool $refresh): array
    {
        $delivery = $input['delivery'];
        $provider = $delivery['provider'];
        $kind = $delivery['kind'];
        $point = null;
        if ($provider === 'cdek' && class_exists('Cdek\\CdekApi') && !(class_exists(Sandbox::class) && Sandbox::active())) {
            if ($kind === 'pickup') {
                try {
                    $api = new \Cdek\CdekApi();
                    $city = $api->cityGet($input['destination']['city'], $input['destination']['postcode'], $input['destination']['country']);
                    $raw = $api->officeGet($delivery['point_id']);
                    if (!$raw || !$city || ($raw['code'] ?? '') !== $delivery['point_id'] || ($raw['location']['country_code'] ?? '') !== $input['destination']['country'] || (int) ($raw['location']['city_code'] ?? 0) !== (int) ($city['code'] ?? -1)) { self::fail('Пункт выдачи не соответствует выбранному городу.'); }
                    $point = $this->officialPoint($raw);
                    WC()->session->set('official_cdek_office_code', $point['id']);
                } catch (\Throwable) { self::fail('Не удалось проверить пункт выдачи. Повторите расчёт.'); }
            }
        } elseif ($provider !== 'local_pickup') {
            if ($refresh) {
                $request = new \WP_REST_Request('POST');
                $request->set_body_params(array_merge($input['customer'], $input['destination'], $delivery));
                $response = (new DeliveryCheckoutController())->quote($request);
                if (is_wp_error($response)) { self::fail('Не удалось рассчитать выбранную доставку. Повторите расчёт или выберите другой способ.'); }
            }
            $selection = (new DeliverySelectionStore())->load();
            if (!$selection || !$selection->isConfirmed()) { self::fail('Подтверждённый расчёт доставки отсутствует.'); }
            $point = $this->safePoint($selection->toArray()['point']);
        }
        (new \Theobroma\Commerce\Checkout\ShippingRateCache())->invalidate();
        WC()->shipping()->reset_shipping();
        WC()->cart->calculate_totals();
        $packages = WC()->shipping()->get_packages();
        if (count($packages) !== 1) { self::fail('Для этой корзины недоступна доставка одним отправлением.'); }
        $rates = [];
        foreach ((array) ($packages[0]['rates'] ?? []) as $rate) {
            $method = $rate->get_method_id();
            $meta = $rate->get_meta_data();
            $match = $provider === 'local_pickup' ? $method === 'local_pickup' : $method === 'theobroma_' . $provider;
            if ($match) { $match = $provider === 'local_pickup' || (($meta['theobroma_requires_selection'] ?? '') !== 'yes' && ($meta['theobroma_delivery_kind'] ?? '') === $kind); }
            if ($provider === 'cdek' && $method === 'official_cdek' && !(class_exists(Sandbox::class) && Sandbox::active())) {
                $tariff = (int) ($meta[\Cdek\MetaKeys::TARIFF_CODE] ?? 0);
                $match = $tariff > 0 && \Cdek\Model\Tariff::isToOffice($tariff) === ($kind === 'pickup');
                if ($match && $kind === 'pickup') { $match = ($meta[\Cdek\MetaKeys::OFFICE_CODE] ?? '') === ($point['id'] ?? ''); }
            }
            if ($match && (empty($delivery['rate_id']) || $delivery['rate_id'] === $rate->get_id())) { $rates[$rate->get_id()] = $rate; }
        }
        if (!$rates) { self::fail('Выбранный способ доставки недоступен для этого адреса и корзины.'); }
        uasort($rates, static fn($a, $b): int => (float) $a->get_cost() <=> (float) $b->get_cost());
        $rate = reset($rates);
        WC()->session->set('chosen_shipping_methods', [$rate->get_id()]);
        WC()->cart->calculate_totals();
        if (!isset($this->gateways()[$input['payment_method']])) { self::fail('Этот способ оплаты недоступен. Выберите доступную онлайн-оплату из get_delivery_options.'); }
        if ((float) WC()->cart->get_total('edit') <= 0 || !WC()->cart->needs_payment()) { self::fail('Заказ без онлайн-оплаты через MCP не поддерживается.'); }
        return ['provider' => $provider, 'kind' => $kind, 'point' => $point, 'rate_id' => $rate->get_id(), 'label' => self::text($rate->get_label()), 'cost' => self::money($rate->get_cost()), 'taxes' => array_map([self::class, 'money'], $rate->get_taxes())];
    }

    private function checkoutData(array $input, array $delivery): array
    {
        $data = ['shipping_method' => [$delivery['rate_id']], 'payment_method' => $input['payment_method'], 'terms' => 1, 'terms-field' => 1, 'ship_to_different_address' => 0, 'createaccount' => 0, 'order_comments' => ''];
        foreach (array_merge($input['customer'], $input['destination']) as $field => $value) {
            $field = $field === 'address' ? 'address_1' : $field;
            $data['billing_' . $field] = $value;
            if (!in_array($field, ['email', 'phone'], true)) { $data['shipping_' . $field] = $value; }
        }
        return $data;
    }

    private function validateCheckout(array $input, array $delivery): array
    {
        if (get_option('woocommerce_enable_guest_checkout', 'yes') !== 'yes') { self::fail('Гостевое оформление недоступно. Оформите заказ на сайте.'); }
        $data = $this->checkoutData($input, $delivery);
        // Dry-run quote validation is not a recorded consent or an order. Confirmation records consent below.
        $data['theobroma_privacy_consent'] = '1';
        $_POST = $data;
        $_REQUEST = $data;
        $_POST['theobroma_cdek_point'] = $delivery['point']['id'] ?? '';
        $_REQUEST['theobroma_cdek_point'] = $_POST['theobroma_cdek_point'];
        wc_clear_notices();
        do_action('woocommerce_checkout_process');
        $errors = new \WP_Error();
        $checkout = new GuestCheckout();
        $checkout->validateGuest($data, $errors);
        if ($errors->has_errors() || wc_notice_count('error') > 0) { self::fail('Оформление не прошло проверку магазина. Проверьте контакты и адрес или продолжите на сайте.'); }
        return $data;
    }

    private function quote(array $args, array &$state): array
    {
        if (!$state['items']) { self::fail('Добавьте товары в корзину.'); }
        $input = $this->checkoutInput($args);
        $this->setCustomer($input);
        $delivery = $this->prepareDelivery($input, true);
        $this->validateCheckout($input, $delivery);
        $summary = $this->summary($state, $input, $delivery);
        $state['quote'] = ['id' => bin2hex(random_bytes(16)), 'expires' => time() + self::QUOTE_TTL, 'revision' => $state['revision'], 'input' => $input, 'session' => WC()->session->get_session_data(), 'summary' => $summary, 'fingerprint' => $this->fingerprint($summary)];
        return ['quote_id' => $state['quote']['id'], 'expires_at' => gmdate('c', $state['quote']['expires']), 'summary' => $summary, 'requires_explicit_confirmation' => true, 'requires_terms_acceptance' => true, 'requires_privacy_acceptance' => true];
    }

    private function summary(array $state, array $input, array $delivery): array
    {
        $summary = $this->cartResult($state);
        $summary['shipping_included'] = true;
        if (class_exists(Sandbox::class) && Sandbox::active()) { $summary['test_mode'] = true; $summary['warning'] = 'Тестовая доставка и оплата DEV. Не является реальным предложением перевозчика или платёжного сервиса.'; }
        return $summary + ['customer' => $input['customer'], 'destination' => $input['destination'], 'delivery' => $delivery, 'payment_method' => $input['payment_method'], 'payment_title' => self::text($this->gateways()[$input['payment_method']]->get_title()), 'terms_url' => self::termsUrl(), 'privacy_url' => self::privacyUrl()];
    }

    private function fingerprint(array $summary): string
    {
        // Include canonical product dimensions/tax configuration as delivery can depend on them.
        $products = [];
        foreach (WC()->cart->get_cart() as $line) { $p = $line['data']; $products[] = [$p->get_id(), $p->get_price(), $p->get_tax_status(), $p->get_tax_class(), $p->get_weight(), $p->get_length(), $p->get_width(), $p->get_height(), $line['quantity']]; }
        return hash('sha256', wp_json_encode([$summary, $products]));
    }

    private function existingOrders(string $owner, string $quoteId): array
    {
        $meta = [['key' => '_theobroma_mcp_quote', 'value' => $quoteId, 'compare' => '='], ['key' => '_theobroma_mcp_owner', 'value' => $owner, 'compare' => '=']];
        $query = ['limit' => 2, 'return' => 'objects', 'status' => array_keys(wc_get_order_statuses())];
        if (class_exists('Automattic\\WooCommerce\\Utilities\\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            return wc_get_orders($query + ['meta_query' => $meta]);
        }
        // CPT WC_Order_Query ignores meta_query. Map a private query flag only for this exact call.
        $filter = static function (array $wpQuery, array $queryVars) use ($meta): array {
            if (!empty($queryVars['theobroma_mcp_recovery'])) { $wpQuery['meta_query'] = array_merge((array) ($wpQuery['meta_query'] ?? []), $meta); }
            return $wpQuery;
        };
        add_filter('woocommerce_order_data_store_cpt_get_orders_query', $filter, 10, 2);
        try { return wc_get_orders($query + ['theobroma_mcp_recovery' => true]); }
        finally { remove_filter('woocommerce_order_data_store_cpt_get_orders_query', $filter, 10); }
    }

    private function confirm(array $args, array &$state, string $owner, string $key): array
    {
        $quote = $state['quote'];
        if (!is_array($quote) || !hash_equals((string) $quote['id'], $args['quote_id']) || $quote['expires'] < time() || $quote['revision'] !== $state['revision']) { self::fail('Расчёт истёк или корзина изменилась. Выполните новый расчёт и подтвердите его.'); }
        $input = $quote['input'];
        if (($input['delivery']['kind'] ?? '') !== 'pickup') { self::fail('Доставка доступна только до ПВЗ. Получите новый расчёт с пунктом выдачи.'); }
        $this->setCustomer($input);
        foreach ($quote['session'] as $name => $value) { WC()->session->set($name, maybe_unserialize($value)); }
        $delivery = $this->prepareDelivery($input, false);
        $data = $this->validateCheckout($input, $delivery);
        if (!hash_equals($quote['fingerprint'], $this->fingerprint($this->summary($state, $input, $delivery)))) { self::fail('Цена, доставка или условия изменились. Получите новый расчёт и новое подтверждение.'); }
        add_action('woocommerce_checkout_create_order', static function ($order) use ($owner, $quote): void {
            $order->set_customer_id(0);
            $order->set_status('pending');
            $order->set_created_via('theobroma-mcp');
            if (class_exists(Sandbox::class) && Sandbox::active()) { $order->update_meta_data('_theobroma_mcp_sandbox', 'yes'); }
            $order->update_meta_data('_theobroma_mcp_owner', $owner);
            $order->update_meta_data('_theobroma_mcp_quote', $quote['id']);
            $order->update_meta_data('_theobroma_mcp_payment_expires_at', time() + self::PAYMENT_TTL);
            $order->update_meta_data('_theobroma_mcp_consent', ['version' => 1, 'accepted_at' => gmdate('c'), 'terms_url' => $quote['summary']['terms_url'], 'privacy_url' => $quote['summary']['privacy_url'], 'terms_accepted' => true, 'privacy_accepted' => true]);
        }, PHP_INT_MAX);
        global $wpdb;
        $lock = 'tbmcp_' . substr($owner, 0, 56);
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s) = CONNECTION_ID()', $lock)) !== '1') { self::fail('Соединение корзины изменилось. Повторите проверку заказа.'); }
        $orderId = (new GuestCheckout())->create_order($data);
        if (is_wp_error($orderId) || !$orderId) { self::fail('Не удалось создать заказ. Проверьте состояние корзины перед повтором.'); }
        $order = wc_get_order($orderId);
        if (!$order || $order->get_customer_id() !== 0 || !$order->has_status('pending') || $order->is_paid() || !hash_equals($owner, (string) $order->get_meta('_theobroma_mcp_owner', true))) { self::fail('Заказ требует проверки магазина.'); }
        // Core hooks reserve stock atomically. Keep this explicit fallback for supported older Woo versions.
        if (!has_action('woocommerce_checkout_order_created', 'wc_reserve_stock_for_order')) {
            try { wc_reserve_stock_for_order($order); } catch (\Throwable) { $order->update_status('failed'); self::fail('Остаток изменился. Получите новый расчёт.'); }
        }
        $order->update_meta_data('_theobroma_mcp_ready', 'yes');
        $order->save();
        wp_schedule_single_event((int) $order->get_meta('_theobroma_mcp_payment_expires_at', true) + 1, 'theobroma_mcp_expire_order', [(int) $orderId]);
        $state['order_id'] = (int) $orderId;
        $state['quote'] = ['id' => $quote['id']];
        $state['expires'] = time() + self::ORDER_TTL;
        if (!update_option($key, $state, false) && get_option($key) !== $state) { self::fail('Заказ создан, но подтверждение требует проверки магазина. Не создавайте новую корзину.'); }
        do_action('woocommerce_checkout_order_processed', (int) $orderId, $data, $order);
        return $this->orderResult($state, $owner);
    }

    private function orderResult(array $state, string $owner): array
    {
        $order = !empty($state['order_id']) ? wc_get_order((int) $state['order_id']) : null;
        if (!$order instanceof \WC_Order || !hash_equals($owner, (string) $order->get_meta('_theobroma_mcp_owner', true)) || !hash_equals((string) ($state['quote']['id'] ?? ''), (string) $order->get_meta('_theobroma_mcp_quote', true)) || $order->get_meta('_theobroma_mcp_ready', true) !== 'yes') { self::fail('Заказ не найден для этой корзины.'); }
        return ['cart_id' => $state['id'], 'order_id' => $order->get_id(), 'order_number' => (string) $order->get_order_number(), 'status' => $order->get_status(), 'paid' => $order->is_paid(), 'currency' => $order->get_currency(), 'total' => $order->get_total(), 'currency_minor_unit' => wc_get_price_decimals(), 'payment_url' => $order->needs_payment() ? $order->get_checkout_payment_url() : null, 'payment_expires_at' => gmdate('c', (int) $order->get_meta('_theobroma_mcp_payment_expires_at', true)), 'payment_requires_human_action' => $order->needs_payment()];
    }

    /** Request-scoped WC state: no cookie/session handler, user mutation or customer persistence. */
    private function context(array $state, string $owner, callable $callback): array
    {
        require_once __DIR__ . '/GuestSession.php';
        require_once __DIR__ . '/GuestCheckout.php';
        global $wp_filter, $wp_actions;
        $hooks = [];
        foreach ($wp_filter as $name => $hook) { $hooks[$name] = clone $hook; }
        $actions = $wp_actions;
        $old = [WC()->session, WC()->cart, WC()->customer, $_POST, $_REQUEST];
        $shipping = WC()->shipping();
        $shippingState = [$shipping->packages, $shipping->shipping_methods, $shipping->enabled];
        try {
            // Old carts otherwise recalculate on add-to-cart and write to browser/user sessions.
            foreach ($wp_filter as $name => $hook) {
                foreach ($hook->callbacks as $priority => $callbacks) {
                    foreach ($callbacks as $entry) {
                        $fn = $entry['function'];
                        $object = is_array($fn) ? ($fn[0] ?? null) : $fn;
                        if (is_object($object) && ($object instanceof \WC_Cart || $object instanceof \WC_Cart_Session || $object instanceof \WC_Session || is_a($object, 'Cdek\\Actions\\DispatchOrderAutomationAction'))) { remove_filter($name, $fn, $priority); }
                    }
                }
            }
            do_action('theobroma_mcp_context_enter');
            if (class_exists(Sandbox::class) && Sandbox::active()) {
                // Block unsupported shipping engines before native Woo rate calculation can call them.
                add_filter('woocommerce_shipping_official_cdek_is_available', '__return_false', PHP_INT_MAX);
                add_filter('woocommerce_shipping_methods', static fn(array $methods): array => array_intersect_key($methods, array_flip(['theobroma_cdek', 'local_pickup'])), PHP_INT_MAX);
                add_filter('woocommerce_shipping_zone_shipping_methods', static fn(array $methods): array => array_filter($methods, static fn($method): bool => in_array($method->id, ['theobroma_cdek', 'local_pickup'], true)), PHP_INT_MAX);
            }
            WC()->session = new GuestSession($owner);
            WC()->customer = new \WC_Customer(0, false);
            $_POST = $_REQUEST = [];
            $wp_actions['woocommerce_load_cart_from_session'] = 1;
            add_filter('woocommerce_cart_session_initialize', '__return_false', PHP_INT_MAX);
            add_filter('woocommerce_cart_ready_to_calc_shipping', '__return_false', PHP_INT_MAX);
            add_filter('woocommerce_checkout_customer_id', '__return_zero', PHP_INT_MAX);
            WC()->cart = new \WC_Cart();
            $shipping->reset_shipping();
            return $callback();
        } finally {
            do_action('theobroma_mcp_context_leave');
            [WC()->session, WC()->cart, WC()->customer, $_POST, $_REQUEST] = $old;
            [$shipping->packages, $shipping->shipping_methods, $shipping->enabled] = $shippingState;
            $wp_filter = $hooks;
            $wp_actions = $actions;
        }
    }

    private function checkCartLimit(string $owner): void
    {
        global $wpdb;
        $names = $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 100", $wpdb->esc_like(self::PREFIX . substr($owner, 0, 32) . '_') . '%'));
        $active = 0;
        $stored = 0;
        foreach ($names as $name) {
            $state = get_option($name);
            if (!is_array($state) || (int) ($state['expires'] ?? 0) < time()) { delete_option($name); continue; }
            ++$stored;
            if (empty($state['order_id'])) { ++$active; }
        }
        if ($active >= 10 || $stored >= 60) { self::fail('Достигнут лимит корзин для этого ключа. Используйте существующую корзину.'); }
    }

    /** Expired carts contain contact data and are removed by the plugin's hourly maintenance hook. */
    public static function cleanup(): void
    {
        global $wpdb;
        $cursor = (int) get_option('_theobroma_mcp_cleanup_cursor', 0);
        // Scan forward so long-lived order capabilities cannot starve expiry of newer contact drafts.
        for ($batch = 0; $batch < 5; ++$batch) {
            $rows = $wpdb->get_results($wpdb->prepare("SELECT option_id, option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_id > %d ORDER BY option_id ASC LIMIT 1000", $wpdb->esc_like(self::PREFIX) . '%', $cursor), ARRAY_A);
            foreach ($rows as $row) {
                $cursor = (int) $row['option_id'];
                $state = get_option($row['option_name']);
                if (is_array($state) && (int) ($state['expires'] ?? 0) < time()) { delete_option($row['option_name']); }
            }
            if (count($rows) < 1000) { $cursor = 0; break; }
        }
        update_option('_theobroma_mcp_cleanup_cursor', $cursor, false);
    }
}
