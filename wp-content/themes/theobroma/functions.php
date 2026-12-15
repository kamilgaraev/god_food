<?php
declare(strict_types=1);

require_once get_template_directory() . '/inc/homepage.php';
require_once get_template_directory() . '/inc/checkout-order-button.php';
require_once get_template_directory() . '/inc/product-images.php';
require_once get_template_directory() . '/inc/product-videos.php';
require_once get_template_directory() . '/inc/contact-request-validation.php';
require_once get_template_directory() . '/inc/chocolate-sample-request.php';
require_once get_template_directory() . '/inc/email-template.php';
require_once get_template_directory() . '/inc/account-addresses.php';
require_once get_template_directory() . '/inc/checkout-page.php';
require_once get_template_directory() . '/inc/buy-partners.php';
require_once get_template_directory() . '/inc/corporate-content.php';
require_once get_template_directory() . '/inc/corporate-sections.php';
require_once get_template_directory() . '/inc/admin-corporate-sections.php';

/** Canonical visual roles follow the theme and plugin layout styles. */
function theobroma_design_system_assets(): void {
    $path = get_template_directory() . '/assets/css/design-system.css';
    wp_enqueue_style(
        'theobroma-design-system',
        get_template_directory_uri() . '/assets/css/design-system.css',
        array('theobroma-home-redesign'),
        (string) filemtime($path)
    );
}
add_action('wp_enqueue_scripts', 'theobroma_design_system_assets', 100);

/** Media shares the storefront tokens, with flow layout for long article titles. */
function theobroma_media_assets(): void {
    if (!is_page('media') && !(is_single() && has_category('media'))) {
        return;
    }
    $path = get_template_directory() . '/assets/css/media.css';
    wp_enqueue_style('theobroma-media', get_template_directory_uri() . '/assets/css/media.css', array('theobroma-design-system'), (string) filemtime($path));
}
add_action('wp_enqueue_scripts', 'theobroma_media_assets', 110);



function theobroma_setup(): void {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('woocommerce');
    add_theme_support('custom-logo', array('height' => 80, 'width' => 300, 'flex-height' => true, 'flex-width' => true));
    add_theme_support('html5', array('search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script'));
    add_image_size('theobroma-media-card', 480, 360, true);
    foreach (theobroma_product_image_sizes() as $name => [$width, $height, $crop]) {
        add_image_size($name, $width, $height, $crop);
    }
    register_nav_menus(array('primary' => __('Главное меню', 'theobroma')));
}
add_action('after_setup_theme', 'theobroma_setup');

function theobroma_disable_emoji_assets(): void {
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('wp_print_styles', 'print_emoji_styles');
    remove_action('wp_enqueue_scripts', 'wp_enqueue_emoji_styles');
}
add_action('init', 'theobroma_disable_emoji_assets');

