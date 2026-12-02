<?php
declare(strict_types=1);
$options=getopt('', ['wp-root:','data:']);
require_once rtrim($options['wp-root']??'/var/www/html','/').'/wp-load.php';
$data=json_decode(file_get_contents($options['data']??__DIR__.'/data/1c-accounting-nomenclature-2026-12-02.json'),true,512,JSON_THROW_ON_ERROR);
$expected=[];
foreach($data as $row){
 $p=wc_get_product(wc_get_product_id_by_sku($row['sku']));
 if(!$p||$p->get_meta('_theobroma_1c_article',true)!==$row['article']||$p->get_meta('_theobroma_1c_name',true)!==$row['name'])throw new RuntimeException('Accounting data mismatch: '.$row['sku']);
 $expected[$p->get_id()]=$row;
}
$checked=0;
foreach(wc_get_orders(['limit'=>3,'orderby'=>'date','order'=>'DESC']) as $o){
 $mapped=(new Theobroma\OneC\Orders\WooOrderMapper())->map($o);
 $xml=(new Theobroma\OneC\CommerceMl\OrderWriter())->write([$mapped]);
 $doc=new DOMDocument();if(!$doc->loadXML($xml,LIBXML_NONET))throw new RuntimeException('Invalid XML');
 $items=$doc->getElementsByTagName('Товар');$i=0;
 foreach($o->get_items('line_item') as $item){
  $p=$item->get_product();if(!$p)continue;
  if(isset($expected[$p->get_id()])){
   $row=$expected[$p->get_id()];$node=$items->item($i);
   foreach(['Ид'=>$row['article'],'Артикул'=>$row['article'],'Наименование'=>$row['name']] as $tag=>$value){
    if($node->getElementsByTagName($tag)->item(0)?->textContent!==$value)throw new RuntimeException('XML mismatch: '.$row['sku'].' '.$tag);
   }
   $checked++;
  }
  $i++;
 }
}
echo json_encode(['products_verified'=>count($expected),'recent_order_lines_verified'=>$checked,'orders_sent'=>0],JSON_UNESCAPED_UNICODE)."\n";
