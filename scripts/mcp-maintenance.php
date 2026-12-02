<?php
declare(strict_types=1);
require '/var/www/html/wp-load.php';
if (!defined('THEOBROMA_MCP_DEV') || THEOBROMA_MCP_DEV!==true || getenv('THEOBROMA_ENVIRONMENT')!=='staging' || wp_parse_url(home_url(),PHP_URL_HOST)!=='theobroma.uit-dev.ru') throw new RuntimeException('DEV maintenance only');
\Theobroma\Mcp\OAuth::cleanup();
\Theobroma\Mcp\Shop::cleanup();
// Only execute this plugin's due reservation releases. Do not start staging's general cron/queue.
foreach(_get_cron_array() as $timestamp=>$hooks){
 if((int)$timestamp>time())continue;
 foreach(($hooks['theobroma_mcp_expire_order']??[])as $event){
  $args=$event['args']??[];if(count($args)!==1)continue;
  \Theobroma\Mcp\Shop::expireOrder((int)$args[0]);
  wp_unschedule_event((int)$timestamp,'theobroma_mcp_expire_order',$args);
 }
}
echo "MCP maintenance completed\n";
