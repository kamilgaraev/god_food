<?php
/** No WordPress required: strict-input and public-tool authorization boundary tests. */
declare(strict_types=1);
require_once __DIR__ . '/../src/Shop.php';
use Theobroma\Mcp\Shop;
$checks = 0;
function check(bool $ok, string $message): void { global $checks; ++$checks; if (!$ok) { throw new RuntimeException($message); } }
function reject(callable $fn): void { try { $fn(); } catch (InvalidArgumentException) { return; } throw new RuntimeException('Expected business rejection'); }
$tools = array_column(Shop::tools(), null, 'name');
check(Shop::publicTools() === ['search_products', 'get_product'], 'Only catalog may be public');
foreach (['get_cart', 'get_order_status', 'find_pickup_points'] as $name) { check(!in_array($name, Shop::publicTools(), true), 'Personal/provider tool requires credential'); }
$validate = new ReflectionMethod(Shop::class, 'validate');
$validate->invoke(null, ['cart_id' => str_repeat('a', 32), 'items' => [['product_id' => 1, 'quantity' => 2]]], $tools['update_cart']['inputSchema']);
++$checks;
foreach ([['cart_id' => str_repeat('a', 32), 'items' => [['product_id' => 1, 'quantity' => 2, 'price' => 0]]], ['cart_id' => str_repeat('a', 32), 'items' => [['product_id' => 1, 'quantity' => '2']]], ['cart_id' => str_repeat('a', 32), 'items' => [['product_id' => 1, 'quantity' => -1]]], ['cart_id' => str_repeat('a', 32), 'items' => [['product_id' => 1, 'quantity' => 51]]], ['cart_id' => str_repeat('a', 32), 'items' => [], 'coupon' => 'FREE'], ['cart_id' => str_repeat('a', 31), 'items' => []]] as $bad) { reject(fn() => $validate->invoke(null, $bad, $tools['update_cart']['inputSchema'])); ++$checks; }
reject(fn() => $validate->invoke(null, ['query' => str_repeat('а', 101)], $tools['search_products']['inputSchema']));
++$checks;
$confirm = ['cart_id' => str_repeat('b', 32), 'quote_id' => str_repeat('c', 32), 'confirmed' => true, 'terms_accepted' => true, 'privacy_accepted' => true];
$validate->invoke(null, $confirm, $tools['confirm_checkout']['inputSchema']);
++$checks;
foreach (['confirmed', 'terms_accepted', 'privacy_accepted'] as $name) { $bad = $confirm; $bad[$name] = false; reject(fn() => $validate->invoke(null, $bad, $tools['confirm_checkout']['inputSchema'])); ++$checks; unset($bad[$name]); reject(fn() => $validate->invoke(null, $bad, $tools['confirm_checkout']['inputSchema'])); ++$checks; }
$bad = $confirm + ['status' => 'completed'];
reject(fn() => $validate->invoke(null, $bad, $tools['confirm_checkout']['inputSchema']));
++$checks;
$key = new ReflectionMethod(Shop::class, 'key');
check($key->invoke(null, str_repeat('a', 64), str_repeat('c', 32)) !== $key->invoke(null, str_repeat('b', 64), str_repeat('c', 32)), 'Identical cart IDs cannot cross principal boundary');
echo "Backend unit checks: $checks passed\n";
