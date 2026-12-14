<?php
/** Supplied product catalog/photos. CLI only; dry-run unless explicitly enabled. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
$root = realpath($argv[1] ?? dirname(__DIR__) . '/content/products-20261214');
$manifest = json_decode((string) file_get_contents($root . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$assetData = json_decode((string) file_get_contents($root . '/assets.json'), true, 512, JSON_THROW_ON_ERROR);
$assets = [];
foreach ($assetData['images'] as $image) {
    $file = realpath($root . '/' . $image['file']);
    if (!$file || !str_starts_with($file, $root . '/images/') || hash_file('sha256', $file) !== $image['sha256']) {
        throw new RuntimeException('Invalid source asset');
    }
    $assets[basename($image['file'])] = $image;
}
$only = [];
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--only=')) {
        $only = explode(',', substr($arg, 7));
    }
}
$rows = array_values(array_filter($manifest['items'], static fn ($row) => !$only || in_array($row['key'], $only, true)));
if (!$rows || ($only && count($rows) !== count(array_unique($only)))) {
    throw new RuntimeException('Unknown/empty selection');
}
$apply = getenv('THEOBROMA_APPLY_PRODUCTS') === '1';
$verify = in_array('--verify', $argv, true);
$ids = [];
$snapshot = static function (WC_Product $p): array {
    return ['id' => $p->get_id(), 'name' => $p->get_name(), 'sku' => $p->get_sku(), 'status' => $p->get_status(),
        'regular' => $p->get_regular_price(), 'sale' => $p->get_sale_price(), 'price' => $p->get_price(),
        'stock' => $p->get_stock_status(), 'quantity' => $p->get_stock_quantity(), 'manage_stock' => $p->get_manage_stock(),
        'weight' => $p->get_weight(), 'image' => $p->get_image_id(), 'gallery' => $p->get_gallery_image_ids(),
        'detail_image' => $p->get_meta('_theobroma_product_detail_image_id', true)];
};
$before = [];
$knownImages = [];
foreach ($rows as $row) {
    if ($apply && !empty($row['composition_review_pending']) && getenv('THEOBROMA_PRODUCT_COPY_SOURCE') !== 'docx') {
        throw new RuntimeException('Explicit supplied-DOCX source selection required: ' . $row['key']);
    }
    $id = wc_get_product_id_by_sku($row['sku']);
    $p = $id ? wc_get_product($id) : null;
    if ($row['mode'] === 'images' && (!$p || $p->get_id() !== $row['id'])) {
        throw new RuntimeException('Existing product identity mismatch');
    }
    if ($row['mode'] === 'create' && $p && ($p->get_meta('_theobroma_product_batch', true) !== '20261214' || $p->get_price() !== '' || $p->get_stock_status() !== 'outofstock')) {
        throw new RuntimeException('Refuse to replace an unrelated/activated product');
    }
    foreach ($row['images'] as $name) {
        if (!isset($assets[$name])) {
            throw new RuntimeException('Missing asset: ' . $name);
        }
    }
    $ids[$row['key']] = $id;
    if ($p) {
        $before[$id] = ['product' => $snapshot($p), 'meta' => get_post_meta($id)];
        foreach (array_unique(array_merge([$p->get_image_id(), (int) $p->get_meta('_theobroma_product_detail_image_id', true)], $p->get_gallery_image_ids())) as $imageId) {
            $file = $imageId ? get_attached_file($imageId) : '';
            if ($file && is_file($file)) {
                $knownImages[hash_file('sha256', $file)] = $imageId;
            }
        }
    }
}
if (!$apply && !$verify) {
    echo wp_json_encode(['dry_run' => true, 'selection' => array_column($rows, 'key'), 'existing' => $ids, 'prices' => 'new products empty; cocoa preserved', 'stock' => 'new products outofstock; cocoa preserved']) . PHP_EOL;
    return;
}
if ($apply) {
    $backupPath = getenv('THEOBROMA_PRODUCTS_BACKUP');
    if (!$backupPath || !str_starts_with($backupPath, '/tmp/') || file_exists($backupPath)) {
        throw new RuntimeException('A new /tmp backup path is required');
    }
    $json = wp_json_encode(['site' => home_url('/'), 'before' => $before, 'new_keys' => array_keys(array_filter($ids, static fn ($id) => !$id))], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    $backup = fopen($backupPath, 'x');
    if (!$backup || fwrite($backup, $json) !== strlen($json)) {
        throw new RuntimeException('Cannot write full backup');
    }
    fclose($backup);
    chmod($backupPath, 0600);
    foreach ($rows as $index => $row) {
        $p = $ids[$row['key']] ? wc_get_product($ids[$row['key']]) : new WC_Product_Simple();
        if ($row['mode'] === 'create') {
            $term = get_term_by('slug', $row['category'], 'product_cat');
            if (!$term && $row['category'] === 'dragee') {
                $created = wp_insert_term('Драже', 'product_cat', ['slug' => 'dragee']);
                if (is_wp_error($created)) {
                    throw new RuntimeException($created->get_error_message());
                }
                $term = get_term($created['term_id'], 'product_cat');
            }
            if (!$term || is_wp_error($term)) {
                throw new RuntimeException('Missing product category');
            }
            $p->set_name($row['name']);
            $p->set_sku($row['sku']);
            $p->set_slug($row['slug']);
            $p->set_status('draft');
            $p->set_catalog_visibility('visible');
            $p->set_regular_price('');
            $p->set_sale_price('');
            $p->set_price('');
            $p->set_manage_stock(false);
            $p->set_backorders('no');
            $p->set_stock_status('outofstock');
            $p->set_short_description($row['short_description']);
            $p->set_description(implode("\n", array_map(static fn ($text) => '<p>' . esc_html($text) . '</p>', $row['paragraphs'])));
            $p->set_category_ids([(int) $term->term_id]);
            $p->set_menu_order($index);
            $p->update_meta_data('_theobroma_product_batch', '20261214');
            $p->update_meta_data('_theobroma_detail_copy', $row['detail_copy']);
            $p->update_meta_data('_theobroma_product_details', $p->get_description());
            $p->update_meta_data('_theobroma_product_benefits', []);
            if (str_starts_with($row['key'], 'dragee-')) {
                $p->update_meta_data('_theobroma_product_copy_source', $manifest['source_document']);
            }
            if (!empty($row['composition_review_pending'])) {
                $p->update_meta_data('_theobroma_product_copy_review_note', 'Использован присланный DOCX; текст на фото этикетки отличается. Вопрос об актуальной редакции задан, отдельное подтверждение пока не получено.');
            }
            $p->save();
        }
        $imageIds = [];
        foreach ($row['images'] as $name) {
            $asset = $assets[$name];
            $imageId = $knownImages[$asset['sha256']] ?? $knownImages[$asset['source_sha256']] ?? 0;
            if (!$imageId) {
                $matches = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids',
                    'meta_key' => '_theobroma_asset_sha256', 'meta_value' => $asset['sha256']]);
                $imageId = $matches[0] ?? 0;
            }
            if (!$imageId) {
                $temp = wp_tempnam($name);
                if (!$temp || !copy($root . '/' . $asset['file'], $temp)) {
                    throw new RuntimeException('Cannot prepare photo');
                }
                $alt = str_starts_with($row['key'], 'cacao-') ? 'Натуральный какао-порошок Theobroma' : $row['name'];
                $imageId = media_handle_sideload(['name' => $row['key'] . '-' . $name, 'tmp_name' => $temp], $p->get_id(), $alt);
                if (is_wp_error($imageId)) {
                    @unlink($temp);
                    throw new RuntimeException($imageId->get_error_message());
                }
                update_post_meta($imageId, '_wp_attachment_image_alt', $alt);
                update_post_meta($imageId, '_theobroma_asset_sha256', $asset['sha256']);
                update_post_meta($imageId, '_theobroma_original_sha256', $asset['source_sha256']);
            }
            $knownImages[$asset['sha256']] = (int) $imageId;
            $imageIds[] = (int) $imageId;
        }
        $imageIds = array_values(array_unique($imageIds));
        $p->set_image_id($imageIds[0]);
        $p->set_gallery_image_ids(array_slice($imageIds, 1));
        $p->update_meta_data('_theobroma_product_detail_image_id', $imageIds[0]);
        $p->update_meta_data('_theobroma_product_photo_batch', '20261214');
        if ($row['mode'] === 'create') {
            $p->set_status('publish');
        }
        $p->save();
        wc_delete_product_transients($p->get_id());
        $ids[$row['key']] = $p->get_id();
    }
}
$result = [];
foreach ($rows as $row) {
    $p = wc_get_product(wc_get_product_id_by_sku($row['sku']));
    if (!$p || $p->get_status() !== 'publish') {
        throw new RuntimeException('Product not published');
    }
    if ($row['mode'] === 'create' && ($p->get_price() !== '' || $p->is_in_stock() || $p->is_purchasable())) {
        throw new RuntimeException('New product must be unpriced and unavailable');
    }
    $actual = array_merge([$p->get_image_id()], $p->get_gallery_image_ids());
    if (count($actual) !== count($row['images']) || (int) $p->get_meta('_theobroma_product_detail_image_id', true) !== (int) $actual[0]) {
        throw new RuntimeException('Gallery/detail image mismatch');
    }
    foreach ($actual as $index => $imageId) {
        $hash = hash_file('sha256', get_attached_file($imageId));
        $asset = $assets[$row['images'][$index]];
        if (!in_array($hash, [$asset['sha256'], $asset['source_sha256']], true)) {
            throw new RuntimeException('Photo hash mismatch');
        }
    }
    if ($apply && $row['mode'] === 'images') {
        $after = $snapshot($p);
        $old = $before[$p->get_id()]['product'];
        foreach (['image', 'gallery', 'detail_image'] as $field) {
            unset($after[$field], $old[$field]);
        }
        if ($after !== $old) {
            throw new RuntimeException('Non-photo cocoa properties changed');
        }
    }
    $result[] = ['key' => $row['key'], 'id' => $p->get_id(), 'price' => $p->get_price(), 'stock' => $p->get_stock_status(), 'images' => count($actual), 'url' => $p->get_permalink()];
}
echo wp_json_encode(['verified' => count($result), 'products' => $result], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
