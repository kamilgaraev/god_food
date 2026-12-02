<?php
declare(strict_types=1);
namespace {
define('THEOBROMA_MCP_DEV',true);$GLOBALS['options']=['theobroma_mcp_enabled'=>true,'theobroma_mcp_guest_checkout'=>true];
function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
function update_option($k,$v,$a=false){$changed=($GLOBALS['options'][$k]??null)!==$v;$GLOBALS['options'][$k]=$v;return $changed;}
function add_option($k,$v,$x='',$a=false){if(isset($GLOBALS['options'][$k]))return false;$GLOBALS['options'][$k]=$v;return true;}
function delete_option($k){unset($GLOBALS['options'][$k]);return true;}
function wp_cache_delete($k,$g=''){return true;}
function home_url($p='/'){return 'https://theobroma.uit-dev.ru'.$p;}
function sanitize_text_field($s){return strip_tags($s);}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags|JSON_THROW_ON_ERROR);}
final class GuestTestDb{public string $options='wp_options';public array $locks=[];
function esc_like($s){return $s;}function prepare($s,...$a){return[$s,$a];}
function get_var($q){[$s,$a]=$q;if(str_contains($s,'GET_LOCK')){if(isset($this->locks[$a[0]]))return 0;$this->locks[$a[0]]=true;return 1;}if(str_contains($s,'RELEASE_LOCK')){unset($this->locks[$a[0]]);return 1;}return null;}
function query($q){[$s,$a]=$q;if(str_starts_with($s,'UPDATE')){[$k,$l]=$a;if(($GLOBALS['options'][$k]??$l)>=$l)return 0;++$GLOBALS['options'][$k];return 1;}return 0;}}
$wpdb=new GuestTestDb();
function check($ok,$msg){++$GLOBALS['checks'];if(!$ok)throw new \RuntimeException('FAIL: '.$msg);}$GLOBALS['checks']=0;
}
namespace Theobroma\Mcp {
final class Shop {public static array $carts=[];public static array $references=[];public static function publicTools(){return ['search_products','get_product'];}
public static function tools(){return array_map(static fn($n)=>['name'=>$n,'inputSchema'=>['type'=>'object','properties'=>[]],'description'=>$n],['search_products','get_product','create_cart','update_cart','get_cart','get_delivery_options','find_pickup_points','quote_checkout','confirm_checkout','get_order_status']);}
public function dispatch($name,$args,$principal){if(in_array($name,['get_delivery_options','find_pickup_points'],true))self::$references[]=$principal;if(isset($args['cart_key']))throw new \RuntimeException('Secret forwarded into Woo arguments');if(($args['fail']??false))throw new \InvalidArgumentException('Synthetic invalid cart');
if($name==='create_cart'){$id=bin2hex(random_bytes(16));self::$carts[$id]=$principal;return['cart_id'=>$id];}
if(in_array($name,['get_cart','update_cart','quote_checkout','confirm_checkout','get_order_status'],true)&&(!isset(self::$carts[$args['cart_id']??''])||self::$carts[$args['cart_id']]!==$principal))throw new \InvalidArgumentException('Cart unavailable');return ['ok'=>true];}}
}
namespace {
require __DIR__.'/../src/Auth.php';require __DIR__.'/../src/Protocol.php';
check(is_file(__DIR__.'/../src/GuestAccess.php'),'Guest shopping adapter exists');require __DIR__.'/../src/GuestAccess.php';
use Theobroma\Mcp\Auth;use Theobroma\Mcp\GuestAccess;use Theobroma\Mcp\Protocol;
$p=new Protocol();function rpc($name,$args=[],$authorization=''){global $p;$h=['content-type'=>'application/json','accept'=>'application/json, text/event-stream'];if($authorization)$h['authorization']=$authorization;$message=['jsonrpc'=>'2.0','id'=>1,'method'=>$name==='list'?'tools/list':'tools/call','params'=>$name==='list'?(object)[]:['name'=>$name,'arguments'=>(object)$args]];return json_decode(json_encode($p->handle('POST',$h,json_encode($message),'guest-test-ip')),true);}
function data($r){check($r['status']===200&&!($r['body']['result']['isError']??true),'Successful tool response');return (array)$r['body']['result']['structuredContent'];}
function denied($r,$msg){check($r['status']===200&&($r['body']['result']['isError']??false)&&!isset($r['headers']['WWW-Authenticate']),$msg);}
$r=rpc('list');$tools=$r['body']['result']['tools'];check(count($tools)===10,'All tools discoverable without OAuth');$defs=array_column($tools,null,'name');check(isset($defs['get_cart']['inputSchema']['properties']['cart_key']),'Capability is discoverable in schema');
$a=data(rpc('create_cart'));$b=data(rpc('create_cart'));check(preg_match('/^thm_[a-f0-9]{64}$/D',$a['cart_key'])===1,'Automatic secret issued');check($a['cart_key']!==$b['cart_key'],'Independent secrets');check(isset($a['cart_key_expires_at']),'Expiry explicit');
data(rpc('get_cart',['cart_id'=>$a['cart_id'],'cart_key'=>$a['cart_key']]));
denied(rpc('get_cart',['cart_id'=>$a['cart_id']]),'Missing key is tool error without OAuth');denied(rpc('get_cart',['cart_id'=>$a['cart_id'],'cart_key'=>'invalid']),'Invalid key no OAuth redirect');denied(rpc('get_cart',['cart_id'=>$a['cart_id'],'cart_key'=>$b['cart_key']]),'Foreign key cannot read cart');
$oauth=Auth::issue('Existing OAuth');denied(rpc('get_cart',['cart_id'=>$a['cart_id'],'cart_key'=>$a['cart_key']],'Bearer '.$oauth['token']),'Mixed identities rejected');
denied(rpc('create_cart',[],'Bearer '.$a['cart_key']),'Guest credential cannot create second cart');
data(rpc('get_delivery_options'));data(rpc('find_pickup_points',['provider'=>'cdek','country'=>'RU','city'=>'Москва']));check(count(array_unique(\Theobroma\Mcp\Shop::$references))===2,'Anonymous reference calls never share a global cart lock');
$count=count(Auth::tokens());denied(rpc('create_cart',['fail'=>true]),'Invalid cart rejected');check(count(Auth::tokens())===$count,'Failed bootstrap revokes credential');
$tokens=Auth::tokens();foreach($tokens as &$r)if(hash_equals($r['hash'],hash('sha256',$a['cart_key'])))$r['expires']=time()-1;unset($r);update_option(Auth::TOKENS,$tokens);denied(rpc('get_cart',['cart_id'=>$a['cart_id'],'cart_key'=>$a['cart_key']]),'Expired key rejected');

// Exercise sustained quotas separately from the per-minute burst limiter.
function clearRates(){foreach(array_keys($GLOBALS['options'])as$k)if(str_starts_with($k,'_thm_rate_'))unset($GLOBALS['options'][$k]);}
update_option(Auth::TOKENS,[]);
for($i=0;$i<10;++$i){clearRates();GuestAccess::dispatch('create_cart',[],null,'quota-peer');}
clearRates();try{GuestAccess::dispatch('create_cart',[],null,'quota-peer');check(false,'Per-peer active quota');}catch(\InvalidArgumentException $e){check(str_contains($e->getMessage(),'лимит'),'Per-peer active quota');}
check(count(Auth::tokens())===10,'Per-peer rejection does not persist extra credentials');
for($i=0;$i<90;++$i){clearRates();GuestAccess::dispatch('create_cart',[],null,'quota-other-'.$i);}
clearRates();try{GuestAccess::dispatch('create_cart',[],null,'quota-new');check(false,'Global quota');}catch(\InvalidArgumentException $e){check(str_contains($e->getMessage(),'лимит'),'Global active quota');}
check(count(Auth::tokens())===100,'Global cap enforced atomically under named lock');
update_option(Auth::TOKENS,[]);clearRates();for($i=0;$i<5;++$i)GuestAccess::dispatch('create_cart',[],null,'burst-peer');
try{GuestAccess::dispatch('create_cart',[],null,'burst-peer');check(false,'Burst quota');}catch(\InvalidArgumentException $e){check(str_contains($e->getMessage(),'минут'),'Burst quota');}
clearRates();
update_option('theobroma_mcp_guest_checkout',false);check(count(rpc('list')['body']['result']['tools'])===2,'Legacy list restored when disabled');check(rpc('create_cart')['status']===401,'Legacy OAuth requirement restored');
echo 'Guest shopping: '.$GLOBALS['checks']." checks passed.\n";
}
