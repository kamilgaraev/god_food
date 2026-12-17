<?php
/** Apply the exact portrait photo supplied by the user; CLI, dry-run by default. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
$root = realpath($argv[1] ?? '');
if (!$root) { throw new RuntimeException('Photo content directory required'); }
$asset = json_decode((string) file_get_contents($root . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$file = realpath($root . '/' . $asset['file']);
$size = $file ? getimagesize($file) : false;
if (!$file || !str_starts_with($file, $root . '/images/') || hash_file('sha256', $file) !== $asset['sha256']
    || !$size || $size[0] !== 1024 || $size[1] !== 1280) {
    throw new RuntimeException('Supplied 4:5 image mismatch');
}
$p = wc_get_product(484);
if (!$p || !$p->is_type('simple') || $p->get_name() !== $asset['product_name'] || $p->get_status() !== 'publish') {
    throw new RuntimeException('Classic product identity mismatch');
}
$oldFile = get_attached_file($p->get_image_id());
if (!$oldFile || !is_file($oldFile) || !in_array(hash_file('sha256', $oldFile), [$asset['previous_sha256'], $asset['sha256']], true)) {
    throw new RuntimeException('Photo changed since the supplied request; refuse to overwrite');
}
$before = ['post' => get_post(484, ARRAY_A), 'meta' => get_post_meta(484)];
$nonPhoto = static function (array $data): string {
    unset($data['meta']['_thumbnail_id'], $data['meta']['_theobroma_product_detail_image_id']);
    ksort($data['meta']);
    return hash('sha256', serialize($data));
};
$apply = getenv('THEOBROMA_APPLY_CLASSIC_PHOTO') === '1';
$verify = in_array('--verify', $argv, true);
if (!$apply && !$verify) {
    echo wp_json_encode(['dry_run' => true, 'product' => 484, 'image' => $p->get_image_id(),
        'price' => $p->get_price(), 'stock' => $p->get_stock_status(), 'weight' => $p->get_weight()]) . PHP_EOL;
    return;
}
if ($apply) {
    $backupPath = getenv('THEOBROMA_CLASSIC_PHOTO_BACKUP');
    if (!$backupPath || !str_starts_with($backupPath, '/tmp/') || file_exists($backupPath)) {
        throw new RuntimeException('Exclusive /tmp backup path required');
    }
    $backup = fopen($backupPath, 'x');
    $json = wp_json_encode(['site' => home_url('/'), 'before' => $before], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if (!$backup || fwrite($backup, $json) !== strlen($json)) { throw new RuntimeException('Cannot save full backup'); }
    fclose($backup);
    chmod($backupPath, 0600);
    $matches = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids',
        'meta_key' => '_theobroma_asset_sha256', 'meta_value' => $asset['sha256']]);
    $id = (int) ($matches[0] ?? 0);
    if ($id && (!is_file(get_attached_file($id)) || hash_file('sha256', get_attached_file($id)) !== $asset['sha256'])) {
        throw new RuntimeException('Existing image hash mismatch');
    }
    if (!$id) {
        $temp = wp_tempnam('classic-portrait.webp');
        if (!$temp || !copy($file, $temp)) { throw new RuntimeException('Cannot prepare supplied photo'); }
        $id = media_handle_sideload(['name' => 'classic-portrait-20261217.webp', 'tmp_name' => $temp], 484, $p->get_name());
        if (is_wp_error($id)) { @unlink($temp); throw new RuntimeException($id->get_error_message()); }
        update_post_meta($id, '_wp_attachment_image_alt', $p->get_name());
        update_post_meta($id, '_theobroma_asset_sha256', $asset['sha256']);
        update_post_meta($id, '_theobroma_original_sha256', $asset['source_sha256']);
    }
    update_post_meta(484, '_thumbnail_id', (int) $id);
    update_post_meta(484, '_theobroma_product_detail_image_id', (int) $id);
    wc_delete_product_transients(484);
}
$p = wc_get_product(484);
$after = ['post' => get_post(484, ARRAY_A), 'meta' => get_post_meta(484)];
if (hash_file('sha256', get_attached_file($p->get_image_id())) !== $asset['sha256']
    || (int) $p->get_meta('_theobroma_product_detail_image_id', true) !== (int) $p->get_image_id()
    || $nonPhoto($before) !== $nonPhoto($after)) {
    if ($apply) {
        foreach (['_thumbnail_id', '_theobroma_product_detail_image_id'] as $key) {
            if (isset($before['meta'][$key])) { update_post_meta(484, $key, $before['meta'][$key][0]); }
            else { delete_post_meta(484, $key); }
        }
        wc_delete_product_transients(484);
    }
    throw new RuntimeException('Photo/non-photo verification failed; original photo restored');
}
echo wp_json_encode(['verified' => true, 'product' => 484, 'image' => $p->get_image_id(), 'size' => [1024, 1280],
    'price' => $p->get_price(), 'stock' => $p->get_stock_status(), 'weight' => $p->get_weight(),
    'url' => $p->get_permalink()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