function theobroma_redirect_legacy_wordpress_routes(): void {
    if (is_admin() || wp_doing_ajax()) {
        return;
    }

    $target = '';
    $request_path = trim((string) wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
    if ($request_path === 'buy-old') {
        $target = theobroma_page_url('Где купить');
    } elseif (is_page()) {
        $page = get_queried_object();
        $page_redirects = array(
            'marketplace' => theobroma_page_url('Где купить'),
            'sample-page' => home_url('/'),
            'offer' => home_url('/oferta/'),
            'policy-2' => home_url('/policy/'),
        );
        if ($page instanceof WP_Post && isset($page_redirects[$page->post_name])) {
            $target = $page_redirects[$page->post_name];
        }
    } elseif (is_author()) {
        $target = home_url('/');
    } elseif (is_single()) {
        $post = get_queried_object();
        if ($post instanceof WP_Post && rawurldecode($post->post_name) === 'привет-мир') {
            $target = home_url('/');
        }
    } elseif (is_category()) {
        $term = get_queried_object();
        if ($term instanceof WP_Term && rawurldecode($term->slug) === 'без-рубрики') {
            $target = theobroma_page_url('Медиа');
        }
    }

    if ($target !== '') {
        wp_safe_redirect($target, 301, 'Theobroma');
        exit;
    }
}
add_action('template_redirect', 'theobroma_redirect_legacy_wordpress_routes');

function theobroma_home_bundle_is_current(): bool {
    static $current = null;
    if ($current !== null) {
        return $current;
    }
    $current = false;
    $theme_dir = get_stylesheet_directory();
    $path = $theme_dir . '/assets/css/home-bundle.css';
    if (!is_readable($path)) {
        return $current;
    }
    $handle = fopen($path, 'rb');
    $header = $handle ? fgets($handle) : false;
    if ($handle) {
        fclose($handle);
    }
    if (!is_string($header) || !preg_match('/source-sha256 style\.css=([a-f0-9]{64}) home-redesign\.css=([a-f0-9]{64})/', $header, $hashes)) {
        return $current;
    }
    $style = file_get_contents($theme_dir . '/style.css');
    $home = file_get_contents($theme_dir . '/assets/css/home-redesign.css');
    if (!is_string($style) || !is_string($home)
        || hash('sha256', str_replace("\r\n", "\n", $style)) !== $hashes[1]
        || hash('sha256', str_replace("\r\n", "\n", $home)) !== $hashes[2]) {
        return $current;
    }
    $current = true;
    return $current;
}

function theobroma_assets(): void {
    $theme_dir = get_stylesheet_directory();
    $home_bundle = is_front_page() && theobroma_home_bundle_is_current();
    wp_enqueue_style(
        'theobroma-style',
        $home_bundle ? get_template_directory_uri() . '/assets/css/home-bundle.css' : get_stylesheet_uri(),
        array(),
        (string) filemtime($theme_dir . ($home_bundle ? '/assets/css/home-bundle.css' : '/style.css'))
    );
    wp_enqueue_style(
        'theobroma-home-redesign',
        $home_bundle ? false : get_template_directory_uri() . '/assets/css/home-redesign.css',
        array('theobroma-style'),
        (string) filemtime($theme_dir . '/assets/css/home-redesign.css')
    );
    wp_enqueue_style(
        'theobroma-hero-alignment',
        get_template_directory_uri() . '/assets/css/hero-alignment.css',
        array('theobroma-home-redesign'),
        (string) filemtime($theme_dir . '/assets/css/hero-alignment.css')
    );
    wp_enqueue_script(
        'theobroma-site-header',
        get_template_directory_uri() . '/assets/js/site-header.js',
        array(),
        (string) filemtime($theme_dir . '/assets/js/site-header.js'),
        array('strategy' => 'defer', 'in_footer' => true)
    );
    wp_enqueue_script(
        'theobroma-decorative-motion',
        get_template_directory_uri() . '/assets/js/decorative-motion.js',
        array(),
        (string) filemtime($theme_dir . '/assets/js/decorative-motion.js'),
        array('strategy' => 'defer', 'in_footer' => true)
    );
    wp_enqueue_script(
        'theobroma-phone-input',
        get_template_directory_uri() . '/assets/js/phone-input.js',
        array(),
        (string) filemtime($theme_dir . '/assets/js/phone-input.js'),
        array('strategy' => 'defer', 'in_footer' => true)
    );

    if (is_page('Корпоративные подарки')) {
        wp_enqueue_style('theobroma-corporate', get_template_directory_uri() . '/assets/css/corporate-gifts.css', array('theobroma-home-redesign'), (string) filemtime($theme_dir . '/assets/css/corporate-gifts.css'));
        wp_enqueue_script('theobroma-corporate', get_template_directory_uri() . '/assets/js/corporate-gifts.js', array(), (string) filemtime($theme_dir . '/assets/js/corporate-gifts.js'), array('strategy' => 'defer', 'in_footer' => true));
    }

    if (is_front_page()) {
        wp_enqueue_script(
            'theobroma-homepage',
            get_template_directory_uri() . '/assets/js/homepage.js',
            class_exists('WooCommerce') ? array('jquery', 'wc-add-to-cart') : array(),
            (string) filemtime($theme_dir . '/assets/js/homepage.js'),
            array('strategy' => 'defer', 'in_footer' => true)
        );
    }

    if (is_page('buy')) {
        wp_enqueue_script(
            'theobroma-buy-tabs',
            get_template_directory_uri() . '/assets/js/buy-tabs.js',
            array(),
            (string) filemtime($theme_dir . '/assets/js/buy-tabs.js'),
            array('strategy' => 'defer', 'in_footer' => true)
        );
    }

    if (class_exists('WooCommerce')) {
        if (is_checkout() || is_account_page()) {
            wp_enqueue_style(
                'theobroma-woocommerce-order-ui',
                get_template_directory_uri() . '/assets/css/woocommerce-order-ui.css',
                array('theobroma-style'),
                (string) filemtime($theme_dir . '/assets/css/woocommerce-order-ui.css')
            );
        }

        if (is_shop() || is_product_category()) {
            wp_enqueue_script(
                'theobroma-catalog-filters',
                get_template_directory_uri() . '/assets/js/catalog-filters.js',
                array(),
                (string) filemtime($theme_dir . '/assets/js/catalog-filters.js'),
                array('strategy' => 'defer', 'in_footer' => true)
            );
        }

        foreach (array('wc-add-to-cart', 'wc-country-select', 'wc-address-i18n', 'wc-checkout') as $handle) {
            wp_enqueue_script($handle);
            if (is_front_page() && $handle !== 'wc-add-to-cart') {
                wp_script_add_data($handle, 'strategy', 'defer');
            }
        }

        wp_enqueue_script(
            'theobroma-commerce-modals',
            get_template_directory_uri() . '/assets/js/commerce-modals.js',
            array('jquery', 'wc-add-to-cart', 'wc-country-select', 'wc-address-i18n', 'wc-checkout'),
            (string) filemtime($theme_dir . '/assets/js/commerce-modals.js'),
            array('strategy' => 'defer', 'in_footer' => true)
        );
        wp_localize_script('theobroma-commerce-modals', 'theobromaCommerce', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'wcAjaxUrl' => class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('%%endpoint%%') : '',
            'nonce' => wp_create_nonce('theobroma_commerce'),
            'cartUrl' => wc_get_cart_url(),
            'checkoutUrl' => wc_get_checkout_url(),
            'shopUrl' => wc_get_page_permalink('shop'),
            'wishlistIds' => array_values(array_map('absint', (array) apply_filters('theobroma_wishlist_ids', array()))),
            'wishlistLoggedIn' => is_user_logged_in(),
        ));

        if (!is_user_logged_in()) {
            wp_enqueue_script(
                'theobroma-account-modal',
                get_template_directory_uri() . '/assets/js/account-modal.js',
                array(),
                (string) filemtime($theme_dir . '/assets/js/account-modal.js'),
                array('strategy' => 'defer', 'in_footer' => true)
            );

            if (is_account_page()) {
                wp_enqueue_script(
                    'theobroma-account-page-auth',
                    get_template_directory_uri() . '/assets/js/account-page-auth.js',
                    array(),
                    (string) filemtime($theme_dir . '/assets/js/account-page-auth.js'),
                    array('strategy' => 'defer', 'in_footer' => true)
                );
            }
        }
    }
}
add_action('wp_enqueue_scripts', 'theobroma_assets');

function theobroma_defer_home_dependency_scripts(): void {
    if (!is_front_page()) {
        return;
    }

    foreach (array(
        'jquery-core', 'jquery-migrate', 'sourcebuster-js', 'wc-order-attribution',
        'theobroma-leaflet', 'theobroma-delivery-core', 'theobroma-commerce-checkout',
    ) as $handle) {
        wp_script_add_data($handle, 'strategy', 'defer');
    }
}
add_action('wp_enqueue_scripts', 'theobroma_defer_home_dependency_scripts', 100);

