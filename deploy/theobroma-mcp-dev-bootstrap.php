<?php
/** Install into mu-plugins on DEV only. A second hostname gate prevents accidental prod enablement. */
if (!defined('ABSPATH')) exit;
if (parse_url((string)get_option('home'),PHP_URL_HOST)==='theobroma.uit-dev.ru' && !defined('THEOBROMA_MCP_DEV')) define('THEOBROMA_MCP_DEV',true);
