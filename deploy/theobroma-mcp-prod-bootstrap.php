<?php
/** Explicit production enablement. Install only into the production mu-plugins directory. */
if (!defined('ABSPATH')) exit;
if (getenv('THEOBROMA_ENVIRONMENT')==='production' && parse_url((string)get_option('home'),PHP_URL_HOST)==='theobroma.one' && !defined('THEOBROMA_MCP_LIVE')) define('THEOBROMA_MCP_LIVE',true);