function theobroma_defer_home_hidden_styles(string $tag, string $handle): string {
    if (!is_front_page() || !in_array($handle, array(
        'wc-blocks-style', 'theobroma-photo-showcases', 'woocommerce-layout',
        'woocommerce-general', 'theobroma-leaflet', 'theobroma-commerce-delivery',
        'theobroma-checkout-steps',
    ), true)) {
        return $tag;
    }

    return str_replace(" media='all'", " media='print' onload=\"this.media='all'\"", $tag);
}
add_filter('style_loader_tag', 'theobroma_defer_home_hidden_styles', 10, 2);

function theobroma_noncritical_script_priority(string $tag, string $handle): string {
    $noncritical = array(
        'wc-jquery-blockui', 'wc-js-cookie', 'woocommerce', 'wc-country-select',
        'wc-address-i18n', 'wc-checkout', 'theobroma-homepage', 'theobroma-decorative-motion',
        'theobroma-commerce-modals', 'theobroma-account-modal',
    );
    if (!is_front_page() || !in_array($handle, $noncritical, true) || str_contains($tag, 'fetchpriority=')) {
        return $tag;
    }
    return preg_replace('/^<script\s/', '<script fetchpriority="low" ', $tag, 1) ?: $tag;
}
add_filter('script_loader_tag', 'theobroma_noncritical_script_priority', 10, 2);

function theobroma_preload_critical_fonts(): void {
    $font_base = get_template_directory_uri() . '/assets/fonts/';
    if (!has_site_icon()) {
        $icon_base = get_template_directory_uri() . '/assets/icons/';
        printf('<link rel="icon" href="%s" type="image/svg+xml">' . "\n", esc_url($icon_base . 'favicon.svg'));
        printf('<link rel="icon" href="%s" type="image/png" sizes="32x32">' . "\n", esc_url($icon_base . 'favicon-32.png'));
        printf('<link rel="apple-touch-icon" href="%s" sizes="180x180">' . "\n", esc_url($icon_base . 'apple-touch-icon.png'));
        printf('<link rel="manifest" href="%s">' . "\n", esc_url($icon_base . 'site.webmanifest'));
    }
    foreach (array('montserrat-cyrillic.woff2', is_front_page() ? 'cormorant-hero-400.woff2' : 'cormorant-cyrillic-variable.woff2') as $font) {
        printf(
            '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
            esc_url($font_base . $font)
        );
    }
}
add_action('wp_head', 'theobroma_preload_critical_fonts', 2);

function theobroma_preload_home_hero(): void {
    if (!is_front_page()) {
        return;
    }
    $images = get_template_directory_uri() . '/assets/images/';
    printf('<link rel="preload" href="%s" as="image" type="image/webp" fetchpriority="high">' . "\n", esc_url($images . 'hero-original-stripes.webp'));
    printf('<link rel="preload" href="%s" as="image" type="image/webp" media="(max-width: 600px)" fetchpriority="high">' . "\n", esc_url($images . 'hero-chocolate-mobile.webp'));
}
add_action('wp_head', 'theobroma_preload_home_hero', 3);

add_filter('show_admin_bar', '__return_false');

/** @return WP_Post[] */
function theobroma_related_media_posts(int $post_id, int $limit = 3): array {
    $post = get_post($post_id);
    if (!$post instanceof WP_Post || $post->post_type !== 'post' || $limit < 1) {
        return array();
    }

    $category_ids = wp_get_post_categories($post_id, array('fields' => 'ids'));
    $query = array(
        'post_type' => 'post',
        'post_status' => 'publish',
        'post__not_in' => array($post_id),
        'posts_per_page' => $limit,
        'orderby' => 'date',
        'order' => 'DESC',
        'no_found_rows' => true,
    );
    if ($category_ids !== array()) {
        $query['category__in'] = array_map('absint', $category_ids);
    }

    return array_values(array_filter(
        get_posts($query),
        static fn($related): bool => $related instanceof WP_Post
    ));
}

