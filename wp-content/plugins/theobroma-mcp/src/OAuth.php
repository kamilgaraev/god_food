<?php
declare(strict_types=1);
namespace Theobroma\Mcp;

/** A bounded, public-client authorization-code flow. No remote metadata fetching. */
final class OAuth
{
 public static function boot():void{
  add_action('rest_api_init',static function(){
   register_rest_route('theobroma-mcp/v1','/oauth/register',['methods'=>'POST','permission_callback'=>'__return_true','callback'=>[self::class,'register']]);
   register_rest_route('theobroma-mcp/v1','/oauth/revoke',['methods'=>'POST','permission_callback'=>'__return_true','callback'=>[self::class,'revoke']]);
   register_rest_route('theobroma-mcp/v1','/oauth/token',['methods'=>'POST','permission_callback'=>'__return_true','callback'=>[self::class,'token']]);
  });
  add_action('theobroma_mcp_oauth_cleanup',[self::class,'cleanup']);
  if(!wp_next_scheduled('theobroma_mcp_oauth_cleanup'))wp_schedule_event(time()+3600,'hourly','theobroma_mcp_oauth_cleanup');
  add_action('admin_post_theobroma_mcp_authorize',[self::class,'authorize']);
  add_action('admin_post_nopriv_theobroma_mcp_authorize',[self::class,'authorize']);
  add_action('parse_request',static function(){
   $path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
   if(!in_array($path,['/.well-known/oauth-authorization-server','/.well-known/oauth-protected-resource','/.well-known/oauth-protected-resource/mcp'],true))return;
   if(!Auth::enabled()){status_header(503);exit;}
   nocache_headers();header('Content-Type: application/json');
   echo wp_json_encode($path==='/.well-known/oauth-authorization-server'?self::metadata():['resource'=>self::resource(),'authorization_servers'=>[self::issuer()],'scopes_supported'=>['shop:purchase'],'bearer_methods_supported'=>['header']]);exit;
  },0);
 }
 public static function cleanup():void{
  global $wpdb;
  foreach(['theobroma_mcp_oauth_client_','theobroma_mcp_oauth_code_','theobroma_mcp_oauth_used_']as $prefix){
   $names=$wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 500",$wpdb->esc_like($prefix).'%'));
   foreach($names as$name){$v=get_option($name);$expires=is_array($v)?($v['expires']??PHP_INT_MAX):(is_numeric($v)?(int)$v:PHP_INT_MAX);if($expires<time())delete_option($name);}
  }
 }
 public static function resource():string{return set_url_scheme(home_url('/mcp'),'https');}
 private static function issuer():string{return untrailingslashit(set_url_scheme(home_url('/'),'https'));}
 private static function metadata():array{return ['issuer'=>self::issuer(),'authorization_endpoint'=>set_url_scheme(admin_url('admin-post.php?action=theobroma_mcp_authorize'),'https'),'token_endpoint'=>set_url_scheme(rest_url('theobroma-mcp/v1/oauth/token'),'https'),'revocation_endpoint'=>set_url_scheme(rest_url('theobroma-mcp/v1/oauth/revoke'),'https'),'registration_endpoint'=>set_url_scheme(rest_url('theobroma-mcp/v1/oauth/register'),'https'),'response_types_supported'=>['code'],'grant_types_supported'=>['authorization_code'],'code_challenge_methods_supported'=>['S256'],'token_endpoint_auth_methods_supported'=>['none'],'scopes_supported'=>['shop:purchase'],'authorization_response_iss_parameter_supported'=>true];}
 public static function validRedirect(string $uri):bool{
  if(!filter_var($uri,FILTER_VALIDATE_URL)||strlen($uri)>1024||preg_match('/[\x00-\x20\\\\]/',$uri))return false;
  $p=parse_url($uri);if(!is_array($p)||empty($p['host'])||isset($p['user'])||isset($p['pass'])||isset($p['fragment']))return false;
  return ($p['scheme']??'')==='https'||(($p['scheme']??'')==='http'&&in_array($p['host'],['127.0.0.1','localhost','[::1]'],true));
 }
 public static function verifyPkce(string $verifier,string $challenge):bool{
  return (bool)preg_match('/^[A-Za-z0-9._~-]{43,128}$/D',$verifier)&&hash_equals($challenge,rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='));
 }
 private static function response(array $body,int $status=200):\WP_REST_Response{return new \WP_REST_Response($body,$status,['Cache-Control'=>'no-store','Pragma'=>'no-cache']);}
 private static function error(string $code,int $status=400):\WP_REST_Response{return self::response(['error'=>$code],$status);}
 private static function rate(string $kind,int $limit):bool{
  // Proxy headers are deliberately ignored; only the trusted socket peer is used.
  return Auth::allow('oauth:'.$kind.':'.($_SERVER['REMOTE_ADDR']??''),$limit);
 }
 public static function register(\WP_REST_Request $request):\WP_REST_Response{
  if(!Auth::enabled())return self::error('temporarily_unavailable',503);
  if(!self::rate('register',10))return self::error('slow_down',429);
  $data=$request->get_json_params();if(!is_array($data))return self::error('invalid_client_metadata');
  $uris=$data['redirect_uris']??null;
  if(!is_array($uris)||!array_is_list($uris)||!$uris||count($uris)>5)return self::error('invalid_redirect_uri');
  foreach($uris as $uri)if(!is_string($uri)||!self::validRedirect($uri))return self::error('invalid_redirect_uri');
  if(($data['token_endpoint_auth_method']??'none')!=='none'||(isset($data['scope'])&&$data['scope']!=='shop:purchase'))return self::error('invalid_client_metadata');
  if(isset($data['grant_types'])&&$data['grant_types']!==['authorization_code'])return self::error('invalid_client_metadata');
  if(isset($data['response_types'])&&$data['response_types']!==['code'])return self::error('invalid_client_metadata');
  global $wpdb;
  $prefix='theobroma_mcp_oauth_client_';
  $lock='tmcp_registration_'.substr(hash('sha256',$wpdb->options),0,24);
  if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)',$lock))!==1)return self::error('temporarily_unavailable',503);
  try{
   if((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s",$wpdb->esc_like($prefix).'%'))>=200)return self::error('temporarily_unavailable',503);
  $id=bin2hex(random_bytes(24));$record=['client_id'=>$id,'client_name'=>mb_substr(sanitize_text_field((string)($data['client_name']??'AI-помощник')),0,80),'redirect_uris'=>array_values(array_unique($uris)),'created'=>time(),'expires'=>time()+30*DAY_IN_SECONDS];
  add_option($prefix.$id,$record,'',false);
  return self::response(['client_id'=>$id,'client_id_issued_at'=>time(),'client_name'=>$record['client_name'],'redirect_uris'=>$record['redirect_uris'],'token_endpoint_auth_method'=>'none','grant_types'=>['authorization_code'],'response_types'=>['code'],'scope'=>'shop:purchase'],201);
  }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}

 }
 private static function client(string $id):?array{
  if(!preg_match('/^[a-f0-9]{48}$/D',$id))return null;$r=get_option('theobroma_mcp_oauth_client_'.$id,null);
  if(!is_array($r)||($r['expires']??0)<time())return null;return $r;
 }
 public static function authorize():void{
  if(!Auth::enabled())wp_die('Подключение временно недоступно.','MCP',['response'=>503]);
  $q=[];foreach(['client_id','redirect_uri','response_type','scope','state','code_challenge','code_challenge_method','resource']as $key){$input=($_SERVER['REQUEST_METHOD']??'GET')==='POST'?$_POST:$_GET;$v=$input[$key]??'';if(!is_string($v)||strlen($v)>2048)wp_die('Некорректный запрос.','MCP',['response'=>400]);$q[$key]=wp_unslash($v);}
  $client=self::client($q['client_id']);
  if(!$client||!in_array($q['redirect_uri'],$client['redirect_uris'],true))wp_die('Неизвестный клиент или адрес возврата.','MCP',['response'=>400]);
  if($q['response_type']!=='code'||$q['scope']!=='shop:purchase'||$q['resource']!==self::resource()||$q['code_challenge_method']!=='S256'||!preg_match('/^[A-Za-z0-9_-]{43}$/D',$q['code_challenge'])||strlen($q['state'])<16)wp_die('Неподдерживаемые параметры подключения.','MCP',['response'=>400]);
  if(!is_user_logged_in()){wp_safe_redirect(set_url_scheme(wp_login_url(add_query_arg(array_merge(['action'=>'theobroma_mcp_authorize'],$q),set_url_scheme(admin_url('admin-post.php'),'https'))),'https'));exit;}
  nocache_headers();header('Referrer-Policy: no-referrer');header('X-Frame-Options: DENY');
  $redirect=parse_url($q['redirect_uri']);$origin=$redirect['scheme'].'://'.$redirect['host'].(isset($redirect['port'])?':'.$redirect['port']:'');
  header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self' ".$origin."; frame-ancestors 'none'");
  if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
   if(!wp_verify_nonce((string)($_POST['_wpnonce']??''),'theobroma_mcp_consent'))wp_die('Срок подтверждения истёк.','MCP',['response'=>403]);
   if(($_POST['decision']??'')!=='allow'){wp_redirect(add_query_arg(['error'=>'access_denied','state'=>$q['state'],'iss'=>self::issuer()],$q['redirect_uri']));exit;}
   $principal='mcp_'.substr(hash_hmac('sha256',(string)get_current_user_id().':'.$q['client_id'],wp_salt('auth')),0,48);
   $code=bin2hex(random_bytes(32));$grant=['client_id'=>$q['client_id'],'redirect_uri'=>$q['redirect_uri'],'challenge'=>$q['code_challenge'],'resource'=>$q['resource'],'principal'=>$principal,'epoch'=>Auth::epoch($principal),'expires'=>time()+300];
   add_option('theobroma_mcp_oauth_code_'.hash('sha256',$code),$grant,'',false);
   wp_redirect(add_query_arg(['code'=>$code,'state'=>$q['state'],'iss'=>self::issuer()],$q['redirect_uri']));exit;
  }
  header('Content-Type: text/html; charset=UTF-8');
  echo '<!doctype html><html lang="ru"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Подключить помощника — Theobroma</title><style>body{background:#fcf9f7;color:#241d19;font:16px/1.6 sans-serif;margin:0;padding:24px}main{max-width:560px;margin:6vh auto}h1{font:36px Georgia}button{padding:12px 24px;border:1px solid #b0903d;border-radius:24px;background:#b0903d;color:white;margin:8px 8px 0 0;cursor:pointer}button:last-child{background:transparent;color:#806321}</style><main><h1>Подключить помощника</h1><p>Приложение <strong>'.esc_html($client['client_name']).'</strong> просит доступ к покупкам Theobroma.</p><p>Оно сможет собрать собственную корзину, рассчитать доставку, подготовить заказ после вашего подтверждения и узнать его статус. Оплата — только на странице магазина. Доступа к другим заказам магазина, паролю и банковским данным нет. Повторное подключение этого же приложения сохраняет доступ к созданным через него заказам.</p><p>Разрешение действует один час. Его можно отозвать. Оплата завершается вами на странице магазина.</p><form method="post" action="'.esc_url(set_url_scheme(admin_url('admin-post.php'),'https')).'">';
  echo '<input type="hidden" name="action" value="theobroma_mcp_authorize">';foreach($q as $k=>$v)echo '<input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr($v).'">';wp_nonce_field('theobroma_mcp_consent');echo '<button name="decision" value="allow">Разрешить покупки</button><button name="decision" value="deny">Отказаться</button></form></main></html>';exit;
 }
 public static function revoke(\WP_REST_Request $request):\WP_REST_Response{
  if(!Auth::enabled())return self::error('temporarily_unavailable',503);
  if(!self::rate('revoke',30))return self::error('slow_down',429);
  $token=$request->get_param('token');if(!is_string($token)||strlen($token)>256)return self::error('invalid_request');
  $principal=Auth::authenticate('Bearer '.$token);
  if($principal!==null)Auth::revokePrincipal($principal);
  return self::response([]);
 }
 public static function token(\WP_REST_Request $request):\WP_REST_Response{
  if(!Auth::enabled())return self::error('temporarily_unavailable',503);
  if(!self::rate('token',60))return self::error('slow_down',429);
  $a=$request->get_params();foreach(['grant_type','code','client_id','redirect_uri','code_verifier','resource']as$k)if(!is_string($a[$k]??null))return self::error('invalid_request');
  if($a['grant_type']!=='authorization_code')return self::error('unsupported_grant_type');
  if(!preg_match('/^[a-f0-9]{64}$/D',$a['code']))return self::error('invalid_grant');
  $key='theobroma_mcp_oauth_code_'.hash('sha256',$a['code']);$grant=get_option($key,null);
  if(!is_array($grant)||$grant['expires']<time()||!self::client($a['client_id'])||!hash_equals($grant['client_id'],$a['client_id'])||!hash_equals($grant['redirect_uri'],$a['redirect_uri'])||!hash_equals($grant['resource'],$a['resource'])||!self::verifyPkce($a['code_verifier'],$grant['challenge']))return self::error('invalid_grant');
  // A unique insert claims the authorization code before issuing any token.
  $claim='theobroma_mcp_oauth_used_'.hash('sha256',$a['code']);if(!add_option($claim,time()+600,'',false))return self::error('invalid_grant');
  delete_option($key);
  try{$issued=Auth::issue('OAuth: '.$a['client_id'],3600,$grant['principal'],(int)($grant['epoch']??0));}catch(\Throwable $error){return self::error('temporarily_unavailable',503);}
  return self::response(['access_token'=>$issued['token'],'token_type'=>'Bearer','expires_in'=>3600,'scope'=>'shop:purchase']);
 }
}
