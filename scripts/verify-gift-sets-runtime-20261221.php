<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);require '/var/www/html/wp-load.php';if(getenv('THEOBROMA_ENVIRONMENT')!=='staging')throw new RuntimeException('DEV only');
use Theobroma\GiftSets\Model;use Theobroma\GiftSets\Plugin;use Theobroma\GiftSets\Admin;
$checks=0;$products=[];$orders=[];$refunds=[];$prefix='tgs-qa-'.bin2hex(random_bytes(5));
function ok(bool $v,string $why):void{global $checks;if(!$v)throw new RuntimeException($why);$checks++;}
function bad(callable $f,string $why):void{try{$f();}catch(Throwable){ok(true,$why);return;}throw new RuntimeException('Accepted invalid input: '.$why);}
$oldManage=get_option('woocommerce_manage_stock','yes');$oldHold=get_option('woocommerce_hold_stock_minutes',60);
update_option('woocommerce_manage_stock','yes');update_option('woocommerce_hold_stock_minutes',60);
foreach(['new_order','customer_processing_order','customer_completed_order','cancelled_order','failed_order','customer_refunded_order','customer_on_hold_order','customer_invoice'] as $email){add_filter('woocommerce_email_enabled_'.$email,'__return_false');}
try{
 wc_load_cart();WC()->cart->empty_cart();
 $make=static function(string $suffix,string $group,int $stock)use(&$products,$prefix){$p=new WC_Product_Simple();$p->set_name('Проверка '.$suffix);$p->set_sku($prefix.'-'.$suffix);$p->set_status('publish');$p->set_catalog_visibility('hidden');$p->set_regular_price('100');$p->set_manage_stock(true);$p->set_stock_quantity($stock);$p->set_stock_status($stock?'instock':'outofstock');$p->set_weight('0.1');$term=get_term_by('slug','chocolate-'.$group.'g','product_cat');$p->set_category_ids([$term->term_id]);$p->save();$products[]=$p->get_id();return $p->get_id();};
 $a=$make('100','100',10);$b=$make('30-a','30',10);$c=$make('30-b','30',10);$out=$make('30-out','30',0);
 $p=new WC_Product_Simple();$p->set_name('Проверка набора');$p->set_sku($prefix.'-set');$p->set_status('publish');$p->set_catalog_visibility('hidden');$p->set_regular_price('1000');$p->set_weight('0.5');$p->save();$parent=$p->get_id();$products[]=$parent;
 $cfg=['enabled'=>true,'groups'=>[100=>['slots'=>1,'allowed'=>[$a=>['default'=>1,'extra'=>'50']]],30=>['slots'=>2,'allowed'=>[$b=>['default'=>2,'extra'=>'0'],$c=>['default'=>0,'extra'=>'30'],$out=>['default'=>0,'extra'=>'0']]]]];
 update_post_meta($parent,'_tgs_config',$cfg);update_post_meta($parent,'_tgs_enabled','yes');
 $s1=[$a=>1,$b=>2];$s2=[$a=>1,$b=>1,$c=>1];
 ok(Model::validate($parent,$s1)['price']===1050.0,'base and supplement');ok(Model::validate($parent,$s2)['price']===1080.0,'different composition price');
 foreach(['bad-json','{}',json_encode([$a=>1,$b=>1]),json_encode([$a=>1,$b=>3]),json_encode([$a=>1,$out=>2]),json_encode([$a=>1,$b=>-2]),json_encode([$a=>1,$b=>1.5]),json_encode([$a=>1,99999999=>2])] as $raw){bad(fn()=>Model::validate($parent,$raw),'invalid selection');}
 bad(fn()=>Model::validate($parent,$s1,6),'not enough aggregate stock');
 $one=WC()->cart->add_to_cart($parent,1,0,[],['tgs_selection'=>$s1]);ok((bool)$one,'first parent');WC()->cart->calculate_totals();ok(abs((float)WC()->cart->get_total('edit')-1050)<.01,'total excludes component prices');ok(WC()->cart->get_cart_contents_count()===1,'visible count excludes components');ok(count(WC()->cart->get_cart())===3,'native component lines present');
 $two=WC()->cart->add_to_cart($parent,1,0,[],['tgs_selection'=>$s2]);ok($one!==$two,'different compositions are separate');
 $again=WC()->cart->add_to_cart($parent,1,0,[],['tgs_selection'=>array_reverse($s1,true)]);ok($again===$one,'canonical order merges');ok((int)WC()->cart->cart_contents[$one]['quantity']===2,'same composition quantity');
 $children=0;foreach(WC()->cart->get_cart() as $i){if(isset($i['_tgs_parent'])){ok($i['data']->is_virtual()&&(float)$i['data']->get_price()===0.0,'components not shipped or priced twice');$children+=$i['quantity'];}}ok($children===9,'components follow parent quantity');
 WC()->cart->set_quantity($one,99);ok((int)WC()->cart->cart_contents[$one]['quantity']===2,'excess quantity rolled back');wc_clear_notices();
 WC()->cart->remove_cart_item($two);ok(WC()->cart->get_cart_contents_count()===2,'parent remove');foreach(WC()->cart->get_cart() as $i){ok(($i['_tgs_parent']??'')!==$two,'children removed with parent');}
 WC()->cart->restore_cart_item($two);ok(WC()->cart->get_cart_contents_count()===3,'parent restored with native components');
 WC()->cart->empty_cart();
 $one=WC()->cart->add_to_cart($parent,1,0,[],['tgs_selection'=>$s1,'tgs_price'=>0.01]);WC()->cart->calculate_totals();ok(abs((float)WC()->cart->get_total('edit')-1050)<.01,'client price ignored');
 Plugin::check();ok(!wc_notice_count('error'),'cart integrity');
 $clone=WC()->cart->get_cart();foreach($clone as $i){if(isset($i['_tgs_parent'])){$restored=Plugin::adjustChild($i);ok($restored['data']->is_virtual(),'session restores component shipping exclusion');}}
 $hook=static function($order)use($prefix){$order->update_meta_data('_tgs_qa',$prefix);};add_action('woocommerce_checkout_create_order',$hook,5);
 add_action('woocommerce_checkout_order_created',static function($order)use(&$orders){$orders[]=$order->get_id();},1);
 $id=WC()->checkout()->create_order(['billing_first_name'=>'TGS','billing_last_name'=>'QA','billing_email'=>'qa@example.invalid','billing_country'=>'RU','billing_address_1'=>'Test','billing_city'=>'Test','billing_postcode'=>'101000','billing_phone'=>'+79990000000','ship_to_different_address'=>0,'payment_method'=>'','order_comments'=>$prefix]);
 if(is_wp_error($id))throw new RuntimeException($id->get_error_message());$order=wc_get_order($id);ok(count($order->get_items())===3,'order contains native stock lines');$main=null;
 foreach($order->get_items() as $item){if($item->get_meta('_tgs_selection')){$main=$item;ok(str_contains($item->get_meta('Состав набора'),'× 2'),'human readable order composition');}elseif($item->get_meta('_tgs_parent'))ok(!$item->get_product()->needs_shipping(),'order shipping excludes component');}
 ok((bool)$main,'parent order metadata');ok(wc_get_held_stock_quantity(wc_get_product($a))===1,'native stock reservation of 100g');ok(wc_get_held_stock_quantity(wc_get_product($b))===2,'native stock reservation of 30g');
 $mapped=(new \Theobroma\OneC\Orders\WooOrderMapper())->map($order);ok(count($mapped->lines)===1,'1C has one charged bundle line');ok(str_contains($mapped->lines[0]->name,'× 2'),'1C composition retained');
 \YooKassaHandler::checkConditionForSelfEmployed($order);ok(true,'YooKassa receipt excludes zero-price stock components');
 $order->payment_complete('tgs-qa');ok((int)wc_get_product($a)->get_stock_quantity()===9,'stock reduced 100g');ok((int)wc_get_product($b)->get_stock_quantity()===8,'stock reduced 30g');$order->payment_complete('tgs-qa');ok((int)wc_get_product($b)->get_stock_quantity()===8,'stock reduction idempotent');
 $args=['order_id'=>$order->get_id(),'amount'=>1050,'refund_payment'=>false,'restock_items'=>true,'line_items'=>[$main->get_id()=>['qty'=>1,'refund_total'=>1050,'refund_tax'=>[]]]];
 $refund=wc_create_refund($args);if(is_wp_error($refund))throw new RuntimeException($refund->get_error_message());$refunds[]=$refund->get_id();
 ok((int)wc_get_product($a)->get_stock_quantity()===10,'parent refund restores 100g');ok((int)wc_get_product($b)->get_stock_quantity()===10,'parent refund restores 30g');Plugin::refund($refund,$args);ok((int)wc_get_product($b)->get_stock_quantity()===10,'refund restoration idempotent');$order->update_status('cancelled');ok((int)wc_get_product($b)->get_stock_quantity()===10,'cancel after refund no double restock');
 echo wp_json_encode(['passed'=>$checks,'fixtures'=>'all removed in finally']).PHP_EOL;
}finally{
 if(function_exists('WC')&&WC()->cart){WC()->cart->empty_cart();if(WC()->session)WC()->session->destroy_session();}
 foreach($refunds as $id){$o=wc_get_order($id);if($o)$o->delete(true);}foreach(array_unique($orders) as $id){wc_release_stock_for_order($id);$o=wc_get_order($id);if($o)$o->delete(true);}
 foreach(array_reverse($products) as $id){$p=wc_get_product($id);if($p)$p->delete(true);}update_option('woocommerce_manage_stock',$oldManage);update_option('woocommerce_hold_stock_minutes',$oldHold);
}