function theobroma_content(string $key): string {
    $defaults = array(
        'shipping_text' => 'Бесплатная доставка от 3000 рублей',
        'hero_line_1' => 'Абсолютно',
        'hero_line_2' => 'натуральный',
        'hero_line_3' => 'шоколад',
        'hero_subtitle' => 'Необычный, кусковой, пористый шоколад',
        'products_accent' => 'Продукция',
        'products_heading' => 'Пища богов',
        'products_note' => 'Натуральный состав, сложный вкус и привычка выбирать лучшее каждый день.',
        'story_heading' => "Theobroma — абсолютно\nнатуральный шоколад",
        'story_text' => "Компания Theobroma Пища Богов — российский бренд,\nкоторый бережно сочетает вековые кулинарные\nтрадиции с современными технологиями в создании\nнатурального шоколада и какао.",
        'contact_heading' => 'Остались',
        'contact_accent' => 'вопросы?',
        'contact_success' => 'Спасибо! Мы скоро свяжемся с вами.',
        'corporate_hero_title' => 'Корпоративные подарки',
        'corporate_hero_accent' => 'со вкусом заботы',
        'corporate_intro' => 'Создадим шоколадные подарки для клиентов, команды и партнёров: от готовых наборов до брендированных решений под ваш повод.',
        'corporate_branding_1_title' => 'Фирменная упаковка',
        'corporate_branding_1_text' => 'Подберём коробку, ленту и цветовую гамму под стиль вашей компании.',
        'corporate_branding_2_title' => 'Открытки и вкладыши',
        'corporate_branding_2_text' => 'Добавим логотип, персональное обращение или поздравление для получателя.',
        'corporate_branding_3_title' => 'Состав набора',
        'corporate_branding_3_text' => 'Соберём ассортимент из доступных вкусов и форматов шоколада Theobroma.',
        'corporate_case_1_title' => 'Подарки клиентам',
        'corporate_case_1_text' => 'Брендированный набор для благодарности, события или завершения проекта.',
        'corporate_case_2_title' => 'Забота о команде',
        'corporate_case_2_text' => 'Подарочные комплекты для праздников, welcome-наборов и внутренних событий.',
        'corporate_case_3_title' => 'Партнёрские события',
        'corporate_case_3_text' => 'Компактные подарки для конференций, встреч и деловых мероприятий.',
        'corporate_minimum' => 'Минимальный тираж и стоимость зависят от состава, упаковки и брендирования. После заявки менеджер подтвердит доступный объём, сроки и логистику.',
        'value_1_title' => 'Признание экспертов',
        'value_1_text_1' => 'Продукт года по версии WorldFood Moscow',
        'value_1_text_2' => 'Лауреат премии «Здоровое питание» (2015)',
        'value_2_title' => 'Натуральный состав',
        'value_2_text' => 'Бережно сохраняем природные свойства какао и используем только чистые ингредиенты без лишних добавок.',
        'value_3_title' => 'Без белого сахара',
        'value_3_text' => 'Мы используем кокосовый сахар — природный источник минералов: калия, магния, цинка и железа.',
        'reviews_accent' => 'Отзывы',
        'reviews_heading' => 'о наших продуктах',
        'footer_address' => "Адрес фабрики:\nМосковская обл.,\nНаро-Фоминский г.о.,\nд.Софьино 230А. 143345",
        'footer_phone_1' => '+7 499 755 54 90',
        'footer_phone_2' => '+7 800 444 70 54',
        'footer_info_email' => 'info@theobroma.msk.ru',
        'footer_info_note' => "Коммерческие предложения\nи любые другие вопросы",
        'footer_opt_email' => 'opt@theobroma.msk.ru',
        'footer_opt_note' => 'Запросы по оптовым покупкам',
        'footer_press_email' => 'press@theobroma.msk.ru',
        'footer_press_note' => 'По вопросам сотрудничества со СМИ',
        'footer_company' => "ООО «Пища Богов»\nИНН 7729769598\nОГРН 1147746398612",
        'footer_bank' => "Банковские реквизиты:\nРасчетный счет 40702810902500137198 в ООО \"Банк Точка\"\nБИК 044525104\nк/с 30101810745374525104",
        'social_vk' => 'https://vk.com/theobroma.chocolate',
        'social_telegram' => 'https://t.me/teobroma_chocolate',
        'social_whatsapp' => 'https://wa.me/79257555626',
        'social_dzen' => 'https://dzen.ru/pishchabogov',
    );
    $defaults = array_merge($defaults, theobroma_cacao_default_settings());
    $settings = get_option('theobroma_content_settings', array());
    return isset($settings[$key]) && is_string($settings[$key]) && $settings[$key] !== '' ? $settings[$key] : ($defaults[$key] ?? '');
}

function theobroma_page_url(string $title): string {
    $known_slugs = array(
        'Политика конфиденциальности' => 'policy',
        'Согласие на обработку персональных данных' => 'consent',
        'Пользовательское соглашение' => 'agreement',
        'Публичная оферта' => 'oferta',
        'Медиа' => 'media',
    );
    if (isset($known_slugs[$title])) {
        $page = get_page_by_path($known_slugs[$title], OBJECT, 'page');
        if ($page instanceof WP_Post) {
            return (string) get_permalink($page);
        }
    }
    $page = get_page_by_title($title, OBJECT, 'page');
    return $page ? (string) get_permalink($page) : home_url('/');
}

function theobroma_register_contact_requests(): void {
    register_post_type('contact_request', array(
        'labels' => array('name' => __('Заявки', 'theobroma'), 'singular_name' => __('Заявка', 'theobroma')),
        'public' => false,
        'show_ui' => true,
        'menu_icon' => 'dashicons-email-alt',
        'supports' => array('title', 'editor'),
    ));
}
add_action('init', 'theobroma_register_contact_requests');

function theobroma_register_recipes(): void {
    register_post_type('theobroma_recipe', array(
        'labels' => array(
            'name' => __('Рецепты', 'theobroma'),
            'singular_name' => __('Рецепт', 'theobroma'),
            'add_new_item' => __('Добавить рецепт', 'theobroma'),
            'edit_item' => __('Редактировать рецепт', 'theobroma'),
        ),
        'public' => true,
        'show_in_rest' => true,
        'has_archive' => false,
        'rewrite' => array('slug' => 'recipe', 'with_front' => false),
        'menu_icon' => 'dashicons-food',
        'supports' => array('title', 'editor', 'excerpt', 'thumbnail', 'page-attributes'),
    ));
}
add_action('init', 'theobroma_register_recipes');

function theobroma_register_reviews(): void {
    register_post_type('theobroma_review', array(
        'labels' => array(
            'name' => __('Отзывы сайта', 'theobroma'),
            'singular_name' => __('Отзыв', 'theobroma'),
            'add_new_item' => __('Добавить отзыв', 'theobroma'),
            'edit_item' => __('Редактировать отзыв', 'theobroma'),
        ),
        'public' => false,
        'show_ui' => true,
        'show_in_menu' => true,
        'menu_icon' => 'dashicons-format-quote',
        'supports' => array('title', 'editor', 'page-attributes'),
    ));
}
add_action('init', 'theobroma_register_reviews');

/**
 * Return a structured recipe field saved as JSON in post meta.
 *
 * @return array<int, array<string, string>>
 */
function theobroma_recipe_rows(int $post_id, string $key): array {
    $value = get_post_meta($post_id, $key, true);
    if (!is_string($value) || $value === '') {
        return array();
    }
    $rows = json_decode($value, true);
    return is_array($rows) ? $rows : array();
}

function theobroma_recipe_url(string $slug): string {
    $recipe = get_page_by_path($slug, OBJECT, 'theobroma_recipe');
    return $recipe instanceof WP_Post ? (string) get_permalink($recipe) : theobroma_page_url('Рецепты');
}

