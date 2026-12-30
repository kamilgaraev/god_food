<?php
require_once __DIR__ . '/inc/holiday-shipping.php';
$holiday_shipping = theobroma_holiday_shipping_active();
$show_holiday_banner = $holiday_shipping && !is_page('Доставка и оплата')
    && !(function_exists('is_checkout') && is_checkout());
if ($holiday_shipping) {
    wp_enqueue_style('theobroma-holiday-shipping', get_stylesheet_directory_uri() . '/assets/css/holiday-shipping.css', array(), (string) filemtime(__DIR__ . '/assets/css/holiday-shipping.css'));
}
?>
<!doctype html>
<html lang="ru-RU">
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class(is_page('Корпоративные подарки') ? 'corporate-no-shipping' : ''); ?>>
<?php wp_body_open(); ?>
<a class="skip-link" href="#theobroma-main">Перейти к основному содержимому</a>
<?php
$shop_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/#catalog');
$account_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : wp_login_url();
$cart_url = function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/');
$cart_count = function_exists('WC') && WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
?>
<header class="site-header<?php echo $show_holiday_banner ? ' has-holiday-banner' : ''; ?>">
    <?php if (!is_page('Корпоративные подарки')) : ?>
    <a class="shipping" href="<?php echo esc_url(theobroma_page_url('Доставка и оплата')); ?>">
        <img src="<?php echo esc_url(get_stylesheet_directory_uri() . '/assets/images/truck-original.webp'); ?>" width="18" height="18" decoding="async" alt="">
        <span><?php echo esc_html(theobroma_content('shipping_text')); ?></span>
    </a>
    <?php endif; ?>
    <nav class="nav" aria-label="Основная навигация">
        <div class="nav-links nav-links-study">
            <a href="<?php echo esc_url($shop_url); ?>">Каталог</a>
            <a href="<?php echo esc_url(theobroma_page_url('Рецепты')); ?>">Рецепты</a>
            <a class="header-where" href="<?php echo esc_url(theobroma_page_url('Где купить')); ?>">Где купить</a>
            <a href="<?php echo esc_url(theobroma_page_url('Сотрудничество')); ?>">Сотрудничество</a>
        </div>
        <a class="brand" href="<?php echo esc_url(home_url('/')); ?>" aria-label="Theobroma — Пища Богов, на главную">
            <img src="<?php echo esc_url(get_stylesheet_directory_uri() . '/assets/images/logo.svg'); ?>" width="252" height="106" decoding="async" fetchpriority="high" alt="Theobroma — Пища Богов">
        </a>
        <div class="nav-links nav-links-transactional floating-actions">
            <a class="header-icon header-account header-wishlist header-with-label" href="#wishlist" data-wishlist-open aria-label="Избранное" title="Избранное">
                <span class="header-action-label">Избранное</span>
                <span class="header-action-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8Z"/></svg></span>
            </a>
            <a class="header-icon header-cart header-with-label" href="<?php echo esc_url($cart_url); ?>" data-commerce-cart-open aria-label="Корзина, товаров: <?php echo esc_attr((string) $cart_count); ?>">
                <span class="header-action-label">Корзина</span>
                <span class="header-action-icon"><img src="<?php echo esc_url(get_stylesheet_directory_uri() . '/assets/images/cart.svg'); ?>" alt=""></span>
                <span class="cart-count" aria-hidden="true"><?php echo esc_html((string) $cart_count); ?></span>
            </a>
            <a class="header-icon header-account header-with-label" href="<?php echo esc_url($account_url); ?>"<?php echo !is_user_logged_in() ? ' data-account-trigger' : ''; ?> aria-label="Личный кабинет">
                <span class="header-action-label">Личный кабинет</span>
                <span class="header-action-icon"><img src="<?php echo esc_url(get_stylesheet_directory_uri() . '/assets/images/user.webp'); ?>" decoding="async" alt=""></span>
            </a>
        </div>
        <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="mobile-menu" aria-label="Открыть меню"><span></span><span></span><span></span></button>
    </nav>
    <?php if ($show_holiday_banner) : ?>
        <aside class="holiday-shipping-banner" aria-label="График работы фабрики">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true">
                <rect x="3" y="5" width="18" height="16" rx="3"/>
                <path d="M7 3v4m10-4v4M3 10h18m-13 5 2-1v4m3-3 2-1v4"/>
            </svg>
            <div>Заказать шоколад можно и в праздники. <strong>Сборку и отправку возобновим <time datetime="2027-01-11">11&nbsp;января</time>.</strong></div>
        </aside>
    <?php endif; ?>
</header>
<div class="mobile-menu" id="mobile-menu" aria-hidden="true">
    <button class="mobile-menu-close" type="button" aria-label="Закрыть меню"></button>
    <a class="mobile-menu-brand" href="<?php echo esc_url(home_url('/')); ?>" aria-label="Theobroma — Пища Богов, на главную">
        <img src="<?php echo esc_url(get_stylesheet_directory_uri() . '/assets/images/logo.svg'); ?>" width="252" height="106" decoding="async" alt="Theobroma — Пища Богов">
    </a>
    <nav aria-label="Мобильная навигация">
        <p class="mobile-menu-label">О продукте</p>
        <ul>
            <li><a href="<?php echo esc_url($shop_url); ?>">Каталог</a></li>
            <li><a href="<?php echo esc_url(theobroma_page_url('Рецепты')); ?>">Рецепты</a></li>
            <li><a href="<?php echo esc_url(theobroma_page_url('Сотрудничество')); ?>">Сотрудничество</a></li>
            <li><a href="<?php echo esc_url(theobroma_page_url('Медиа')); ?>">Медиа о нас</a></li>
        </ul>
        <p class="mobile-menu-label">Покупателям</p>
        <ul>
            <li><a href="<?php echo esc_url(theobroma_page_url('Где купить')); ?>">Где купить</a></li>
            <li><a href="<?php echo esc_url($account_url); ?>"<?php echo !is_user_logged_in() ? ' data-account-trigger' : ''; ?>>Личный кабинет</a></li>
            <li><a href="<?php echo esc_url(theobroma_page_url('Доставка и оплата')); ?>">Доставка и оплата</a></li>
            <li><a href="<?php echo esc_url(home_url('/#contacts')); ?>">Контакты</a></li>
        </ul>
    </nav>
</div>
<?php if (!is_front_page()) : ?><span class="skip-target" id="theobroma-main" tabindex="-1"></span><?php endif; ?>
