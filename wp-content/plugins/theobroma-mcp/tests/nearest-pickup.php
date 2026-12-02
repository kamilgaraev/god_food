<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Shop.php';
$schema=array_column(\Theobroma\Mcp\Shop::tools(),null,'name')['find_pickup_points']['inputSchema'];
$v=new ReflectionMethod(\Theobroma\Mcp\Shop::class,'validate');
$args=['country'=>'RU','city'=>'Москва','address'=>'Ломоносовский проспект, 7к2','limit'=>2];
$v->invoke(null,$args,$schema); // Address search must work across both providers without a provider parameter.
require_once __DIR__.'/../src/PickupSearch.php';
use Theobroma\Mcp\PickupSearch;
$n=0;
function check($ok,$msg){global $n;++$n;if(!$ok)throw new RuntimeException($msg);}
function reject(callable $fn){try{$fn();}catch(InvalidArgumentException){return;}throw new RuntimeException('Expected address rejection');}
$origin=fn($a)=>['latitude'=>55.0,'longitude'=>37.0,'address'=>'Ломоносовский проспект, 7к2'];
$load=function($provider,$viewport){
 check($viewport['left_bottom_lat']<55 && $viewport['right_top_lat']>55,'Viewport surrounds home');
 return $provider==='cdek' ? [['id'=>'far','latitude'=>55.03,'longitude'=>37.0],['id'=>'bad','latitude'=>null,'longitude'=>null],['id'=>'cdek-near','latitude'=>55.002,'longitude'=>37.0]] : [['id'=>'ozon-near','latitude'=>55.001,'longitude'=>37.0],['id'=>'invalid','latitude'=>1000,'longitude'=>37.0]];
};
$r=PickupSearch::find($args,['cdek','ozon'],$origin,$load);
check(($r['nearest_by_provider']['cdek']['id']??'')==='cdek-near' && ($r['nearest_by_provider']['ozon']['id']??'')==='ozon-near','Nearest option for each provider remains visible');
check(array_column($r['points'],'id')===['ozon-near','cdek-near'],'Merge and sort providers before limit, exclude missing/invalid coordinates');
check($r['points'][0]['distance_m']>=110 && $r['points'][0]['distance_m']<=112,'Distance in meters independently known from latitude delta');
check($r['points'][0]['provider']==='ozon' && $r['distance_type']==='straight_line','Provider and distance meaning explicit');
check($r['next_offset']===2,'Pagination after global ranking');
$r=PickupSearch::find($args+['offset'=>2],['cdek','ozon'],$origin,$load);
check(array_column($r['points'],'id')===['far'],'Second page is next nearest');
$r=PickupSearch::find($args+['provider'=>'cdek'],['cdek','ozon'],$origin,$load);
check(array_column($r['points'],'id')===['cdek-near','far'],'Explicit provider filter respected');
$r=PickupSearch::find($args,['cdek','ozon'],$origin,fn($p,$v)=>$p==='ozon'?throw new RuntimeException('private upstream details'):[['id'=>'ok','latitude'=>55.001,'longitude'=>37.0]]);
check(count($r['points'])===1 && isset($r['provider_errors']['ozon']),'One provider failure preserves other provider');
check(!str_contains(json_encode($r),'private upstream'),'No internal error disclosure');
reject(fn()=>PickupSearch::find($args,[],$origin,$load));++$n;
reject(fn()=>PickupSearch::find($args,['cdek'],fn($a)=>['latitude'=>null,'longitude'=>37],$load));++$n;
check(PickupSearch::selectAddress($args,[['city'=>'Москва','address'=>'Ломоносовский проспект, 7к2','house'=>'7к2','latitude'=>55,'longitude'=>37]])['latitude']===55.0,'Exact house selected');
reject(fn()=>PickupSearch::selectAddress($args,[['city'=>'Москва','address'=>'Ломоносовский проспект','house'=>'','latitude'=>55,'longitude'=>37]]));++$n;
reject(fn()=>PickupSearch::selectAddress($args,[['city'=>'Москва','address'=>'Ломоносовский проспект, 9','house'=>'9','latitude'=>55,'longitude'=>37]]));++$n;
reject(fn()=>PickupSearch::selectAddress($args,[['city'=>'Другой город','address'=>'Ломоносовский проспект, 7к2','house'=>'7к2','latitude'=>55,'longitude'=>37]]));++$n;
reject(fn()=>PickupSearch::selectAddress($args,[['city'=>'Москва','address'=>'Ломоносовский проспект, 7к2','house'=>'7к2','latitude'=>55,'longitude'=>37],['city'=>'Москва','address'=>'Ломоносовский проспект, 7к2','house'=>'7к2','latitude'=>56,'longitude'=>37]]));++$n;
reject(fn()=>PickupSearch::selectAddress(['city'=>'Москва','address'=>'Ленина, 7А'],[['city'=>'Москва','address'=>'Другая улица, 7Б','house'=>'7Б','latitude'=>55,'longitude'=>37]]));++$n;
reject(fn()=>PickupSearch::selectAddress(['city'=>'Москва','address'=>'Ленина, 7А'],[['city'=>'Москва','address'=>'Ленина, 7Б','house'=>'7Б','latitude'=>55,'longitude'=>37]]));++$n;
$a=PickupSearch::selectAddress($args,[['city'=>'Москва','address'=>'Ломоносовский проспект, 7к2','house'=>'7к2','latitude'=>55,'longitude'=>37],['city'=>'Москва','address'=>'Ломоносовский проспект, 7 корпус 2','house'=>'7 корпус 2','latitude'=>55.0001,'longitude'=>37]]);
check($a['latitude']===55.0,'Multiple entrances of same exact building do not cause false ambiguity');
$complete=PickupSearch::find($args,['cdek','ozon'],$origin,$load);
check(isset($complete['limited_providers']) && in_array('ozon',$complete['limited_providers'],true),'Ozon conservatively marked potentially incomplete even below100 normalized points');
$calls=[];
$r=PickupSearch::find($args,['ozon'],$origin,function($provider,$viewport)use(&$calls){
 $span=$viewport['right_top_lat']-$viewport['left_bottom_lat'];$calls[]=$span;
 return $span<0.02?[['id'=>'local','latitude'=>55.001,'longitude'=>37.0],['id'=>'local2','latitude'=>55.002,'longitude'=>37.0],['id'=>'local3','latitude'=>55.003,'longitude'=>37.0]]:[['id'=>'capped-far','latitude'=>55.03,'longitude'=>37.0]];
});
check(array_column($r['points'],'id')===['local','local2'] && count($calls)===1,'Ozon queries small local viewport before a large capped area');
$calls=0;
$r=PickupSearch::find($args,['ozon'],$origin,function($provider,$viewport)use(&$calls){
 ++$calls;$list=[['id'=>'one','latitude'=>55.001,'longitude'=>37.0],['id'=>'two','latitude'=>55.002,'longitude'=>37.0]];
 if($viewport['right_top_lat']-$viewport['left_bottom_lat']>0.02)$list[]=['id'=>'three','latitude'=>55.008,'longitude'=>37.0];
 return $list;
});
check($r['next_offset']===2 && $calls===2,'Exact full first page expands to discover next Ozon page');
echo "Nearest pickup: $n checks passed\n";
