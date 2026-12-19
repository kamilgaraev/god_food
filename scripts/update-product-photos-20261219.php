<?php
/** User-supplied vertical photos. CLI only; dry-run by default; no product copy/price changes. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
$root = realpath($argv[1] ?? '');
if (!$root) { throw new RuntimeException('Photo content directory required'); }
$manifest = json_decode((string) file_get_contents($root . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$assets = [];
foreach (json_decode((string) file_get_contents($root . '/assets.json'), true, 512, JSON_THROW_ON_ERROR)['images'] as $asset) {
    $file = realpath($root . '/' . $asset['file']);
    $size = $file ? getimagesize($file) : false;
    if (!$file || !str_starts_with($file, $root . '/images/') || hash_file('sha256', $file) !== $asset['sha256']
        || !$size || $size[0] !== $asset['width'] || $size[1] !== $asset['height'] || $size[0] >= $size[1]) {
        throw new RuntimeException('Invalid supplied portrait image');
    }
    $assets[basename($asset['file'])] = $asset;
}
$photoKeys = ['_thumbnail_id', '_product_image_gallery', '_theobroma_product_detail_image_id'];
$unchanged = static function (WC_Product $p) use ($photoKeys): string {
    $post = get_post($p->get_id(), ARRAY_A);
    foreach (['post_modified', 'post_modified_gmt'] as $key) { unset($post[$key]); }
    $meta = get_post_meta($p->get_id());
    foreach ($photoKeys as $key) { unset($meta[$key]); }
    ksort($meta);
    return hash('sha256', serialize([$post, $meta, wp_get_object_terms($p->get_id(), ['product_cat', 'product_tag'], ['fields' => 'tt_ids'])]));
};
$products = $before = $known = [];
foreach ($manifest['items'] as $row) {
    $p = wc_get_product(wc_get_product_id_by_sku($row['sku']));
    if (!$p || !$p->is_type('simple') || $p->get_status() !== 'publish'
        || (isset($row['expected_id']) ? $p->get_id() !== $row['expected_id'] : $p->get_name() !== $row['name'])) {
        throw new RuntimeException('Existing product identity mismatch: ' . $row['sku']);
    }
    foreach ($row['images'] as $name) {
        if (!isset($assets[$name])) { throw new RuntimeException('Missing photo'); }
    }
    $products[$row['key']] = $p;
    $before[$p->get_id()] = ['image' => $p->get_image_id(), 'gallery' => $p->get_gallery_image_ids(),
        'detail' => $p->get_meta('_theobroma_product_detail_image_id', true), 'unchanged' => $unchanged($p),
        'post' => get_post($p->get_id(), ARRAY_A), 'meta' => get_post_meta($p->get_id())];
    foreach (array_unique(array_merge([$p->get_image_id()], $p->get_gallery_image_ids())) as $id) {
        $file = get_attached_file($id);
        if ($file && is_file($file)) { $known[hash_file('sha256', $file)] = (int) $id; }
    }
}
if (count($products) !== 4) { throw new RuntimeException('Exactly four products required'); }
$apply = getenv('THEOBROMA_APPLY_PHOTOS') === '1';
$verify = in_array('--verify', $argv, true);
if (!$apply && !$verify) {
    echo wp_json_encode(['dry_run' => true, 'products' => array_map(static fn ($p) => $p->get_id(), $products),
        'photo_counts' => array_map(static fn ($row) => count($row['images']), $manifest['items'])]) . PHP_EOL;
    return;
}
if ($apply) {
    $backupPath = getenv('THEOBROMA_PHOTOS_BACKUP');
    if (!$backupPath || !str_starts_with($backupPath, '/tmp/') || file_exists($backupPath)) {
        throw new RuntimeException('New /tmp backup path required');
    }
    $backup = fopen($backupPath, 'x');
    $json = wp_json_encode(['site' => home_url('/'), 'before' => $before], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if (!$backup || fwrite($backup, $json) !== strlen($json)) { throw new RuntimeException('Cannot write full backup'); }
    fclose($backup);
    chmod($backupPath, 0600);
}
try {
    $results = [];
    foreach ($manifest['items'] as $row) {
        $p = $products[$row['key']];
        if ($apply) {
            $ids = [];
            foreach ($row['images'] as $name) {
                $asset = $assets[$name];
                $id = $known[$asset['sha256']] ?? 0;
                if (!$id) {
                    $matches = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 1,
                        'fields' => 'ids', 'meta_key' => '_theobroma_asset_sha256', 'meta_value' => $asset['sha256']]);
                    $id = (int) ($matches[0] ?? 0);
                }
                if ($id && (!is_file(get_attached_file($id)) || hash_file('sha256', get_attached_file($id)) !== $asset['sha256'])) {
                    throw new RuntimeException('Existing attachment hash mismatch');
                }
                if (!$id) {
                    $temp = wp_tempnam($name);
                    if (!$temp || !copy($root . '/' . $asset['file'], $temp)) { throw new RuntimeException('Cannot prepare image'); }
                    $id = media_handle_sideload(['name' => 'vertical-20261219-' . $name, 'tmp_name' => $temp], $p->get_id(), $p->get_name());
                    if (is_wp_error($id)) { @unlink($temp); throw new RuntimeException($id->get_error_message()); }
                    update_post_meta($id, '_wp_attachment_image_alt', $p->get_name());
                    update_post_meta($id, '_theobroma_asset_sha256', $asset['sha256']);
                    update_post_meta($id, '_theobroma_original_sha256', $asset['source_sha256']);
                }
                $known[$asset['sha256']] = (int) $id;
                $ids[] = (int) $id;
            }
            if (array_merge([(int) $p->get_image_id()], $p->get_gallery_image_ids()) !== $ids
                || (int) $p->get_meta('_theobroma_product_detail_image_id', true) !== $ids[0]) {
                // Replace the persisted list exactly: shrinking a WC object array can retain old tail entries.
                update_post_meta($p->get_id(), '_thumbnail_id', $ids[0]);
                update_post_meta($p->get_id(), '_product_image_gallery', implode(',', array_slice($ids, 1)));
                update_post_meta($p->get_id(), '_theobroma_product_detail_image_id', $ids[0]);
                wc_delete_product_transients($p->get_id());
                $p = wc_get_product($p->get_id());
            }
        }
        $actual = array_merge([(int) $p->get_image_id()], $p->get_gallery_image_ids());
        if (count($actual) !== count($row['images']) || (int) $p->get_meta('_theobroma_product_detail_image_id', true) !== $actual[0]) {
            throw new RuntimeException('Gallery order/count mismatch: ' . $row['key'] . ' ' . wp_json_encode([
                'actual' => $actual, 'expected_count' => count($row['images']),
                'detail' => $p->get_meta('_theobroma_product_detail_image_id', true)]));
        }
        foreach ($actual as $i => $id) {
            $asset = $assets[$row['images'][$i]];
            if (hash_file('sha256', get_attached_file($id)) !== $asset['sha256']) { throw new RuntimeException('Photo hash mismatch'); }
        }
        if ($unchanged($p) !== $before[$p->get_id()]['unchanged']) { throw new RuntimeException('Non-photo product data changed'); }
        $results[] = ['key' => $row['key'], 'id' => $p->get_id(), 'images' => $actual,
            'price' => $p->get_price(), 'stock' => $p->get_stock_status(), 'url' => $p->get_permalink()];
    }
} catch (Throwable $error) {
    if ($apply) {
        foreach ($products as $p) {
            $old = $before[$p->get_id()];
            update_post_meta($p->get_id(), '_thumbnail_id', (int) $old['image']);
            update_post_meta($p->get_id(), '_product_image_gallery', implode(',', $old['gallery']));
            update_post_meta($p->get_id(), '_theobroma_product_detail_image_id', $old['detail']);
            wc_delete_product_transients($p->get_id());
        }
    }
    throw $error;
}
echo wp_json_encode(['verified' => count($results), 'products' => $results], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
