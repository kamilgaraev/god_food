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
$GLOBALS['settings']+=['ozon_client_id'=>'fixture-client','ozon_client_secret'=>'fixture-secret'];$o=$m->invoke(new \Theobroma\Mcp\Shop());if(!in_array('ozon',array_column($o['providers'],'provider'),true))throw new RuntimeException('Ozon enabled through actual credentials, not nonexistent enabled flag');$GLOBALS['settings']['ozon_client_id']='';define('THEOBROMA_OZON_CLIENT_ID','fixture-config-id');$o=$m->invoke(new \Theobroma\Mcp\Shop());if(!in_array('ozon',array_column($o['providers'],'provider'),true))throw new RuntimeException('Ozon honors configured client ID constant');echo "Delivery options: 6 checks passed\n";