function theobroma_catalog_layout(): void {
    if (function_exists('is_shop') && (is_shop() || is_product_category())) {
        remove_action('woocommerce_before_main_content', 'woocommerce_breadcrumb', 20);
        remove_action('woocommerce_shop_loop_header', 'woocommerce_product_taxonomy_archive_header', 10);
        remove_action('woocommerce_before_shop_loop', 'woocommerce_result_count', 20);
        remove_action('woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30);
    }
}
add_action('wp', 'theobroma_catalog_layout');

/**
 * Return the product categories that should be available in the catalog.
 * Empty categories and WooCommerce's technical default category are hidden.
 *
 * @return WP_Term[]
 */
function theobroma_catalog_categories(): array {
    if (!taxonomy_exists('product_cat')) {
        return array();
    }

    $terms = get_terms(array(
        'taxonomy' => 'product_cat',
        'hide_empty' => true,
        'orderby' => 'name',
        'order' => 'ASC',
    ));

    if (is_wp_error($terms)) {
        return array();
    }

    return array_values(array_filter($terms, static function ($term): bool {
        return $term instanceof WP_Term && !in_array($term->slug, array('uncategorized', 'misc'), true);
    }));
}

/**
 * Keep the existing chocolate 200g landing tab when it exists; otherwise use
 * the first category managed in WooCommerce.
 *
 * @param WP_Term[] $categories
 */
function theobroma_catalog_default_slug(array $categories): string {
    foreach ($categories as $category) {
        if ($category instanceof WP_Term && $category->slug === 'chocolate-200g') {
            return $category->slug;
        }
    }

    $first = $categories[0] ?? null;
    return $first instanceof WP_Term ? $first->slug : '';
}

function theobroma_catalog_thumbnail_frame_open(): void {
    if (function_exists('is_shop') && (is_shop() || is_product_category())) {
        echo '<span class="catalog-product-image">';
    }
}
add_action('woocommerce_before_shop_loop_item_title', 'theobroma_catalog_thumbnail_frame_open', 9);

function theobroma_catalog_thumbnail_frame_close(): void {
    if (function_exists('is_shop') && (is_shop() || is_product_category())) {
        echo '</span>';
    }
}
add_action('woocommerce_before_shop_loop_item_title', 'theobroma_catalog_thumbnail_frame_close', 11);

function theobroma_catalog_products(WP_Query $query): void {
    if (!is_admin() && $query->is_main_query() && function_exists('is_shop') && is_shop()) {
        $requested_percentage = theobroma_requested_cacao_percentage();
        if ($requested_percentage !== null) {
            $query->set('theobroma_cacao_percentages', array($requested_percentage));
            $query->set('posts_per_page', 12);
            $query->set('orderby', 'menu_order');
            $query->set('order', 'ASC');
            return;
        }
        $catalog_categories = theobroma_catalog_categories();
        $groups = array_values(array_filter(wp_list_pluck($catalog_categories, 'slug'), 'is_string'));
        $requested_group = sanitize_key(wp_unslash($_GET['product_group'] ?? 'chocolate-200g'));
        $default_group = theobroma_catalog_default_slug($catalog_categories);
        $query->set('product_cat', in_array($requested_group, $groups, true) ? $requested_group : $default_group);
        $query->set('posts_per_page', 12);
        $query->set('orderby', 'menu_order');
        $query->set('order', 'ASC');
    }
}
add_action('pre_get_posts', 'theobroma_catalog_products');

function theobroma_catalog_excerpt(): void {
    global $product;
    if ($product instanceof WC_Product && $product->get_short_description()) {
        $description = wp_strip_all_tags($product->get_short_description());
        $description = preg_replace('/\b(На|на|с|и|в|по)\s+/u', '$1&nbsp;', $description) ?? $description;
        echo '<p class="catalog-product-description">' . wp_kses($description, array()) . '</p>';
    }
}
add_action('woocommerce_after_shop_loop_item_title', 'theobroma_catalog_excerpt', 6);

add_filter('single_product_archive_thumbnail_size', static fn(): string => 'theobroma-product-card');

function theobroma_loop_button_text(string $text, WC_Product $product): string {
    return (function_exists('is_shop') && is_shop()) ? 'Добавить в корзину' : $text;
}
add_filter('woocommerce_product_add_to_cart_text', 'theobroma_loop_button_text', 10, 2);
add_filter('woocommerce_product_single_add_to_cart_text', static fn(): string => 'Добавить в корзину');

add_filter('woocommerce_currency_symbol', static fn(string $symbol, string $currency): string => $currency === 'RUB' ? 'р.' : $symbol, 10, 2);
add_filter('woocommerce_price_format', static fn(string $format): string => '%2$s%1$s');
add_filter('wc_get_price_decimals', static fn(int $decimals): int => 0);
add_filter('wc_get_price_thousand_separator', static fn(string $separator): string => ' ');

/**
 * Keep the classic checkout inside the cart modal as concise as the original
 * storefront while still letting WooCommerce own validation and order data.
 */
function theobroma_checkout_fields(array $fields): array {
    $allowed = array('billing_city', 'billing_first_name', 'billing_phone', 'billing_email');
    foreach (array_keys($fields['billing'] ?? array()) as $key) {
        if (!in_array($key, $allowed, true)) {
            unset($fields['billing'][$key]);
        }
    }

    $field_config = array(
        'billing_city' => array('label' => 'Город', 'placeholder' => '', 'priority' => 10),
        'billing_first_name' => array('label' => '', 'placeholder' => 'Имя', 'priority' => 20),
        'billing_phone' => array('label' => '', 'placeholder' => 'Номер телефона', 'priority' => 30, 'required' => true, 'custom_attributes' => array('inputmode' => 'tel', 'maxlength' => '18')),
        'billing_email' => array('label' => '', 'placeholder' => 'Email', 'priority' => 40),
    );
    foreach ($field_config as $key => $config) {
        if (isset($fields['billing'][$key])) {
            $fields['billing'][$key] = array_merge($fields['billing'][$key], $config, array('class' => array('form-row-wide')));
        }
    }

    $fields['shipping'] = array();
    $fields['account'] = array();
    $fields['order'] = array();
    return $fields;
}
add_filter('woocommerce_checkout_fields', 'theobroma_checkout_fields', 20);
add_filter('woocommerce_cart_needs_shipping_address', '__return_false');
add_filter('woocommerce_checkout_registration_enabled', '__return_false');
add_filter('woocommerce_checkout_privacy_policy_text', '__return_empty_string');

function theobroma_checkout_consent(): void {
    $agreement_url = theobroma_page_url('Пользовательское соглашение');
    $policy_url = theobroma_page_url('Политика конфиденциальности');
    ?>
    <p class="commerce-checkout-consent form-row validate-required">
        <label class="consent">
            <input type="checkbox" name="theobroma_privacy_consent" value="1" required>
            <span>Отправляя форму я даю <a href="<?php echo esc_url($agreement_url); ?>">согласие</a> на <a href="<?php echo esc_url($policy_url); ?>">обработку персональных данных</a></span>
        </label>
    </p>
    <?php
}
add_action('woocommerce_checkout_before_terms_and_conditions', 'theobroma_checkout_consent');

function theobroma_validate_checkout_consent(): void {
    if (sanitize_text_field(wp_unslash($_POST['theobroma_privacy_consent'] ?? '')) !== '1') {
        wc_add_notice('Подтвердите согласие на обработку персональных данных.', 'error');
    }
}
add_action('woocommerce_checkout_process', 'theobroma_validate_checkout_consent');

add_filter('woocommerce_get_terms_and_conditions_checkbox_text', static function (): string {
    $offer_url = theobroma_page_url('Публичная оферта');
    return 'Отправляя форму я соглашаюсь с <a href="' . esc_url($offer_url) . '">публичной офертой</a>';
});

function theobroma_checkout_total(): void {
    if (!function_exists('WC') || !WC()->cart) {
        return;
    }
    ?>
    <div class="commerce-checkout-total"><span>Итоговая сумма:</span><strong><?php echo wp_kses_post(WC()->cart->get_total()); ?></strong></div>
    <?php
}
add_action('woocommerce_checkout_after_terms_and_conditions', 'theobroma_checkout_total');

function theobroma_checkout_afterword(): void {
    echo '<p class="commerce-checkout-afterword">Подтверждение заказа придёт на электронную почту. Статус заказа можно посмотреть в личном кабинете.</p>';
}
add_action('woocommerce_review_order_after_submit', 'theobroma_checkout_afterword');

function theobroma_cart_count_fragment(array $fragments): array {
    $count = function_exists('WC') && WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
    $fragments['.floating-actions .cart-count'] = '<span class="cart-count" aria-hidden="true">' . esc_html((string) $count) . '</span>';
    return $fragments;
}
add_filter('woocommerce_add_to_cart_fragments', 'theobroma_cart_count_fragment');

function theobroma_frontend_product_title(string $title, int $post_id): string {
    if (is_admin() || get_post_type($post_id) !== 'product') {
        return $title;
    }

    $title = mb_strtoupper($title, 'UTF-8');
    return (string) preg_replace('/Г$/u', 'г', $title);
}
add_filter('the_title', 'theobroma_frontend_product_title', 10, 2);

function theobroma_product_modal_title(WC_Product $product): string {
    $heading = trim((string) $product->get_meta('_theobroma_seo_h1', true));
    if ($heading !== '') return $heading;
    $title = $product->get_name();
    if (has_term(array('cacao', 'chia'), 'product_cat', $product->get_id())) {
        return $title;
    }

    return theobroma_frontend_product_title($title, $product->get_id());
}

function theobroma_seo_heading(string $fallback): string {
    $post_id = function_exists('is_shop') && is_shop() ? wc_get_page_id('shop') : get_queried_object_id();
    $heading = is_tax('product_cat')
        ? get_term_meta(get_queried_object_id(), '_theobroma_seo_h1', true)
        : get_post_meta($post_id, '_theobroma_seo_h1', true);
    return trim((string) $heading) ?: $fallback;
}

function theobroma_seo_heading_markup(string $fallback, string $accent = ''): string {
    $heading = theobroma_seo_heading($fallback);
    if ($accent !== '' && str_starts_with($heading, $accent)) {
        return '<em>' . esc_html($accent) . '</em>' . esc_html(substr($heading, strlen($accent)));
    }
    return esc_html($heading);
}

function theobroma_product_benefit_title(WC_Product $product): string {
    $title = trim((string) $product->get_meta('_theobroma_product_benefit_title', true));
    if ($title !== '') {
        return $title;
    }

    return strpos($product->get_sku(), 'theobroma-chia-') === 0
        ? 'Полезные свойства семян чиа'
        : 'Польза кокосового сахара';
}

function theobroma_handle_contact_request(): void {
    check_admin_referer('theobroma_contact', 'theobroma_contact_nonce');
    $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
    $phone = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
    $message = sanitize_textarea_field(wp_unslash($_POST['message'] ?? ''));
    $request_type = sanitize_key(wp_unslash($_POST['request_type'] ?? 'contact'));
    if ($request_type === 'chocolate_samples') {
        $sample_request = theobroma_chocolate_sample_request_from_post($_POST);
        if (!theobroma_chocolate_sample_request_is_valid($sample_request, time())) {
            wp_safe_redirect(add_query_arg('contact', 'error', wp_get_referer() ?: home_url('/')) . '#contact-form');
            exit;
        }
        $client_address = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? ''));
        $sample_request_id = theobroma_save_chocolate_sample_request($sample_request, $client_address);
        if (is_wp_error($sample_request_id)) {
            wp_safe_redirect(add_query_arg('contact', 'error', wp_get_referer() ?: home_url('/')) . '#contact-form');
            exit;
        }
        wp_safe_redirect(add_query_arg('contact', 'sent', wp_get_referer() ?: home_url('/')) . '#contact-form');
        exit;
    }
    $form_id = sanitize_key(wp_unslash($_POST['form_id'] ?? 'home'));
    $form_id = in_array($form_id, array('home', 'cooperation', 'corporate'), true) ? $form_id : 'home';
    $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
    $honeypot = sanitize_text_field(wp_unslash($_POST['theobroma_website'] ?? ''));
    $started_at = absint($_POST['theobroma_form_started'] ?? 0);
    $consent = sanitize_text_field(wp_unslash($_POST['consent'] ?? ''));
    $custom = isset($_POST['custom']) && is_array($_POST['custom'])
        ? wp_unslash($_POST['custom'])
        : array();
    $request = array(
        'name' => $name,
        'phone' => $phone,
        'email' => $email,
        'message' => $message,
        'consent' => $consent,
        'honeypot' => $honeypot,
        'started_at' => $started_at,
        'custom' => $custom,
    );
    // Keep legacy corporate submissions compatible; the new form uses plugin settings.
    $is_corporate_request = $request_type === 'corporate_gift' && $form_id !== 'corporate';
    $valid = $is_corporate_request
        ? theobroma_contact_request_is_valid($request, time())
        : theobroma_standard_contact_request_is_valid($request, $form_id, time());
    if (!$valid) {
        wp_safe_redirect(add_query_arg('contact', 'error', wp_get_referer() ?: home_url('/')));
        exit;
    }
    $standard_lines = $is_corporate_request
        ? array()
        : theobroma_standard_contact_request_lines($form_id, $request);
    $standard_values = $is_corporate_request
        ? array()
        : theobroma_standard_contact_request_values($form_id, $request);
    if ($is_corporate_request) {
        $title_parts = array_values(array_filter(array($name, $phone, $email)));
    } else {
        $title_parts = array_values(array_filter(array(
            $standard_values['name'] ?? '',
            $standard_values['phone'] ?? '',
            $standard_values['email'] ?? '',
        )));
    }
    $request_id = wp_insert_post(
        array(
            'post_type' => 'contact_request',
            'post_status' => 'publish',
            'post_title' => $title_parts !== array() ? implode(' — ', $title_parts) : 'Заявка с сайта',
            'post_content' => $is_corporate_request ? $message : implode("\n", $standard_lines),
        ),
        true
    );
    if (is_wp_error($request_id)) {
        wp_safe_redirect(add_query_arg('contact', 'error', wp_get_referer() ?: home_url('/')) . '#contact-form');
        exit;
    }
    if ($is_corporate_request) {
        $corporate_fields = array(
            'company' => sanitize_text_field(wp_unslash($_POST['company'] ?? '')),
            'gift_type' => sanitize_text_field(wp_unslash($_POST['gift_type'] ?? '')),
            'volume' => sanitize_text_field(wp_unslash($_POST['volume'] ?? '')),
            'branding' => sanitize_text_field(wp_unslash($_POST['branding'] ?? '')),
        );
        $details = theobroma_contact_request_lines($corporate_fields);
        update_post_meta((int) $request_id, '_theobroma_request_type', 'corporate_gift');
        if ($email !== '') {
            update_post_meta((int) $request_id, '_theobroma_request_email', $email);
        }
        $content = implode("\n", $details);
        if ($message !== '') {
            $content .= ($content !== '' ? "\n\n" : '') . $message;
        }
        wp_update_post(array('ID' => (int) $request_id, 'post_content' => $content));
        $corporate_lines = theobroma_contact_request_lines(array_merge($corporate_fields, array(
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'message' => $message,
        )));
        theobroma_send_branded_email(
            sanitize_email((string) get_option('admin_email')),
            'Корпоративная заявка Theobroma',
            'Новая корпоративная заявка',
            $corporate_lines,
            array('На сайте Theobroma появилась новая заявка на корпоративный заказ.')
        );
    } else {
        update_post_meta((int) $request_id, '_theobroma_form_id', $form_id);
        if ($form_id === 'corporate') {
            update_post_meta((int) $request_id, '_theobroma_request_type', 'corporate_gift');
        }
        if (($standard_values['email'] ?? '') !== '') {
            update_post_meta((int) $request_id, '_theobroma_request_email', $standard_values['email']);
        }
        $subject = $form_id === 'corporate' ? 'Корпоративная заявка Theobroma' : ($form_id === 'cooperation'
            ? 'Заявка со страницы «Сотрудничество» Theobroma'
            : 'Заявка с сайта Theobroma');
        theobroma_send_branded_email(
            theobroma_standard_contact_request_recipient($form_id, sanitize_email((string) get_option('admin_email'))),
            $subject,
            $form_id === 'corporate' ? 'Новая корпоративная заявка' : ($form_id === 'cooperation' ? 'Заявка на сотрудничество' : 'Новая заявка с сайта'),
            $standard_lines,
            array('На сайте Theobroma появилась новая заявка. Данные обращения собраны ниже.')
        );
    }
    wp_safe_redirect(add_query_arg('contact', 'sent', wp_get_referer() ?: home_url('/')) . '#contact-form');
    exit;
}

