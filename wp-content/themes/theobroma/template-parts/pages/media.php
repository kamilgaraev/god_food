<?php
$media_posts = new WP_Query(array(
    'post_type' => 'post',
    'post_status' => 'publish',
    'category_name' => 'media',
    'posts_per_page' => 12,
    'orderby' => array('date' => 'DESC', 'menu_order' => 'ASC'),
    'no_found_rows' => true,
));
?>
<main class="media-page">
    <header class="media-intro">
        <nav class="media-breadcrumb" aria-label="Хлебные крошки"><a href="<?php echo esc_url(home_url('/')); ?>">Главная</a><span aria-hidden="true">/</span><strong aria-current="page">Медиа о нас</strong></nav>
        <h1>Медиа <em>о нас</em></h1>
        <p class="media-lead">Публикации, интервью и экспертные комментарии Theobroma — о шоколаде, его составе и работе нашей фабрики.</p>
    </header>
    <div class="media-grid">
        <?php $media_post_index = 0; ?>
        <?php while ($media_posts->have_posts()) : $media_posts->the_post(); ?>
            <?php get_template_part('template-parts/media/card', null, array('post' => get_post(), 'priority' => $media_post_index === 0)); ?>
        <?php $media_post_index++; endwhile; wp_reset_postdata(); ?>
    </div>
</main>
