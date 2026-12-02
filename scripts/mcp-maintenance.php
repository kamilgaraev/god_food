<?php
declare(strict_types=1);
require '/var/www/html/wp-load.php';
if (!class_exists('Theobroma\\Mcp\\Auth')) { echo "MCP is not installed; no maintenance required\n"; return; }
if (!\Theobroma\Mcp\Auth::serverAllowed()) throw new RuntimeException('MCP maintenance is not permitted in this environment');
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
