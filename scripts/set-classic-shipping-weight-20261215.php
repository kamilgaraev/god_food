<?php
/** User confirmed the complete Classic gift set weight: 290 g, 15.12.2026. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require '/var/www/html/wp-load.php';
$product = wc_get_product(484);
if (!$product || $product->get_name() !== 'Набор «Классика»' || get_option('woocommerce_weight_unit') !== 'kg') {
    throw new RuntimeException('Unexpected product identity/units');
}
$before = array('weight' => $product->get_weight(), 'price' => $product->get_price(), 'regular' => $product->get_regular_price(),
    'sale' => $product->get_sale_price(), 'stock' => $product->get_stock_status(), 'quantity' => $product->get_stock_quantity());
if (!in_array($before['weight'], array('', '0', '0.29'), true)) { throw new RuntimeException('Weight already edited; review before changing'); }
$apply = getenv('THEOBROMA_APPLY_CLASSIC_WEIGHT') === '1';
if ($apply && $before['weight'] !== '0.29') {
    $backup = '/tmp/classic-weight-before-20261215.json';
    if (file_exists($backup)) { throw new RuntimeException('Backup exists'); }
    if (file_put_contents($backup, wp_json_encode($before), LOCK_EX) === false) { throw new RuntimeException('Cannot write backup'); }
    chmod($backup, 0600);
    $product->set_weight('0.29');
    $product->save();
    wc_delete_product_transients(484);
    foreach (['price'=>'get_price','regular'=>'get_regular_price','sale'=>'get_sale_price','stock'=>'get_stock_status','quantity'=>'get_stock_quantity'] as $field => $getter) {
        if ($product->$getter() !== $before[$field]) { throw new RuntimeException('Unexpected non-weight change'); }
    }
}
if (($apply || in_array('--verify', $argv, true)) && $product->get_weight() !== '0.29') { throw new RuntimeException('Weight not updated'); }
echo wp_json_encode(array('apply' => $apply, 'id' => 484, 'old_weight' => $before['weight'], 'weight' => $product->get_weight(), 'target_kg' => 0.29,
    'price' => $product->get_price(), 'stock' => $product->get_stock_status())), PHP_EOL;
