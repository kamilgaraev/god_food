<?php
/** Controlled live preflight. Never calls process_payment or marks an order paid. CLI only. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('MCP_PRODUCTION_VERIFY')!=='1')exit(1);
require '/var/www/html/wp-load.php';
use Theobroma\Mcp\Auth;use Theobroma\Mcp\GuestAccess;use Theobroma\Mcp\Sandbox;
if(getenv('THEOBROMA_ENVIRONMENT')!=='production'||wp_parse_url(home_url(),PHP_URL_HOST)!=='theobroma.one'||!Auth::serverAllowed()||Sandbox::enabled())throw new RuntimeException('Canonical live environment required');
$path='/tmp/mcp-prod-pay-private.json';$checks=0;$keys=[];$orders=[];$run=bin2hex(random_bytes(6));$mail=0;$mutations=0;$apiReads=0;
function qa_check(bool $v,string $why):void{++$GLOBALS['checks'];if(!$v)throw new RuntimeException($why);}
function qa_cleanup(array $data):void{
 $o=wc_get_order((int)($data['order_id']??0));
 if($o){if($o->get_meta('_theobroma_mcp_verification_run',true)!==($data['run']??'')||$o->is_paid()||$o->get_transaction_id()!==''||!str_ends_with($o->get_billing_email(),'@example.invalid'))throw new RuntimeException('Refuse cleanup of non-QA/paid order');wc_release_stock_for_order($o);wp_clear_scheduled_hook('theobroma_mcp_expire_order',[(int)$o->get_id()]);$o->delete(true);}
 global$wpdb;
 foreach(($data['keys']??[])as$key){$principal=Auth::authenticate('Bearer '.$key);foreach(Auth::tokens()as$id=>$r)if(hash_equals((string)$r['hash'],hash('sha256',$key)))Auth::revoke($id);if(!$principal)continue;$owner=hash_hmac('sha256',$principal,wp_salt('auth'));foreach($wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",$wpdb->esc_like('_theobroma_mcp_cart_').'%'))as$name){$s=get_option($name);if(($s['owner']??'')===$owner)delete_option($name);}}
}
if(getenv('MCP_PRODUCTION_VERIFY_SDK_CLEANUP')==='1'){$f='/tmp/mcp-prod-sdk-private.json';$d=json_decode(file_get_contents($f),true,32,JSON_THROW_ON_ERROR);qa_cleanup(['run'=>'sdk-only','order_id'=>0,'keys'=>[$d['cart']['cart_key']]]);unlink($f);echo "Own SDK verification cart and credential removed\n";return;}
if(getenv('MCP_PRODUCTION_VERIFY_EXPIRE')==='1'){$d=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);$o=wc_get_order($d['order_id']);if(!$o||$o->is_paid()||$o->get_transaction_id()!==''||$o->get_meta('_theobroma_mcp_verification_run',true)!==$d['run'])throw new RuntimeException('Own unpaid QA order required');$o->update_meta_data('_theobroma_mcp_payment_expires_at',time()-1);$o->save_meta_data();Theobroma\Mcp\Shop::expireOrder($o->get_id());if($o->needs_payment())throw new RuntimeException('Expired native URL still payable');echo "Own QA native payment URL expired; order status unchanged\n";return;}
if(getenv('MCP_PRODUCTION_VERIFY_CLEANUP')==='1'){$d=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);qa_cleanup($d);unlink($path);echo "Own production QA order, reservations and keys removed\n";return;}
// Exercise the real enabled path privately before public activation. No setting is written by these filters.
add_filter('pre_option_theobroma_mcp_enabled','__return_true');add_filter('pre_option_theobroma_mcp_guest_checkout','__return_true');
add_filter('pre_wp_mail',static function($v)use(&$mail){++$mail;return false;},PHP_INT_MAX);
add_filter('pre_http_request',static function($pre,$args,$url)use(&$mutations,&$apiReads){$host=strtolower((string)wp_parse_url($url,PHP_URL_HOST));$path=(string)wp_parse_url($url,PHP_URL_PATH);$method=strtoupper($args['method']??'GET');
 if(str_contains($host,'yookassa')||str_contains($host,'yoomoney')||($host==='api.cdek.ru'&&preg_match('~/(orders|intakes|print)(/|$)~',$path))||(str_contains($host,'ozon')&&preg_match('~/(create|delete|cancel)(/|$)~i',$path))){++$mutations;return new WP_Error('mcp_qa_financial_mutation_blocked','QA blocked financial/shipment API');}
 if($host==='api.cdek.ru'){if(($method==='GET'&&in_array($path,['/v2/location/cities','/v2/deliverypoints'],true))||($method==='POST'&&in_array($path,['/v2/oauth/token','/v2/calculator/tarifflist','/v2/calculator/tariff'],true))){++$apiReads;return $pre;}return new WP_Error('mcp_qa_unsupported_cdek','Only read/calculation CDEK endpoints allowed');}
 if(!in_array($method,['GET','HEAD'],true)&&!preg_match('~/(token|oauth)(/|$)~i',$path))return new WP_Error('mcp_qa_other_write_blocked','QA allows no unrelated write');return $pre;},PHP_INT_MAX,3);
add_action('woocommerce_checkout_create_order',static function($o)use($run){$o->update_meta_data('_theobroma_mcp_verification_run',$run);},PHP_INT_MAX);
add_action('woocommerce_checkout_order_created',static function($o)use(&$orders){$orders[]=$o->get_id();},PHP_INT_MAX);
try{
 $a=GuestAccess::dispatch('create_cart',[],null,'production-qa-'.$run);$keys[]=$a['cart_key'];$b=GuestAccess::dispatch('create_cart',[],null,'production-qa-other-'.$run);$keys[]=$b['cart_key'];qa_check($a['cart_key']!==$b['cart_key'],'Independent guest keys');
 $shop=new Theobroma\Mcp\Shop();$found=$shop->dispatch('search_products',['limit'=>30],'anonymous');$selected=null;
 foreach($found['products']as$p){$product=wc_get_product($p['product_id']);if($product&&$product->is_type('simple')&&$product->is_purchasable()&&$product->is_in_stock()&&!$product->is_virtual()&&(float)$product->get_price()>0){$selected??=$product;if($product->managing_stock()){$selected=$product;break;}}}
 qa_check($selected instanceof WC_Product,'Live purchasable product');$stockBefore=$selected->get_stock_quantity();$owned=['cart_id'=>$a['cart_id'],'cart_key'=>$a['cart_key']];
 $cart=GuestAccess::dispatch('update_cart',$owned+['items'=>[['product_id'=>$selected->get_id(),'quantity'=>1]]],null,'production-qa-'.$run);qa_check(!isset($cart['test_mode']),'No test marker in live cart');
 try{GuestAccess::dispatch('get_cart',['cart_id'=>$a['cart_id'],'cart_key'=>$b['cart_key']],null,'production-qa-'.$run);qa_check(false,'Foreign cart accepted');}catch(InvalidArgumentException){++$checks;}
 $options=GuestAccess::dispatch('get_delivery_options',[],null,'production-qa-'.$run);qa_check(in_array('yookassa_epl',array_column($options['payment_methods'],'id'),true)&&!in_array('theobroma_mcp_test',array_column($options['payment_methods'],'id'),true),'Real YooKassa only');
 $points=GuestAccess::dispatch('find_pickup_points',['provider'=>'cdek','country'=>'RU','city'=>'Москва'],null,'production-qa-'.$run);qa_check(count($points['points'])>0&&$points['points'][0]['id']!=='MCP-DEV-PVZ','Real CDEK pickup points');$point=$points['points'][0];
 $input=$owned+['customer'=>['first_name'=>'Техническая','last_name'=>'Проверка','phone'=>'+79990000001','email'=>'mcp-verification-'.$run.'@example.invalid'],'destination'=>['country'=>'RU','city'=>'Москва','postcode'=>'101000','address'=>$point['address']],'delivery'=>['provider'=>'cdek','kind'=>'pickup','point_id'=>$point['id']],'payment_method'=>'yookassa_epl'];
 $quote=GuestAccess::dispatch('quote_checkout',$input,null,'production-qa-'.$run);qa_check(!isset($quote['test_mode'])&&!isset($quote['summary']['test_mode']),'No sandbox in live quote');qa_check((float)$quote['summary']['totals']['total']>0,'Positive canonical total');
 $confirm=$owned+['quote_id'=>$quote['quote_id'],'confirmed'=>true,'terms_accepted'=>true,'privacy_accepted'=>true];$result=GuestAccess::dispatch('confirm_checkout',$confirm,null,'production-qa-'.$run);$o=wc_get_order($result['order_id']);$orders[]=$o->get_id();
 qa_check($o->has_status('pending')&&!$o->is_paid()&&$o->get_transaction_id()==='','Pending order without payment transaction');qa_check($o->get_payment_method()==='yookassa_epl'&&$o->get_meta('_theobroma_mcp_sandbox',true)!=='yes','Live gateway on ordinary Woo order');
 qa_check((int)$o->get_meta('_theobroma_1c_revision',true)===0&&$o->get_meta('_theobroma_cdek_uuid',true)==='','No 1C export or CDEK shipment');
 $retry=GuestAccess::dispatch('confirm_checkout',$confirm,null,'production-qa-'.$run);qa_check($retry['order_id']===$result['order_id'],'Idempotent confirmation');
 global$wpdb;$seconds=(int)$wpdb->get_var($wpdb->prepare("SELECT TIMESTAMPDIFF(SECOND,NOW(),expires) FROM {$wpdb->prefix}wc_reserved_stock WHERE order_id=%d LIMIT 1",$o->get_id()));qa_check($selected->managing_stock()?abs($seconds-60*(int)get_option('woocommerce_hold_stock_minutes',60))<120:$seconds===0,'Ordinary Woo reservation window for managed/unmanaged products');
 qa_check(wp_parse_url($result['payment_url'],PHP_URL_HOST)==='theobroma.one'&&str_starts_with($result['payment_url'],'https://'),'Canonical live native payment URL');
 qa_check($mail===0&&$mutations===0,'No payment/shipment API or email attempts');qa_check(wc_get_product($selected->get_id())->get_stock_quantity()===$stockBefore,'Actual product stock unchanged');
 $data=['run'=>$run,'order_id'=>$o->get_id(),'payment_url'=>$result['payment_url'],'cart_id'=>$a['cart_id'],'cart_key'=>$a['cart_key'],'keys'=>$keys,'email'=>$input['customer']['email'],'product_id'=>$selected->get_id(),'stock_before'=>$stockBefore];
 if(getenv('MCP_PRODUCTION_VERIFY_RETAIN')==='1'){file_put_contents($path,wp_json_encode($data));chmod($path,0600);}
 echo wp_json_encode(['checks'=>$checks,'result'=>'live CDEK quote and unpaid Woo checkout passed','gateway'=>$o->get_payment_method(),'cdek_points'=>count($points['points']),'shipping_total'=>$o->get_shipping_total(),'total'=>$o->get_total(),'reservation_seconds'=>$seconds,'product_manages_stock'=>$selected->managing_stock(),'provider_read_calls'=>$apiReads,'financial_or_shipment_requests'=>$mutations,'email_attempts'=>$mail,'retained_for_native_pay_page'=>getenv('MCP_PRODUCTION_VERIFY_RETAIN')==='1'])."\n";
}finally{
 if(getenv('MCP_PRODUCTION_VERIFY_RETAIN')!=='1'||!isset($data)){foreach(array_unique($orders)as$id)qa_cleanup(['run'=>$run,'order_id'=>$id,'keys'=>[]]);qa_cleanup(['run'=>$run,'order_id'=>0,'keys'=>$keys]);}
}
