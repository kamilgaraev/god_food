<?php
$media_item = get_post($args['post'] ?? get_the_ID());
if (!$media_item) { return; }
$media_publisher = (string) get_post_meta($media_item->ID, '_theobroma_media_publisher', true);
$media_priority = !empty($args['priority']);
?>
<article class="media-card">
    <a class="media-card-link" href="<?php echo esc_url(get_permalink($media_item)); ?>">
        <span class="media-card-image"><?php echo get_the_post_thumbnail($media_item, 'large', array('loading' => $media_priority ? 'eager' : 'lazy', 'fetchpriority' => $media_priority ? 'high' : 'auto', 'decoding' => 'async', 'sizes' => '(max-width: 600px) calc(100vw - 36px), (max-width: 1199px) calc((100vw - 96px) / 2), 360px')); ?></span>
        <span class="media-card-body">
            <span class="media-card-meta"><time datetime="<?php echo esc_attr(get_the_date('c', $media_item)); ?>"><?php echo esc_html(get_the_date('d.m.Y', $media_item)); ?></time><?php if ($media_publisher !== '') : ?><span><?php echo esc_html($media_publisher); ?></span><?php endif; ?></span>
            <h2><?php echo esc_html(get_the_title($media_item)); ?></h2>
            <span class="media-card-excerpt"><?php echo esc_html(get_the_excerpt($media_item)); ?></span>
            <span class="media-card-arrow">Читать материал <svg aria-hidden="true" width="20" height="16" viewBox="0 0 20 16" fill="none"><path d="M1 8h17m-6-6 6 6-6 6" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
        </span>
    </a>
</article>
