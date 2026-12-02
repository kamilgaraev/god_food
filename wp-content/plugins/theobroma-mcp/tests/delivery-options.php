<?php
declare(strict_types=1);
$GLOBALS['settings']=['cdek_enabled'=>'yes'];function get_option($k,$d=[]){return $k==='theobroma_commerce_settings'?$GLOBALS['settings']:$d;}
function get_woocommerce_currency(){return 'RUB';}function wc_get_page_permalink($k){return 'https://theobroma.one/'.$k;}function get_privacy_policy_url(){return 'https://theobroma.one/privacy';}
function wp_strip_all_tags($s){return strip_tags($s);}
class YooKassaGatewayEPL{public string$enabled='yes';public string$id='yookassa_epl';public function get_title(){return 'ЮKassa';}}
class DeliveryOptionsWoo{public $countries;function __construct(){$this->countries=new class{function get_shipping_countries(){return ['RU'=>'Россия','XX'=>'Unsupported'];}function get_allowed_countries(){return ['RU'=>'Россия'];}};}function payment_gateways(){return new class{function payment_gateways(){return ['yookassa_epl'=>new YooKassaGatewayEPL()];}};}}
function WC(){static$w;return $w??=new DeliveryOptionsWoo();}
require __DIR__.'/../src/Shop.php';$m=new ReflectionMethod(\Theobroma\Mcp\Shop::class,'deliveryOptions');$r=$m->invoke(new \Theobroma\Mcp\Shop());
$cdek=array_values(array_filter($r['providers'],fn($p)=>$p['provider']==='cdek'))[0];if($cdek['kinds']!==['pickup'])throw new RuntimeException('CDEK must advertise warehouse-to-pickup only, same as live checkout');
if(array_column($r['payment_methods'],'id')!==['yookassa_epl'])throw new RuntimeException('Hosted live gateway only');if(array_keys($r['countries'])!==['RU'])throw new RuntimeException('Allowed country intersection');if(in_array('local_pickup',array_column($r['providers'],'provider'),true))throw new RuntimeException('Do not advertise unconfigured local pickup');
$GLOBALS['settings']+=['ozon_client_id'=>'fixture-client','ozon_client_secret'=>'fixture-secret'];$o=$m->invoke(new \Theobroma\Mcp\Shop());if(!in_array('ozon',array_column($o['providers'],'provider'),true))throw new RuntimeException('Ozon enabled through actual credentials, not nonexistent enabled flag');$GLOBALS['settings']['ozon_client_id']='';define('THEOBROMA_OZON_CLIENT_ID','fixture-config-id');$o=$m->invoke(new \Theobroma\Mcp\Shop());if(!in_array('ozon',array_column($o['providers'],'provider'),true))throw new RuntimeException('Ozon honors configured client ID constant');$ozon=array_values(array_filter($o['providers'],fn($p)=>$p['provider']==='ozon'))[0];
if($ozon['kinds']!==['pickup'])throw new RuntimeException('Ozon must advertise pickup only; courier is not offered by this shop');
$schema=array_column(\Theobroma\Mcp\Shop::tools(),null,'name')['quote_checkout']['inputSchema'];
$v=new ReflectionMethod(\Theobroma\Mcp\Shop::class,'validate');
try{$v->invoke(null,['cart_id'=>str_repeat('a',32),'customer'=>['first_name'=>'A','last_name'=>'B','phone'=>'+79000000000','email'=>'a@example.invalid'],'destination'=>['country'=>'RU','city'=>'Москва'],'delivery'=>['provider'=>'ozon','kind'=>'courier'],'payment_method'=>'yookassa_epl'],$schema);throw new RuntimeException('Courier checkout must be rejected');}catch(\InvalidArgumentException $expected){}
$confirm=new ReflectionMethod(\Theobroma\Mcp\Shop::class,'confirm');
$state=['revision'=>1,'quote'=>['id'=>str_repeat('b',32),'expires'=>time()+60,'revision'=>1,'input'=>['delivery'=>['provider'=>'ozon','kind'=>'courier']]]];
try{$confirm->invokeArgs(new \Theobroma\Mcp\Shop(),[['quote_id'=>str_repeat('b',32)],&$state,'owner','key']);throw new RuntimeException('Stored courier quote must be rejected');}catch(\InvalidArgumentException $expected){}
echo "Delivery options: 9 checks passed\n";
