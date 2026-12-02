<?php
declare(strict_types=1);

define('THEOBROMA_MCP_DEV', !in_array('--dev-constant-off', $argv, true));
putenv('THEOBROMA_ENVIRONMENT=staging');
$site = 'https://theobroma.uit-dev.ru';
$options = ['theobroma_mcp_sandbox' => true];
$orders = [];
$notices = [];
$endpoint = '';
$queryId = 0;
function home_url($path = '/') { return $GLOBALS['site'] . $path; }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function wp_json_encode($value) { return json_encode($value, JSON_THROW_ON_ERROR); }
function wp_unslash($value) { return stripslashes($value); }
function add_action(...$args) {}
function add_filter(...$args) {}
function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES); }
function is_wc_endpoint_url($value) { return $GLOBALS['endpoint'] === $value; }
function get_query_var($value) { return $GLOBALS['queryId']; }
function wc_get_order($id) { return $GLOBALS['orders'][$id] ?? false; }
function wc_add_notice($text, $type) { $GLOBALS['notices'][] = $text; }
function WC() { return new class {
    public function payment_gateways() { return new class {
        public function payment_gateways() { return [\Theobroma\Mcp\Sandbox::GATEWAY => $GLOBALS['gateway'], 'real_gateway' => (object) []]; }
    }; }
}; }
class WC_Payment_Gateway {
    public $id, $method_title, $method_description, $title, $description, $has_fields, $enabled, $supports;
    public function get_return_url($order) { return 'https://theobroma.uit-dev.ru/order-received/' . $order->id; }
}
class WC_Order {
    public int $id;
    public array $meta = ['_theobroma_mcp_sandbox' => 'yes', '_theobroma_mcp_ready' => 'yes'];
    public string $method = 'theobroma_mcp_test';
    public string $status = 'pending';
    public bool $paid = false;
    public bool $needs = true;
    public string $key = 'wc_order_sandbox_secret_not_logged';
    public int $saves = 0;
    public function __construct(int $id) { $this->id = $id; }
    public function get_meta($key, $single = true) { return $this->meta[$key] ?? ''; }
    public function get_payment_method() { return $this->method; }
    public function get_order_key() { return $this->key; }
    public function has_status($status) { return $this->status === $status; }
    public function is_paid() { return $this->paid; }
    public function needs_payment() { return $this->needs; }
    public function update_meta_data($key, $value) { $this->meta[$key] = $value; }
    public function save() { ++$this->saves; }
    public function payment_complete() { throw new RuntimeException('Sandbox must not call payment_complete'); }
    public function update_status($status) { throw new RuntimeException('Sandbox must not change order status'); }
}
require __DIR__ . '/../src/Sandbox.php';
require __DIR__ . '/../src/SandboxGateway.php';
use Theobroma\Mcp\Sandbox;
use Theobroma\Mcp\SandboxGateway;
$checks = 0;
function check($ok, string $label): void { ++$GLOBALS['checks']; if (!$ok) { throw new RuntimeException('FAIL ' . $label); } }
if (!THEOBROMA_MCP_DEV) {
    Sandbox::enter();
    check(!Sandbox::enabled() && !Sandbox::active(), 'constant gate blocks sandbox');
    check(Sandbox::registerGateway([]) === [], 'disabled constant cannot register gateway');
    echo "Sandbox constant gate: {$checks} checks passed.\n"; exit;
}
$gateway = new SandboxGateway();
$orders[1] = $order = new WC_Order(1);
$blocked = new stdClass();
$read = static fn(string $url, string $method = 'GET') => Sandbox::fixture($blocked, ['method' => $method], $url);
check(Sandbox::enabled() && !Sandbox::active(), 'configured but outside MCP context');
check($read('https://api.cdek.ru/v2/location/cities') === $blocked, 'outside context preserves network guard');
check(Sandbox::availableGateways([]) === [], 'ordinary checkout does not expose test gateway');
Sandbox::enter();
check(Sandbox::active(), 'context enables fixtures');
Sandbox::enter(); Sandbox::leave();
check(Sandbox::active(), 'nested contexts remain active until outer leave');
check(Sandbox::fixtureToken(null)['token'] === 'mcp-local-sandbox-not-a-provider-credential', 'local token avoids carrier authentication');
$cities = json_decode($read('https://api.cdek.ru/v2/location/cities?city=Москва')['body'], true);
check($cities[0]['code'] === 44, 'deterministic city lookup');
$sender = json_decode($read('https://api.cdek.ru/v2/deliverypoints?code=SENDER-TEST&is_reception=1')['body'], true);
check($sender[0]['code'] === 'SENDER-TEST' && $sender[0]['is_reception'] === true, 'sender pickup point fixture preserves requested code');
$point = json_decode($read('https://api.cdek.ru/v2/deliverypoints?city_code=44')['body'], true);
check($point[0]['code'] === 'MCP-DEV-PVZ' && str_contains($point[0]['name'], 'Тестовый'), 'customer pickup point clearly labelled');
$rates = json_decode($read('https://api.cdek.ru/v2/calculator/tarifflist', 'POST')['body'], true);
check(array_column($rates['tariff_codes'], 'delivery_mode') === [2, 4], 'both sender tariff modes fixture');
$price = json_decode($read('https://api.cdek.ru/v2/calculator/tariff', 'POST')['body'], true);
check($price['total_sum'] === 350 && $price['currency'] === 'RUB', 'full price is explicit simulated RUB');
foreach ([
    ['https://api.cdek.ru/v2/orders', 'POST'], ['https://api.cdek.ru/v2/orders/uuid', 'GET'],
    ['https://api.cdek.ru/v2/intakes', 'POST'], ['https://api.cdek.ru/v2/print/orders', 'POST'],
    ['https://api.cdek.ru/v2/oauth/token', 'POST'], ['https://api.cdek.ru/v2/deliverypoints', 'POST'],
    ['https://api.cdek.ru/v2/calculator/tariff', 'GET'], ['https://api.cdek.ru.evil.test/v2/location/cities', 'GET'],
    ['http://api.cdek.ru/v2/location/cities', 'GET'], ['https://api.cdek.ru:444/v2/location/cities', 'GET'],
    ['https://api.yookassa.ru/v3/payments', 'POST'], ['https://api.cdek.ru/v2/location/cities/extra', 'GET'],
    ['https://user:pass@api.cdek.ru/v2/location/cities', 'GET'],
] as [$url, $method]) { check($read($url, $method) === $blocked, 'non-fixture network remains blocked'); }
check(array_keys(Sandbox::availableGateways(['real_gateway' => (object) []])) === [Sandbox::GATEWAY], 'MCP context restores only test gateway');
Sandbox::leave();
check(!Sandbox::active(), 'leaving clears scope');
Sandbox::leave();
check(!Sandbox::active(), 'extra leave cannot underflow scope');

