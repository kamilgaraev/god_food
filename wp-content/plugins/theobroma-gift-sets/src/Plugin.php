<?php
declare(strict_types=1);
namespace Theobroma\GiftSets;
final class Plugin {
    private static bool $busy=false;
    private static bool $adding=false;
    public static function boot(string $file): void {
        add_action('wp_enqueue_scripts',static function()use($file){
            wp_enqueue_style('theobroma-gift-sets',plugins_url('assets/gift-sets.css',$file),[],(string)filemtime(dirname($file).'/assets/gift-sets.css'));
            wp_enqueue_script('theobroma-gift-sets',plugins_url('assets/gift-sets.js',$file),[],(string)filemtime(dirname($file).'/assets/gift-sets.js'),true);
            $products=get_posts(['post_type'=>'product','post_status'=>'publish','numberposts'=>-1,'fields'=>'ids','meta_key'=>'_tgs_enabled','meta_value'=>'yes']);$map=[];
            foreach($products as $id){$p=wc_get_product($id);if($p&&Model::config((int)$id))$map[$p->get_sku()]=$p->get_id();}
            wp_localize_script('theobroma-gift-sets','theobromaGiftSets',['url'=>admin_url('admin-ajax.php'),'products'=>$map]);
        },120);
        foreach(['wp_ajax_tgs_config','wp_ajax_nopriv_tgs_config'] as $h){add_action($h,[self::class,'endpoint']);}
        foreach(['wp_ajax_tgs_add','wp_ajax_nopriv_tgs_add'] as $h){add_action($h,[self::class,'addEndpoint']);}
        add_filter('woocommerce_add_cart_item_data',[self::class,'addData'],20,4);
        add_filter('woocommerce_add_cart_item',[self::class,'adjustChild'],20,1);
        add_filter('woocommerce_get_cart_item_from_session',static fn($item)=>self::adjustChild($item),20,1);
        add_action('woocommerce_add_to_cart',[self::class,'added'],20,6);
        add_action('woocommerce_after_cart_item_quantity_update',[self::class,'quantity'],20,4);
        add_action('woocommerce_cart_item_removed',[self::class,'removed'],20,2);
        add_action('woocommerce_cart_item_restored',static function($key,$cart){if(isset($cart->cart_contents[$key]['tgs_selection']))self::sync($key,$cart);},20,2);
        add_action('woocommerce_before_calculate_totals',[self::class,'prices'],30);
        add_action('woocommerce_check_cart_items',[self::class,'check']);
        add_filter('woocommerce_cart_item_visible',static fn($v,$i)=>isset($i['_tgs_parent'])?false:$v,20,2);
        add_filter('woocommerce_checkout_cart_item_visible',static fn($v,$i)=>isset($i['_tgs_parent'])?false:$v,20,2);
        add_filter('woocommerce_cart_contents_count',static function($count){if(WC()->cart){foreach(WC()->cart->get_cart() as $i){if(isset($i['_tgs_parent']))$count-=$i['quantity'];}}return max(0,$count);});
        add_filter('woocommerce_get_item_data',static function($data,$item){if(isset($item['tgs_selection']))$data[]=['key'=>'Состав набора','value'=>Model::summary($item['tgs_selection'])];return $data;},20,2);
        add_action('woocommerce_checkout_create_order_line_item',static function($item,$key,$values){
            if(isset($values['_tgs_parent'])){$item->add_meta_data('_tgs_parent',$values['_tgs_parent']);}
            elseif(isset($values['tgs_selection'])){$item->add_meta_data('_tgs_cart_key',$key);$item->add_meta_data('_tgs_selection',$values['tgs_selection']);$item->add_meta_data('Состав набора',Model::summary($values['tgs_selection']));}
        },20,3);
        add_filter('woocommerce_order_item_visible',static fn($v,$i)=>$i->get_meta('_tgs_parent')?false:$v,20,2);
        add_filter('woocommerce_order_item_product',static function($p,$item){if($p&&$item->get_meta('_tgs_parent')){$p=clone $p;$p->set_virtual(true);}return $p;},20,2);
        add_filter('woocommerce_loop_add_to_cart_link',static function($html,$p){if(!Model::config($p->get_id()))return $html;return '<a class="home-product-card__button" data-tgs-open="'.(int)$p->get_id().'" href="'.esc_url($p->get_permalink()).'">В корзину</a>';},30,2);
        foreach(['wp_ajax_theobroma_cart_update','wp_ajax_nopriv_theobroma_cart_update'] as $h){add_action($h,[self::class,'guardUpdate'],5);}
        // YooKassa's receipt readers reject zero-price components. Keep stock/accounting
        // access unchanged: only these two payment receipt readers see the charged parent.
        add_filter('woocommerce_order_get_items',static function($items){
            $hasComponents=false;foreach($items as $item){if($item->get_meta('_tgs_parent')){$hasComponents=true;break;}}
            if(!$hasComponents)return $items;
            foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,12) as $frame){
                if(($frame['class']??'')==='YooKassaHandler'&&in_array($frame['function']??'',['setReceiptIfNeeded','checkConditionForSelfEmployed'],true)){
                    return array_filter($items,static fn($item)=>!$item->get_meta('_tgs_parent'));
                }
            }return $items;
        },30);
        add_action('woocommerce_create_refund',[self::class,'refund'],30,2);
        Admin::boot();
    }
    public static function endpoint(): void {
        $id=absint($_GET['product_id']??0);$p=wc_get_product($id);$c=Model::config($id);
        if(!$p||$p->get_status()!=='publish'||!$c){wp_send_json_error(['message'=>'Набор не найден.'],404);}
        $groups=[];foreach($c['groups'] as $g=>$group){if(!(int)$group['slots'])continue;$options=[];
            foreach($group['allowed'] as $pid=>$a){$part=wc_get_product((int)$pid);if(!$part||$part->get_status()!=='publish')continue;
                $available=$part->is_in_stock()&&$part->is_purchasable();$max=$part->managing_stock()?max(0,(int)$part->get_stock_quantity()):(int)$group['slots'];
                $options[]=['id'=>(int)$pid,'title'=>$part->get_name(),'description'=>Model::description($part),'image'=>wp_get_attachment_image_url($part->get_image_id(),'woocommerce_thumbnail')?:wc_placeholder_img_src(),'available'=>$available&&$max>0,'max'=>$max,'managed'=>$part->managing_stock(),'extra'=>(float)($a['extra']??0)];
            }$groups[]=['grams'=>(string)$g,'slots'=>(int)$group['slots'],'options'=>$options];
        }
        wp_send_json_success(['id'=>$id,'name'=>$p->get_name(),'image'=>wp_get_attachment_image_url($p->get_image_id(),'large')?:wc_placeholder_img_src(),'nonce'=>wp_create_nonce('tgs_cart'),'groups'=>$groups,'defaults'=>Model::defaults($c),'price'=>$p->get_price('edit')===''?null:(float)$p->get_price('edit'),'currency'=>get_woocommerce_currency(),'inStock'=>$p->is_in_stock()]);
    }
    public static function addEndpoint(): void {
        check_ajax_referer('tgs_cart','nonce');
        if(!WC()->cart)wc_load_cart();
        $notices=wc_get_notices();$status=200;$result=[];
        try{
            $rawQuantity=$_POST['quantity']??'1';
            if(!is_scalar($rawQuantity)||!preg_match('/^[1-9][0-9]{0,2}$/D',(string)$rawQuantity))throw new \Exception('Укажите целое количество наборов от 1 до 999.');
            $rawId=$_POST['product_id']??'';
            if(!is_scalar($rawId)||!ctype_digit((string)$rawId))throw new \Exception('Набор не найден.');
            $id=(int)$rawId;$qty=(int)$rawQuantity;
            $raw=$_POST['tgs_selection']??null;
            if(!is_string($raw))throw new \Exception('Выберите состав набора.');
            $valid=Model::validate($id,wp_unslash($raw),$qty);
            $key=WC()->cart->add_to_cart($id,$qty,0,[],['tgs_selection'=>$valid['selection']]);
            if(!$key){$errors=wc_get_notices('error');throw new \Exception($errors?wp_strip_all_tags((string)end($errors)['notice']):'Не удалось добавить набор. Проверьте наличие.');}
            WC()->cart->calculate_totals();
            WC()->session->set_customer_session_cookie(true);
            WC()->session->save_data();
            $result=['key'=>$key,'count'=>WC()->cart->get_cart_contents_count(),'total'=>WC()->cart->get_total('edit')];
        }catch(\Throwable $e){$status=422;$result=['message'=>wp_strip_all_tags($e->getMessage())];}
        wc_set_notices($notices);
        if($status!==200)wp_send_json_error($result,$status);
        wp_send_json_success($result);
    }
    public static function addData(array $data,int $id,int $variation=0,mixed $quantity=1): array {
        if(isset($data['_tgs_parent'])){if(!self::$adding){throw new \Exception('Нельзя отдельно добавить компонент набора.');}return $data;}
        if(!Model::config($id))return $data;
        $raw=$data['tgs_selection']??(isset($_REQUEST['tgs_selection'])?wp_unslash($_REQUEST['tgs_selection']):null);
        if(!is_numeric($quantity)||(float)$quantity!==(float)(int)$quantity)throw new \Exception('Количество наборов должно быть целым.');
        $valid=Model::validate($id,$raw,(int)$quantity);$data['tgs_selection']=$valid['selection'];return $data;
    }
    public static function adjustChild(array $item): array {
        if(isset($item['_tgs_parent'])&&isset($item['data'])){$item['data']=clone $item['data'];$item['data']->set_price(0);$item['data']->set_virtual(true);}return $item;
    }
    public static function added($key,$id,$qty,$variation,$attributes,$data): void {
        if(isset($data['tgs_selection'])&&!self::$busy){try{self::sync($key,WC()->cart);}catch(\Throwable $e){WC()->cart->remove_cart_item($key);throw $e;}}
    }
    private static function sync(string $key,$cart): void {
        if(self::$busy||!isset($cart->cart_contents[$key]['tgs_selection']))return;
        self::$busy=true;
        try{$parent=$cart->cart_contents[$key];$selection=$parent['tgs_selection'];$children=[];
            foreach($cart->cart_contents as $k=>$i){if(($i['_tgs_parent']??'')===$key)$children[(int)$i['product_id']]=$k;}
            foreach($selection as $id=>$per){$qty=$per*$parent['quantity'];if(isset($children[$id])){$cart->set_quantity($children[$id],$qty,false);unset($children[$id]);}
                else{self::$adding=true;try{$child=$cart->add_to_cart((int)$id,$qty,0,[],['_tgs_parent'=>$key]);}finally{self::$adding=false;}if(!$child)throw new \Exception('Не удалось добавить выбранный шоколад. Проверьте наличие.');}}
            foreach($children as $k)$cart->remove_cart_item($k);
        }finally{self::$busy=false;}
    }
    public static function quantity($key,$qty,$old,$cart): void {
        if(self::$busy||!isset($cart->cart_contents[$key]['tgs_selection']))return;
        try{Model::validate((int)$cart->cart_contents[$key]['product_id'],$cart->cart_contents[$key]['tgs_selection'],(int)$qty,$key);self::sync($key,$cart);}
        catch(\Throwable $e){self::$busy=true;try{$cart->set_quantity($key,$old,false);}finally{self::$busy=false;}wc_add_notice($e->getMessage(),'error');}
    }
    public static function removed($key,$cart): void {
        if(self::$busy)return;$i=$cart->removed_cart_contents[$key]??[];
        if(!isset($i['_tgs_parent'])&&!isset($i['tgs_selection']))return;$parent=$i['_tgs_parent']??$key;
        self::$busy=true;try{foreach($cart->cart_contents as $k=>$v){if(($v['_tgs_parent']??'')===$parent)$cart->remove_cart_item($k);}if($parent!==$key)$cart->remove_cart_item($parent);}finally{self::$busy=false;}
    }
    public static function prices($cart): void {
        foreach($cart->cart_contents as $key=>&$i){
            if(isset($i['_tgs_parent'])){$i=self::adjustChild($i);continue;}
            if(isset($i['tgs_selection'])){try{$v=Model::validate((int)$i['product_id'],$i['tgs_selection'],(int)$i['quantity'],$key);$i['data']=clone $i['data'];$i['data']->set_price($v['price']);}catch(\Throwable){/* Checkout validation reports stale configurations. */}}
        }unset($i);
    }
    public static function check(): void {
        foreach(WC()->cart->get_cart() as $key=>$i){if(!isset($i['tgs_selection'])){if(!isset($i['_tgs_parent'])&&Model::config((int)$i['product_id']))wc_add_notice('Добавьте набор заново, чтобы сохранить выбранный состав.','error');continue;}
            try{Model::validate((int)$i['product_id'],$i['tgs_selection'],(int)$i['quantity'],$key);$actual=[];
                foreach(WC()->cart->get_cart() as $child){if(($child['_tgs_parent']??'')===$key)$actual[(int)$child['product_id']]=(int)$child['quantity'];}
                $wanted=array_map(static fn($n)=>$n*(int)$i['quantity'],$i['tgs_selection']);ksort($actual);ksort($wanted);
                if($actual!==$wanted)throw new \Exception('Обновите состав набора: выбранный шоколад изменился.');
            }catch(\Throwable $e){wc_add_notice($e->getMessage(),'error');}
        }
        foreach(WC()->cart->get_cart() as $i){if(isset($i['_tgs_parent'])&&!isset(WC()->cart->cart_contents[$i['_tgs_parent']]))wc_add_notice('В корзине найден отдельный компонент набора. Очистите корзину и добавьте набор заново.','error');}
    }
    public static function guardUpdate(): void {
        if(!empty($_POST['clear']))return;check_ajax_referer('theobroma_commerce','nonce');if(!WC()->cart)wc_load_cart();
        $key=sanitize_text_field(wp_unslash($_POST['cart_key']??''));$i=WC()->cart->cart_contents[$key]??[];$qty=absint($_POST['quantity']??0);
        if(isset($i['_tgs_parent']))wp_send_json_error(['message'=>'Изменяйте количество набора целиком.'],422);
        if($qty&&isset($i['tgs_selection'])){try{Model::validate((int)$i['product_id'],$i['tgs_selection'],$qty,$key);}catch(\Throwable $e){wp_send_json_error(['message'=>$e->getMessage()],422);}}
    }
    public static function refund($refund,array $args): void {
        if(empty($args['restock_items']))return;$order=wc_get_order((int)$args['order_id']);if(!$order)return;
        $done=(array)$order->get_meta('_tgs_refunds_restocked');if(in_array($refund->get_id(),$done,true))return;
        foreach($order->get_items() as $parent){$key=$parent->get_meta('_tgs_cart_key');$returned=(int)($args['line_items'][$parent->get_id()]['qty']??0);if(!$key||!$returned)continue;
            foreach($order->get_items() as $child){if($child->get_meta('_tgs_parent')!==$key)continue;$p=$child->get_product();if(!$p||!$p->managing_stock())continue;
                $per=$child->get_quantity()/max(1,$parent->get_quantity());$explicit=(int)($args['line_items'][$child->get_id()]['qty']??0);$reduced=(float)$child->get_meta('_reduced_stock');$restore=min($reduced,max(0,$per*$returned-$explicit));
                if($restore>0){wc_update_product_stock($p,$restore,'increase');$child->update_meta_data('_reduced_stock',$reduced-$restore);$child->save();}
            }
        }$done[]=$refund->get_id();$order->update_meta_data('_tgs_refunds_restocked',$done);$order->save();
    }
}
