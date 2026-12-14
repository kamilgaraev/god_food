<?php
/** Import the eight supplied media summaries and embedded covers; CLI only. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$manifestPath = $argv[1] ?? dirname(__DIR__) . '/content/media-20261214/manifest.json';
$manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
$rows = $manifest['articles'];
$root = realpath(dirname($manifestPath));
$apply = getenv('THEOBROMA_APPLY_MEDIA') === '1';
$verifyOnly = in_array('--verify', $argv, true);
$category = get_term_by('slug', 'media', 'category');
if (!$category || count($rows) !== 8 || count(array_unique(array_column($rows, 'key'))) !== 8) {
    throw new RuntimeException('Expected media category and eight unique articles');
}
$existing = get_posts(['category_name' => 'media', 'numberposts' => -1, 'post_status' => 'any']);
$snapshot = static function ($post): array {
    return ['post' => get_post($post, ARRAY_A), 'meta' => get_post_meta(is_object($post) ? $post->ID : $post)];
};
$protected = [];
foreach ($existing as $post) {
    if (get_post_meta($post->ID, '_theobroma_media_import_batch', true) !== '20261214') {
        $protected[$post->ID] = $snapshot($post);
    }
}
$targets = [];
foreach ($rows as $row) {
    $image = realpath($root . '/' . $row['image']);
    if (!$image || !str_starts_with($image, $root . '/images/') || hash_file('sha256', $image) !== $row['sha256']
        || getimagesize($image) === false || !str_starts_with($row['source_url'], 'https://')) {
        throw new RuntimeException('Invalid supplied image/source: ' . $row['key']);
    }
    $post = get_page_by_path($row['key'], OBJECT, 'post');
    if ($post && get_post_meta($post->ID, '_theobroma_media_import_key', true) !== $row['key']) {
        throw new RuntimeException('Refuse to overwrite an unrelated article: ' . $row['key']);
    }
    $duplicates = get_posts(['post_type' => 'post', 'post_status' => 'any', 'numberposts' => -1,
        'meta_key' => '_theobroma_article_link', 'meta_value' => $row['source_url']]);
    foreach ($duplicates as $duplicate) {
        if (!$post || $duplicate->ID !== $post->ID) {
            throw new RuntimeException('Source publication already exists: ' . $row['key']);
        }
    }
    $targets[$row['key']] = $post ? $post->ID : 0;
}
if (!$apply && !$verifyOnly) {
    echo wp_json_encode(['dry_run' => true, 'articles' => 8, 'existing_media' => count($existing), 'existing_targets' => count(array_filter($targets))]) . PHP_EOL;
    return;
}
if ($apply) {
    $backupPath = getenv('THEOBROMA_MEDIA_BACKUP');
    if (!$backupPath || !str_starts_with($backupPath, '/tmp/') || file_exists($backupPath)) {
        throw new RuntimeException('A new /tmp backup path is required');
    }
    $before = ['site' => home_url('/'), 'posts' => array_map($snapshot, $existing)];
    $backup = fopen($backupPath, 'x');
    if (!$backup) {
        throw new RuntimeException('Cannot create backup');
    }
    $json = wp_json_encode($before, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if (fwrite($backup, $json) !== strlen($json)) {
        throw new RuntimeException('Cannot write full backup');
    }
    fclose($backup);
    chmod($backupPath, 0600);
    foreach ($rows as $index => $row) {
        $content = '<p>' . esc_html($row['description']) . '</p><p><strong>' . esc_html($row['publisher']) . '</strong></p>';
        if (!empty($row['alternate_url'])) {
            $content .= '<p><a href="' . esc_url($row['alternate_url']) . '" target="_blank" rel="noopener noreferrer">Также опубликовано на Sweetinfo</a></p>';
        }
        $data = ['post_type' => 'post', 'post_status' => 'draft', 'post_name' => $row['key'],
            'post_title' => $row['title'], 'post_excerpt' => $row['description'], 'post_content' => $content,
            'post_date' => $row['date'], 'post_date_gmt' => get_gmt_from_date($row['date']),
            'post_category' => [(int) $category->term_id], 'menu_order' => $index,
            'comment_status' => 'closed', 'ping_status' => 'closed',
            'meta_input' => ['_theobroma_media_import_key' => $row['key'], '_theobroma_media_import_batch' => '20261214',
                '_theobroma_article_link' => $row['source_url'], '_theobroma_media_publisher' => $row['publisher'],
                '_theobroma_media_image_source' => 'СМИ.docx:' . $row['image']]];
        if ($targets[$row['key']]) {
            $data['ID'] = $targets[$row['key']];
        }
        $id = wp_insert_post(wp_slash($data), true);
        if (is_wp_error($id)) {
            throw new RuntimeException($id->get_error_message());
        }
        $targets[$row['key']] = $id;
        $attachment = get_post_thumbnail_id($id);
        if (!$attachment || get_post_meta($attachment, '_theobroma_source_sha256', true) !== $row['sha256']) {
            $temp = wp_tempnam(basename($row['image']));
            if (!$temp || !copy($root . '/' . $row['image'], $temp)) {
                throw new RuntimeException('Cannot prepare image');
            }
            $attachment = media_handle_sideload(['name' => basename($row['image']), 'tmp_name' => $temp], $id, $row['alt'], ['post_date' => $row['date']]);
            if (is_wp_error($attachment)) {
                @unlink($temp);
                throw new RuntimeException($attachment->get_error_message());
            }
            update_post_meta($attachment, '_theobroma_source_sha256', $row['sha256']);
        }
        update_post_meta($attachment, '_wp_attachment_image_alt', $row['alt']);
        set_post_thumbnail($id, $attachment);
    }
    // Publish only after all eight posts and covers have been prepared.
    foreach ($targets as $id) {
        $result = wp_update_post(['ID' => $id, 'post_status' => 'publish'], true);
        if (is_wp_error($result)) {
            throw new RuntimeException($result->get_error_message());
        }
    }
}
$result = [];
foreach ($rows as $row) {
    $post = get_page_by_path($row['key'], OBJECT, 'post');
    $imageId = $post ? get_post_thumbnail_id($post->ID) : 0;
    $metadata = $imageId ? wp_get_attachment_metadata($imageId) : [];
    if (!$post || $post->post_status !== 'publish' || $post->post_title !== $row['title'] || $post->post_date !== $row['date']
        || $post->post_excerpt !== $row['description'] || !has_category('media', $post)
        || get_post_meta($post->ID, '_theobroma_article_link', true) !== $row['source_url']
        || !$imageId || hash_file('sha256', get_attached_file($imageId)) !== $row['sha256']
        || empty($metadata['sizes']['theobroma-media-card'])) {
        throw new RuntimeException('Publication verification failed: ' . $row['key']);
    }
    $result[] = ['id' => $post->ID, 'key' => $row['key'], 'url' => get_permalink($post), 'image_id' => $imageId];
}
foreach ($protected as $id => $before) {
    if ($snapshot($id) !== $before) {
        throw new RuntimeException('An existing media article changed: ' . $id);
    }
}
echo wp_json_encode(['verified' => count($result), 'protected_existing' => count($protected), 'articles' => $result], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
