<?php
declare(strict_types=1);
require '/var/www/html/wp-load.php';
if (PHP_SAPI!=='cli') { exit(1); }
$dev=wp_parse_url(home_url(),PHP_URL_HOST)==='theobroma.uit-dev.ru';
if($dev){
 // Test-only fixture for a public museum address. Does not change staging network policy.
 add_filter('pre_http_request',static function($pre,$args,$url){
  $p=parse_url($url);parse_str($p['query']??'',$q);
  if(($p['host']??'')==='photon.komoot.io'&&($p['path']??'')==='/api/'&&($q['q']??'')==='Москва Красная площадь 1'){
   return ['headers'=>[],'response'=>['code'=>200],'body'=>json_encode(['features'=>[['properties'=>['street'=>'Красная площадь','housenumber'=>'1','city'=>'Москва','country'=>'Россия','countrycode'=>'RU'],'geometry'=>['coordinates'=>[37.6178815,55.755323]]]]]),'cookies'=>[]];
  }
  return $pre;
 },PHP_INT_MAX,3);
}
$shop=new Theobroma\Mcp\Shop();
$principal='mcp_reference_'.bin2hex(random_bytes(16));
$options=$shop->dispatch('get_delivery_options',[],$principal);
foreach($options['providers']as$p)if(in_array('courier',$p['kinds'],true))throw new RuntimeException('Courier still advertised');
$legacy=$shop->dispatch('find_pickup_points',['country'=>'RU','city'=>'Москва','provider'=>'cdek'],$principal);
if(!array_key_exists('total',$legacy))throw new RuntimeException('Legacy total missing');
$r=$shop->dispatch('find_pickup_points',['country'=>'RU','city'=>'Москва','address'=>'Красная площадь, 1','limit'=>5],$principal);
if(!$r['points'])throw new RuntimeException('No nearby pickup points');
$previous=-1;
foreach($r['points']as$p){if($p['distance_m']<$previous)throw new RuntimeException('Wrong distance order');$previous=$p['distance_m'];}
echo wp_json_encode(['environment'=>$dev?'DEV':'PROD','delivery_options'=>$options['providers'],'legacy_total'=>$legacy['total'],'nearest'=>$r],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
