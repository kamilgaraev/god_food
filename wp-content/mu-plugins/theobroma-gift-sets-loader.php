<?php
/** Plugin Name: Theobroma Gift Sets DEV Loader */
defined('ABSPATH') || exit;
add_action('plugins_loaded', static function (): void {
    if (getenv('THEOBROMA_ENVIRONMENT') === 'staging') {
        $file = WP_PLUGIN_DIR . '/theobroma-gift-sets/theobroma-gift-sets.php';
        if (is_file($file)) { require_once $file; }
    }
}, 30);
