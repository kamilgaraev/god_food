<?php
/** User-approved retail prices. CLI only; dry-run unless explicitly enabled. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require '/var/www/html/wp-load.php';

$plan = [
    ['id' => 82, 'sku' => 'theobroma-cacao-100', 'old' => 350, 'price' => '520'],
    ['id' => 84, 'sku' => 'theobroma-cacao-200', 'old' => 620, 'price' => '840'],
];
$products = [];
$before = [];
foreach ($plan as $row) {
    $product = wc_get_product($row['id']);
    if (!$product instanceof WC_Product || !$product->is_type('simple')
        || $product->get_sku() !== $row['sku']
        || !in_array((float) $product->get_regular_price(), [(float) $row['old'], (float) $row['price']], true)
        || $product->get_sale_price() !== ''
        || $product->get_date_on_sale_from() !== null || $product->get_date_on_sale_to() !== null) {
        throw new RuntimeException('Unexpected product identity, price or promotion: ' . $row['sku']);
    }
    $products[$row['id']] = $product;
    $before[] = ['id' => $row['id'], 'sku' => $product->get_sku(), 'regular' => $product->get_regular_price(), 'sale' => $product->get_sale_price(), 'price' => $product->get_price()];
}
if (getenv('THEOBROMA_APPLY_CACAO_PRICES') !== '1') {
    echo wp_json_encode(['dry_run' => true, 'before' => $before, 'plan' => $plan], JSON_UNESCAPED_UNICODE) . PHP_EOL;
    return;
}
$backupPath = getenv('THEOBROMA_PRICE_BACKUP');
if (!$backupPath || !str_starts_with($backupPath, '/tmp/')) {
    throw new RuntimeException('A new /tmp backup path is required');
}
$backup = fopen($backupPath, 'x');
if ($backup === false) {
    throw new RuntimeException('Cannot create exclusive price backup');
}
chmod($backupPath, 0600);
$json = wp_json_encode(['site' => home_url('/'), 'before' => $before], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
if (fwrite($backup, $json) !== strlen($json)) {
    fclose($backup);
    throw new RuntimeException('Cannot save full price backup');
}
fclose($backup);
foreach ($plan as $row) {
    $product = $products[$row['id']];
    $product->set_regular_price($row['price']);
    $product->set_sale_price('');
    $product->set_date_on_sale_from(null);
    $product->set_date_on_sale_to(null);
    $product->save();
    wc_delete_product_transients($row['id']);
}
echo wp_json_encode(['updated' => array_map(static fn ($row) => ['sku' => $row['sku'], 'price' => $row['price']], $plan)], JSON_UNESCAPED_UNICODE) . PHP_EOL;
