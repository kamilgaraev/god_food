<?php
/**
 * Plugin Name: Theobroma Gift Sets
 * Description: Настраиваемый состав подарочных наборов. Предварительная версия для DEV.
 * Version: 0.1.0
 */
declare(strict_types=1);
defined('ABSPATH') || exit;
if (getenv('THEOBROMA_ENVIRONMENT') !== 'staging') { return; }
require_once __DIR__ . '/src/Model.php';
require_once __DIR__ . '/src/Plugin.php';
require_once __DIR__ . '/src/Admin.php';
if (class_exists('WooCommerce')) { \Theobroma\GiftSets\Plugin::boot(__FILE__); }
