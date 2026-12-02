<?php
declare(strict_types=1);
// Run inside the WordPress container. Defaults to a read-only preflight.
$options = getopt('', ['wp-root:', 'data:', 'apply', 'backup:']);
$root = $options['wp-root'] ?? '/var/www/html';
require_once rtrim($root, '/') . '/wp-load.php';
$data = json_decode(file_get_contents($options['data'] ?? __DIR__.'/data/1c-accounting-nomenclature-2026-12-02.json'), true, 512, JSON_THROW_ON_ERROR);
if (count($data) !== 25) throw new RuntimeException('Expected 25 accounting rows');
$plans = []; $seenArticles = []; $seenSkus = [];
global $wpdb;
foreach ($data as $row) {
    foreach (['sku','article','name'] as $key) if (trim($row[$key] ?? '') === '') throw new RuntimeException('Incomplete mapping');
    if (isset($seenArticles[$row['article']]) || isset($seenSkus[$row['sku']])) throw new RuntimeException('Duplicate mapping');
    $seenArticles[$row['article']] = true; $seenSkus[$row['sku']] = true;
    $ids = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE m.meta_key='_sku' AND m.meta_value=%s AND p.post_type IN ('product','product_variation') AND p.post_status<>'trash'", $row['sku']));
    if (count($ids) !== 1) throw new RuntimeException('SKU missing or ambiguous: '.$row['sku']);
    $product = wc_get_product((int)$ids[0]);
    $old = [];
    foreach (['_theobroma_1c_article','_theobroma_1c_name'] as $key) $old[$key] = ['exists'=>$product->meta_exists($key),'value'=>$product->get_meta($key,true)];
    if ($old['_theobroma_1c_article']['value'] !== '' && $old['_theobroma_1c_article']['value'] !== $row['article']) throw new RuntimeException('Existing 1C article conflicts: '.$row['sku']);
    // Never override a configured GUID with an article-only assumption.
    if ($product->get_meta('_theobroma_1c_guid',true) !== '') throw new RuntimeException('GUID configured; review mapping: '.$row['sku']);
    $plans[] = ['product_id'=>$product->get_id(),'sku'=>$row['sku'],'old'=>$old,'new'=>['_theobroma_1c_article'=>$row['article'],'_theobroma_1c_name'=>$row['name']]];
}
if (isset($options['apply'])) {
    $backup = $options['backup'] ?? '';
    if ($backup === '' || file_exists($backup)) throw new RuntimeException('A new backup path is required');
    if (file_put_contents($backup,json_encode($plans,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX) === false) throw new RuntimeException('Backup failed');
    chmod($backup,0600);
    foreach ($plans as $plan) {
        $product = wc_get_product($plan['product_id']);
        foreach ($plan['new'] as $key=>$value) $product->update_meta_data($key,$value);
        $product->save_meta_data(); // Only product accounting metadata; no order revision changes.
    }
}
echo json_encode(['mode'=>isset($options['apply'])?'applied':'dry-run','matched'=>count($plans),'skus'=>array_column($plans,'sku')],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