function theobroma_related_product_ids(WC_Product $product, int $limit = 4): array {
    $ids = array_map('absint', wc_get_products(array(
        'status' => 'publish',
        'limit' => -1,
        'return' => 'ids',
        'exclude' => array($product->get_id()),
    )));
    shuffle($ids);

    return array_slice($ids, 0, $limit);
}
add_action('admin_post_nopriv_theobroma_contact', 'theobroma_handle_contact_request');
add_action('admin_post_theobroma_contact', 'theobroma_handle_contact_request');

function theobroma_contact_antispam_fields(): void {
    printf('<input type="hidden" name="theobroma_form_started" value="%d"><p class="theobroma-honeypot" aria-hidden="true"><label>Website<input type="text" name="theobroma_website" tabindex="-1" autocomplete="off"></label></p>', time());
}

/**
 * Shared, progressively enhanced commerce modal shell.
 *
 * Product pages remain valid standalone URLs for SEO and no-JS clients. The
 * catalogue upgrades those URLs to an overlay and keeps browser history in
 * sync, while cart and checkout content is rendered by WooCommerce itself.
 */
function theobroma_render_commerce_modal_root(): void {
    if (is_admin() || !class_exists('WooCommerce')) {
        return;
    }
    ?>
    <div class="commerce-modal" id="commerce-modal" hidden aria-hidden="true">
        <div class="commerce-modal-backdrop" data-commerce-close></div>
        <section class="commerce-modal-panel" role="dialog" aria-modal="true" aria-live="polite" aria-label="<?php esc_attr_e('Информация о товаре', 'theobroma'); ?>">
            <button class="commerce-modal-back" type="button" data-commerce-close><?php esc_html_e('← Назад', 'theobroma'); ?></button>
            <button class="commerce-modal-close" type="button" data-commerce-close aria-label="<?php esc_attr_e('Закрыть', 'theobroma'); ?>"></button>
            <div class="commerce-modal-status" role="status"><?php esc_html_e('Загрузка…', 'theobroma'); ?></div>
            <div class="commerce-modal-content">
                <form class="checkout woocommerce-checkout theobroma-checkout-anchor" method="post" hidden></form>
            </div>
        </section>
    </div>
    <?php
}
add_action('wp_footer', 'theobroma_render_commerce_modal_root', 5);

