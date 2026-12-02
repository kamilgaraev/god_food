<?php
declare(strict_types=1);putenv('THEOBROMA_ENVIRONMENT=production');
function home_url($p='/'){return 'https://theobroma.one'.$p;}
$GLOBALS['releases']=0;function wc_release_stock_for_order($o){++$GLOBALS['releases'];}function wc_get_order($id){return $GLOBALS['order'];}
class WC_Order{public array$meta=['_theobroma_mcp_ready'=>'yes','_theobroma_mcp_payment_expires_at'=>1];public string$status='pending';public bool$paid=false;public string$via='theobroma-mcp';function get_meta($k,$s=true){return $this->meta[$k]??'';}function is_paid(){return $this->paid;}function has_status($s){return in_array($this->status,(array)$s,true);}function get_created_via(){return $this->via;}}
require __DIR__.'/../src/Shop.php';use Theobroma\Mcp\Shop;$o=new WC_Order();$GLOBALS['order']=$o;
if(Shop::holdMinutes(60,$o)!==60)throw new RuntimeException('Live MCP must retain ordinary Woo60min reservation');
Shop::expireOrder(1);if($GLOBALS['releases']!==0)throw new RuntimeException('Native URL expiry must not release live Woo stock earlier');
if(!Shop::cancelUnpaid(false,$o))throw new RuntimeException('Own pending MCP enters normal Woo unpaid cancellation');
$o->via='checkout';if(Shop::cancelUnpaid(false,$o))throw new RuntimeException('Ordinary checkout policy unchanged');$o->via='theobroma-mcp';$o->paid=true;if(Shop::cancelUnpaid(false,$o))throw new RuntimeException('Paid order is not opted into cancellation');$o->paid=false;$o->meta['_theobroma_mcp_ready']='';if(Shop::cancelUnpaid(false,$o))throw new RuntimeException('Incomplete MCP order not opted into cancellation');
echo "Production lifecycle: 6 checks passed\n";
