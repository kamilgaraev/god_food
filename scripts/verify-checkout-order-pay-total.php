<?php
declare(strict_types=1);
$GLOBALS['pay_page']=false;$GLOBALS['order_id']=610;$GLOBALS['cart_total']='CART 460.00';
function is_checkout_pay_page(){return $GLOBALS['pay_page'];}function get_query_var($name){return $GLOBALS['order_id'];}function absint($v){return abs((int)$v);}function wp_unslash($v){return stripslashes($v);}function wp_kses_post($v){return $v;}function add_action(...$a){}
function WC(){return (object)['cart'=>$GLOBALS['cart_total']===null?null:new class{function get_total(){return $GLOBALS['cart_total'];}}];}
class WC_Order{function __construct(public string$total='1111.00',public string$currency='RUB',public string$key='private-fixture-key'){}function get_total(){return$this->total;}function get_currency(){return$this->currency;}function get_order_key(){return$this->key;}}
function wc_get_order($id){return $id===610?($GLOBALS['order']??null):false;}function wc_price($n,$args=[]){return '<span data-currency="'.$args['currency'].'">'.number_format((float)$n,2,'.','').'</span>';}
$path=dirname(__DIR__).'/wp-content/themes/theobroma/inc/checkout-total.php';if(!is_file($path))throw new RuntimeException('Dedicated checkout total renderer missing');require$path;$checks=0;
function output(){ob_start();theobroma_checkout_total();return ob_get_clean();}function check($ok,$msg){++$GLOBALS['checks'];if(!$ok)throw new RuntimeException($msg);}
check(str_contains(output(),'CART 460.00'),'Ordinary checkout keeps cart total');
$GLOBALS['pay_page']=true;$GLOBALS['order']=new WC_Order();$_GET['key']='private-fixture-key';
foreach(['CART 0.00','CART 460.00',null]as$cart){$GLOBALS['cart_total']=$cart;$s=output();check(str_contains($s,'1111.00')&&!str_contains($s,'CART'),'Order-pay total must come from order, independent of cart');}
$GLOBALS['order']=new WC_Order('42.35','USD');check(str_contains(output(),'data-currency="USD"')&&str_contains(output(),'42.35'),'Order currency and amount preserved');
$_GET['key']='wrong';check(output()==='','Wrong key does not reveal order total');unset($_GET['key']);check(output()==='','Missing key does not reveal order total');$_GET['key']=['private-fixture-key'];check(output()==='','Array key rejected');$_GET['key']='private-fixture-key';$GLOBALS['order_id']=999;check(output()==='','Unknown order rejected');
$GLOBALS['pay_page']=false;$GLOBALS['cart_total']=null;check(output()==='','Ordinary checkout without cart stays empty');echo "Checkout order-pay total: $checks checks passed\n";
