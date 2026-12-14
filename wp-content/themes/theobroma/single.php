<?php
if (!have_posts()) {
    status_header(404);
    exit;
}

the_post();
$article_link = (string) get_post_meta(get_the_ID(), '_theobroma_article_link', true);
$related_product_ids = array_values(array_filter(array_map('absint', (array) get_post_meta(get_the_ID(), '_theobroma_product_ids', true))));
$related_articles = function_exists('theobroma_related_media_posts') ? theobroma_related_media_posts(get_the_ID(), 3) : array();
get_header();
?>
<main class="media-article-page">
<article class="media-article">
    <nav class="media-article-breadcrumb" aria-label="Хлебные крошки">
        <a href="<?php echo esc_url(home_url('/')); ?>">Главная</a><span aria-hidden="true">/</span><a href="<?php echo esc_url(theobroma_page_url('Медиа')); ?>">Медиа о нас</a><span aria-hidden="true">/</span><strong aria-current="page">Статья</strong>
    </nav>
    <header class="media-article-hero">
        <h1><?php the_title(); ?></h1>
        <div class="media-article-meta">
            <time datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date('d.m.Y')); ?></time>
            <?php $media_publisher = (string) get_post_meta(get_the_ID(), '_theobroma_media_publisher', true); ?>
            <?php if ($media_publisher !== '') : ?><span class="media-article-publisher"><?php echo esc_html($media_publisher); ?></span><?php endif; ?>
            <a href="<?php echo esc_url(theobroma_page_url('Медиа')); ?>">Все материалы</a>
        </div>
    </header>
    <?php if (has_post_thumbnail()) : ?>
        <figure class="media-article-cover"><?php the_post_thumbnail('large', array('loading' => 'eager', 'fetchpriority' => 'high', 'decoding' => 'async', 'sizes' => '(max-width: 1199px) 100vw, 1160px', 'alt' => get_post_meta(get_post_thumbnail_id(), '_wp_attachment_image_alt', true) ?: get_the_title())); ?></figure>
    <?php endif; ?>
    <div class="media-article-copy"><?php echo wp_kses_post(get_the_content()); ?></div>
    <?php if ($article_link !== '') : ?>
        <a class="media-article-source" href="<?php echo esc_url($article_link); ?>" target="_blank" rel="noopener noreferrer">Читать в источнике <span aria-hidden="true">↗</span></a>
    <?php endif; ?>
    <?php if ($related_product_ids && function_exists('wc_get_product')) : ?>
        <?php $related_products = array_filter(array_map('wc_get_product', $related_product_ids)); ?>
        <?php if ($related_products) : ?>
            <section class="media-article-products" aria-labelledby="media-article-products-title">
                <h2 id="media-article-products-title">Шоколад по теме статьи</h2>
                <div class="media-article-products-grid home-product-grid">
                    <?php foreach ($related_products as $product) : ?>
                        <?php get_template_part('template-parts/home/product-card', null, array('product' => $product)); ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($related_articles) : ?>
        <section class="media-article-related" aria-labelledby="media-article-related-title">
            <h2 id="media-article-related-title">Ещё в медиа</h2>
            <div class="media-article-related-grid">
                <?php foreach ($related_articles as $related_article) : ?>
                    <?php get_template_part('template-parts/media/card', null, array('post' => $related_article)); ?>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</article>
</main>
<?php get_footer(); ?>