$_GET['key'] = $order->key;
$endpoint = 'order-pay'; $queryId = 1;
check(array_keys(Sandbox::availableGateways([])) === [Sandbox::GATEWAY], 'native sandbox order-pay restores test gateway');
$result = $gateway->process_payment(1);
check($result['result'] === 'success' && str_contains($result['redirect'], '/order-received/1'), 'test button reaches native thank-you');
check($order->status === 'pending' && !$order->paid && $order->needs, 'test payment leaves order pending unpaid');
check($order->meta['_theobroma_mcp_test_payment_checked'] === 'yes' && $order->saves === 1, 'only test verification metadata saved');
check(!isset($order->meta['_theobroma_1c_revision']), 'no 1C paid revision added');
ob_start(); $gateway->thankyou(1); $notice = ob_get_clean();
check(str_contains($notice, 'Деньги не списывались') && str_contains($notice, 'неоплаченным'), 'thank-you explicitly explains no charge and unpaid order');
$_GET['key'] = 'wrong';
check($gateway->process_payment(1)['result'] === 'failure' && $order->saves === 1, 'invalid order key cannot run payment');
check(Sandbox::availableGateways([]) === [], 'invalid order key hides gateway');
$_GET['key'] = $order->key;
$order->meta['_theobroma_mcp_sandbox'] = 'no';
check($gateway->process_payment(1)['result'] === 'failure', 'ordinary order cannot use test gateway');
$order->meta['_theobroma_mcp_sandbox'] = 'yes'; $order->method = 'real_gateway';
check($gateway->process_payment(1)['result'] === 'failure', 'real gateway order cannot use test gateway');
$order->method = Sandbox::GATEWAY; $order->paid = true;
check($gateway->process_payment(1)['result'] === 'failure', 'paid order cannot run test payment');
$order->paid = false; $order->status = 'completed';
check($gateway->process_payment(1)['result'] === 'failure', 'non-pending order cannot run test payment');
$order->status = 'pending';

foreach (['production', 'development', ''] as $environment) {
    putenv('THEOBROMA_ENVIRONMENT=' . $environment); Sandbox::enter();
    check(!Sandbox::enabled() && !$gateway->is_available(), 'non-staging environment disables sandbox');
    check($read('https://api.cdek.ru/v2/location/cities') === $blocked, 'non-staging preserves network guard');
    check($gateway->process_payment(1)['result'] === 'failure', 'non-staging cannot perform test payment');
    Sandbox::leave();
}
putenv('THEOBROMA_ENVIRONMENT=staging');
$site = 'https://theobroma.ru'; Sandbox::enter();
check(!Sandbox::enabled() && $read('https://api.cdek.ru/v2/location/cities') === $blocked, 'production hostname cannot activate fixtures');
check(Sandbox::registerGateway([]) === [] && $gateway->process_payment(1)['result'] === 'failure', 'production hostname cannot register or pay');
Sandbox::leave(); $site = 'https://theobroma.uit-dev.ru';
$options['theobroma_mcp_sandbox'] = false;
check(!Sandbox::enabled() && !$gateway->is_available(), 'explicit sandbox option required');
check($order->saves === 1, 'negative scenarios made no further order changes');
echo "Sandbox: {$checks} checks passed.\n";