/**
 * Keep authentication native to WooCommerce while presenting it with the same
 * progressively enhanced side panel as the source storefront.
 */
function theobroma_render_account_modal(): void {
    if (is_admin() || is_user_logged_in() || !class_exists('WooCommerce')) {
        return;
    }

    get_template_part('template-parts/account/modal');
}
add_action('wp_footer', 'theobroma_render_account_modal', 6);

function theobroma_enable_customer_registration(mixed $value): string {
    return 'yes';
}
add_filter('pre_option_woocommerce_enable_myaccount_registration', 'theobroma_enable_customer_registration');

function theobroma_require_customer_password(mixed $value): string {
    return 'no';
}
add_filter('pre_option_woocommerce_registration_generate_password', 'theobroma_require_customer_password');

function theobroma_generate_customer_username(mixed $value): string {
    return 'yes';
}
add_filter('pre_option_woocommerce_registration_generate_username', 'theobroma_generate_customer_username');

function theobroma_allow_customer_email_login(array $credentials): array {
    $login = isset($credentials['user_login']) ? trim((string) $credentials['user_login']) : '';
    if (is_email($login)) {
        $user = get_user_by('email', $login);
        if ($user instanceof WP_User) {
            $credentials['user_login'] = $user->user_login;
        }
    }
    return $credentials;
}
add_filter('woocommerce_login_credentials', 'theobroma_allow_customer_email_login');

