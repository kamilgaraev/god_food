<?php
declare(strict_types=1);
spl_autoload_register(static function(string$class):void{$prefix='Theobroma\\OneC\\';if(str_starts_with($class,$prefix))require dirname(__DIR__,2).'/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';});
function same(mixed$a,mixed$b):void{if($a!==$b)throw new RuntimeException('Expected '.var_export($a,true).', got '.var_export($b,true));}
function wc_format_decimal(string$v,int$d):string{return number_format((float)$v,$d,'.','');}
class WC_Product {
 public function __construct(private int$id,private string$sku,private string$name, private ?array $meta=null){}
 public function get_id():int{return$this->id;} public function get_sku():string{return$this->sku;} public function get_name():string{return$this->name;}
 public function get_meta(string$k,bool$single=true):string{if ($this->meta !== null) return $this->meta[$k] ?? ''; return match($k){'_theobroma_1c_article'=>'ART-'.$this->id,'_theobroma_1c_name'=>'Accounting '.$this->id,default=>''};}
 public function get_price():never{throw new RuntimeException('Export must not depend on current catalog prices');}
 public function is_in_stock():never{throw new RuntimeException('Export must not depend on stock');}
}
class WC_Order_Item_Product {
 public function __construct(private WC_Product$product,private int$quantity=1,private string$subtotal='2200.00',private string$total='2200.00'){}
 public function get_product():WC_Product{return$this->product;} public function get_product_id():int{return$this->product->get_id();}
 public function get_quantity():int{return$this->quantity;} public function get_subtotal():string{return$this->subtotal;} public function get_total():string{return$this->total;}
 public function get_name():string{return$this->product->get_name();}
}
$products=[];foreach([56=>'theobroma-100-70',62=>'theobroma-100-cow',68=>'theobroma-30-59-cherry-almond',76=>'theobroma-30-raspberry',337=>'theobroma-30-strawberry']as$id=>$sku)$products[$id]=new WC_Product($id,$sku,'Chocolate '.$id);
$products[652] = new WC_Product(652, 'theobroma-gift-bag-ribbon', 'Пакет с ручками-лентами', []);
function wc_get_product_id_by_sku(string$sku):int{foreach($GLOBALS['products']as$id=>$p)if($p->get_sku()===$sku)return$id;return 0;}
function wc_get_product(int$id):WC_Product|false{return$GLOBALS['products'][$id]??false;}
class WC_Order {
 public array$items=[];public function get_items(string$type):array{return$type==='line_item'?$this->items:[];} public function get_item_subtotal($i,...$args):float{return(float)$i->get_subtotal()/$i->get_quantity();}
 public function get_id():int{return 688;}public function get_order_number():string{return'688';}public function get_refunds():array{return[];}
 public function get_date_created():mixed{return null;}public function get_date_paid():mixed{return null;}
 public function get_shipping_address_1():string{return'';}public function get_shipping_address_2():string{return'';}public function get_billing_address_1():string{return'';}public function get_billing_address_2():string{return'';}
 public function get_currency():string{return'RUB';}public function get_total():string{return'3600.00';}public function get_status():string{return'processing';}public function is_paid():bool{return true;}public function has_status($s):bool{return false;}
 public function get_formatted_billing_full_name():string{return'Test';}public function get_billing_email():string{return'';}public function get_billing_phone():string{return'';}public function get_payment_method_title():string{return'Online';}
 public function get_meta($k,$s=true):string{return'';}public function get_shipping_total():string{return'0.00';}public function get_coupon_codes():array{return[];}
 public function save():never{throw new RuntimeException('Export must not save order');}
}
$scenario=$argv[1];$classic=new WC_Product(484,'','Classic');$expander=new Theobroma\OneC\Orders\ClassicSetExpander();
function check(array$lines,int$q,int$subtotal,int$total):void{
 same(['theobroma-100-70','theobroma-100-cow','theobroma-30-raspberry','theobroma-30-strawberry','theobroma-30-59-cherry-almond','theobroma-gift-bag-ribbon'],array_values(array_unique(array_map(fn($l)=>$l->identifiers->wooSku,$lines))));
 $sum=0;$discount=0;$quantities=[];foreach($lines as$l){$sku=$l->identifiers->wooSku;$quantities[$sku]=($quantities[$sku]??0)+(int)$l->quantity;same((int)round((float)$l->total*100)+(int)round((float)$l->discount*100),(int)round((float)$l->unitPrice*100)*(int)$l->quantity);$sum+=(int)round((float)$l->total*100);$discount+=(int)round((float)$l->discount*100);if((float)$l->discount<0||(float)$l->total<0)throw new RuntimeException('Negative amount');}
 same([$q,$q,$q,$q,$q,$q],array_values($quantities));same($total,$sum);same($subtotal-$total,$discount);
}
switch($scenario){
 case'classic':$lines=$expander->expand(new WC_Order_Item_Product($classic));check($lines,1,220000,220000);same('ART-62',$lines[1]->identifiers->oneCArticle);
    same(['690.00','610.00','220.00','230.00','230.00','220.00'], array_column($lines, 'unitPrice'));
    same(array_column($lines, 'unitPrice'), array_column($lines, 'total'));
    break;
 case 'bag-meta':
    $products[652] = new WC_Product(652, 'theobroma-gift-bag-ribbon', 'Пакет', [
        '_theobroma_1c_article' => 'ART-652', '_theobroma_1c_name' => 'Accounting 652',
    ]);
    $bag = $expander->expand(new WC_Order_Item_Product($classic))[5];
    same('ART-652', $bag->identifiers->oneCArticle);
    same('Accounting 652', $bag->accountingName);
    same(null, $expander->expand(new WC_Order_Item_Product($products[652])));
    break;
 case'multiple':$lines=$expander->expand(new WC_Order_Item_Product($classic,3,'6600.00','5999.99'));check($lines,3,660000,599999);foreach($lines as$l)same((int)round((float)$l->total*100)+(int)round((float)$l->discount*100),(int)round((float)$l->unitPrice*100)*(int)$l->quantity);break;
 case'free':check($expander->expand(new WC_Order_Item_Product($classic,1,'0.00','0.00')),1,0,0);break;
 case'rounding':for($c=0;$c<75;$c++)for($t=0;$t<=$c;$t++)check($expander->expand(new WC_Order_Item_Product($classic,2,number_format($c/100,2,'.',''),number_format($t/100,2,'.',''))),2,$c,$t);break;
 case'missing':unset($products[62]);try{$expander->expand(new WC_Order_Item_Product($classic));}catch(RuntimeException$e){if(!str_contains($e->getMessage(),'theobroma-100-cow'))throw$e;exit(0);}throw new RuntimeException('Missing component silently omitted');
 case'ordinary':same(null,$expander->expand(new WC_Order_Item_Product($products[56])));break;
 case'mapper':$o=new WC_Order();$o->items=[new WC_Order_Item_Product($classic),new WC_Order_Item_Product($products[56],2,'1400.00','1400.00')];$data=(new Theobroma\OneC\Orders\WooOrderMapper())->map($o);same(7,count($data->lines));same('2',$data->lines[6]->quantity);same('1400.00',$data->lines[6]->total);$xml=(new Theobroma\OneC\CommerceMl\OrderWriter())->write([$data]);$doc=simplexml_load_string($xml);same(7,count($doc->Документ->Товары->Товар));same('Accounting 62',(string)$doc->Документ->Товары->Товар[1]->Наименование);
    $bag = $doc->Документ->Товары->Товар[5];
    same('theobroma-gift-bag-ribbon', (string)$bag->Ид);
    same('Бумажный пакет 38*20*10 с лентой', (string)$bag->Наименование);
    same('220.00', (string)$bag->ЦенаЗаЕдиницу);
    same('220.00', (string)$bag->Сумма);
    break;
}
echo"ok\n";
