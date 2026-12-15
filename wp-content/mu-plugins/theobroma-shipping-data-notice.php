<?php
/** Warn editors about purchasable physical products that block delivery quotes. */
declare(strict_types=1);
if (!defined('ABSPATH')) { exit; }
function theobroma_shipping_data_notice(): void {
    if (!function_exists('wc_get_product') || !current_user_can('manage_woocommerce')
        || !in_array(get_current_screen()?->id, array('product', 'edit-product'), true)) { return; }
    $ids = get_posts(array('post_type' => array('product', 'product_variation'), 'post_status' => 'publish',
        'numberposts' => 10, 'fields' => 'ids', 'meta_query' => array('relation' => 'AND',
            array('key' => '_stock_status', 'value' => 'instock'), array('key' => '_price', 'value' => '', 'compare' => '!='),
            array('relation' => 'OR', array('key' => '_weight', 'compare' => 'NOT EXISTS'),
                array('key' => '_weight', 'value' => 0, 'compare' => '<=', 'type' => 'DECIMAL(20,6)')))));
    $links = array();
    foreach ($ids as $id) {
        $product = wc_get_product($id);
        if (!$product || $product->is_type('variable') || !$product->needs_shipping() || !$product->is_purchasable()
            || !$product->is_in_stock() || (float) $product->get_weight() > 0) { continue; }
        $edit_id = $product->get_parent_id() ?: $id;
        $links[] = '<a href="' . esc_url(get_edit_post_link($edit_id)) . '">' . esc_html($product->get_name()) . '</a>';
    }
    if (!$links) { return; }
    echo '<div class="notice notice-error"><p><strong>Не заполнен вес для доставки:</strong> ' . implode(', ', $links)
        . '. Автоматический расчёт СДЭК для этих товаров недоступен. Укажите проверенный вес в разделе «Доставка» карточки товара.</p></div>';
}
add_action('admin_notices', 'theobroma_shipping_data_notice');