function theobroma_account_menu_items(array $items): array {
    return array_filter(array(
        'dashboard'       => __('Главная', 'theobroma'),
        'orders'          => __('Заказы', 'theobroma'),
        'bonuses'         => __('Бонусы', 'theobroma'),
        'edit-address'    => __('Адрес доставки', 'theobroma'),
        'edit-account'    => __('Профиль', 'theobroma'),
        'customer-logout' => $items['customer-logout'] ?? __('Выйти', 'theobroma'),
    ));
}
add_filter('woocommerce_account_menu_items', 'theobroma_account_menu_items');

function theobroma_cart_modal_html(): string {
    ob_start();
    get_template_part('template-parts/commerce/cart-modal');
    return (string) ob_get_clean();
}

function theobroma_ajax_cart_modal(): void {
    check_ajax_referer('theobroma_commerce', 'nonce');
    if (!function_exists('WC')) {
        wp_send_json_error(array('message' => __('Корзина недоступна.', 'theobroma')), 503);
    }
    if (!WC()->cart) {
        wc_load_cart();
    }
    wp_send_json_success(array(
        'html' => theobroma_cart_modal_html(),
        'count' => WC()->cart->get_cart_contents_count(),
    ));
}
add_action('wp_ajax_theobroma_cart_modal', 'theobroma_ajax_cart_modal');
add_action('wp_ajax_nopriv_theobroma_cart_modal', 'theobroma_ajax_cart_modal');

function theobroma_ajax_cart_update(): void {
    check_ajax_referer('theobroma_commerce', 'nonce');
    if (!function_exists('WC')) {
        wp_send_json_error(array('message' => __('Корзина недоступна.', 'theobroma')), 503);
    }
    if (!WC()->cart) {
        wc_load_cart();
    }

    $clear = sanitize_text_field(wp_unslash($_POST['clear'] ?? '')) === '1';
    if ($clear) {
        WC()->cart->empty_cart();
    } else {
        $cart_key = sanitize_text_field(wp_unslash($_POST['cart_key'] ?? ''));
        $quantity = max(0, absint($_POST['quantity'] ?? 0));
        if ($cart_key === '' || !isset(WC()->cart->get_cart()[$cart_key])) {
            wp_send_json_error(array('message' => __('Товар не найден в корзине.', 'theobroma')), 404);
        }
        WC()->cart->set_quantity($cart_key, $quantity, true);
    }

    WC()->cart->calculate_totals();
    wp_send_json_success(array(
        'html' => theobroma_cart_modal_html(),
        'count' => WC()->cart->get_cart_contents_count(),
    ));
}
add_action('wp_ajax_theobroma_cart_update', 'theobroma_ajax_cart_update');
add_action('wp_ajax_nopriv_theobroma_cart_update', 'theobroma_ajax_cart_update');
