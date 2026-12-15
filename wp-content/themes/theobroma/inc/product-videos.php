<?php
declare(strict_types=1);

/** Only local WordPress video attachments, with an optional image poster. */
function theobroma_normalize_product_videos($value): array {
    $videos = array();
    if (!is_array($value)) { return $videos; }
    foreach ($value as $row) {
        if (!is_array($row)) { continue; }
        $id = is_scalar($row['video_id'] ?? null) ? absint($row['video_id']) : 0;
        if (!$id || isset($videos[$id]) || get_post_type($id) !== 'attachment'
            || !in_array(get_post_mime_type($id), array('video/mp4', 'video/webm'), true)
            || !wp_get_attachment_url($id)) { continue; }
        $poster = is_scalar($row['poster_id'] ?? null) ? absint($row['poster_id']) : 0;
        $videos[$id] = array('video_id' => $id, 'poster_id' => wp_attachment_is_image($poster) ? $poster : 0);
        if (count($videos) >= 8) { break; }
    }
    return array_values($videos);
}

function theobroma_product_videos(int $product_id): array {
    return theobroma_normalize_product_videos(get_post_meta($product_id, '_theobroma_product_videos', true));
}

function theobroma_product_videos_admin_row(array $row = array(), int $index = 0): void {
    $id = absint($row['video_id'] ?? 0);
    $poster = absint($row['poster_id'] ?? 0);
    ?>
    <div data-product-video-row style="border:1px solid #dcdcde;padding:12px;margin:12px 0;background:#fff">
        <input type="hidden" data-video-id name="theobroma_product_videos[<?php echo esc_attr((string) $index); ?>][video_id]" value="<?php echo esc_attr((string) $id); ?>">
        <input type="hidden" data-poster-id name="theobroma_product_videos[<?php echo esc_attr((string) $index); ?>][poster_id]" value="<?php echo esc_attr((string) $poster); ?>">
        <strong data-video-title><?php echo esc_html($id ? get_the_title($id) : 'Видео'); ?></strong>
        <div data-video-poster><?php if ($poster) { echo wp_get_attachment_image($poster, 'thumbnail', false, array('style' => 'max-width:96px;height:auto')); } ?></div>
        <p><button type="button" class="button" data-video-poster-select>Выбрать обложку</button> <button type="button" class="button-link" data-video-poster-clear>Основное фото товара</button></p>
        <button type="button" class="button" data-video-move="up">Выше</button>
        <button type="button" class="button" data-video-move="down">Ниже</button>
        <button type="button" class="button-link-delete" data-video-remove>Убрать видео</button>
    </div>
    <?php
}

function theobroma_product_videos_metabox(WP_Post $post): void {
    wp_nonce_field('theobroma_product_videos_' . $post->ID, 'theobroma_product_videos_nonce');
    ?>
    <div data-product-videos-admin>
        <input type="hidden" name="theobroma_product_videos_present" value="1">
        <p>До 8 роликов MP4 или WebM. Рекомендуем MP4 с кодеком H.264. Видео появятся после фотографий. Обложка по умолчанию — основное фото товара.</p>
        <div data-product-video-list><?php foreach (theobroma_product_videos($post->ID) as $index => $row) { theobroma_product_videos_admin_row($row, $index); } ?></div>
        <button type="button" class="button" data-product-video-add>Добавить видео</button>
        <p data-product-video-admin-status role="status" aria-live="polite"></p>
        <template data-product-video-template><?php theobroma_product_videos_admin_row(); ?></template>
    </div>
    <?php
}
add_action('add_meta_boxes_product', static function (): void {
    add_meta_box('theobroma-product-videos', 'Видео в галерее', 'theobroma_product_videos_metabox', 'product', 'normal', 'default');
});

add_action('admin_enqueue_scripts', static function (): void {
    if (get_current_screen()?->id !== 'product') { return; }
    wp_enqueue_media();
    wp_enqueue_script('theobroma-product-videos-admin', get_template_directory_uri() . '/assets/js/product-videos-admin.js', array('media-editor'),
        (string) filemtime(get_template_directory() . '/assets/js/product-videos-admin.js'), true);
});

function theobroma_save_product_videos(int $post_id): void {
    $nonce = $_POST['theobroma_product_videos_nonce'] ?? '';
    if (!isset($_POST['theobroma_product_videos_present']) || !is_string($nonce)
        || !wp_verify_nonce($nonce, 'theobroma_product_videos_' . $post_id)
        || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($post_id)
        || get_post_type($post_id) !== 'product' || !current_user_can('edit_post', $post_id)) { return; }
    update_post_meta($post_id, '_theobroma_product_videos', theobroma_normalize_product_videos(wp_unslash($_POST['theobroma_product_videos'] ?? array())));
}
add_action('save_post_product', 'theobroma_save_product_videos', 20);

add_action('wp_enqueue_scripts', static function (): void {
    if (!class_exists('WooCommerce')) { return; }
    $theme = get_template_directory();
    wp_enqueue_style('theobroma-product-videos', get_template_directory_uri() . '/assets/css/product-videos.css', array('theobroma-design-system'), (string) filemtime($theme . '/assets/css/product-videos.css'));
    wp_enqueue_script('theobroma-product-videos', get_template_directory_uri() . '/assets/js/product-videos.js', array('theobroma-commerce-modals'), (string) filemtime($theme . '/assets/js/product-videos.js'), array('strategy' => 'defer', 'in_footer' => true));
}, 115);
