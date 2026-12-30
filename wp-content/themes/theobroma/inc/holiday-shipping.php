<?php
/** Shared by normal page loads and the independently rendered AJAX cart. */
defined('ABSPATH') || exit;

function theobroma_holiday_shipping_active(?int $now = null): bool {
    $now = $now ?? time();
    return $now >= strtotime('2026-12-30 00:00:00 Europe/Moscow')
        && $now < strtotime('2027-01-11 00:00:00 Europe/Moscow');
}

function theobroma_holiday_shipping_notice(): void {
    if (!theobroma_holiday_shipping_active()) {
        return;
    }
    ?>
    <aside class="holiday-shipping-note" aria-label="График работы фабрики">
        <strong>Новогодние каникулы на фабрике</strong>
        Оформить заказ на сайте можно в любой день. С&nbsp;11&nbsp;января мы снова начнём собирать и отправлять заказы.
    </aside>
    <?php
}

add_action('woocommerce_before_checkout_form', 'theobroma_holiday_shipping_notice');
