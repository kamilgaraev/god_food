<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require '/var/www/html/wp-load.php';
if(getenv('THEOBROMA_ENVIRONMENT')!=='staging')throw new RuntimeException('DEV only');
require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/media.php';require_once ABSPATH.'wp-admin/includes/image.php';
$root=realpath($argv[1]??'');if(!$root)throw new RuntimeException('Content directory required');
$m=json_decode(file_get_contents($root.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);$apply=getenv('THEOBROMA_SEED_GIFT_SETS')==='1';$existing=[];$before=[];
foreach($m['items'] as $r){$f=realpath($root.'/'.$r['image']);if(!$f||!str_starts_with($f,$root.'/images/')||hash_file('sha256',$f)!==$r['sha256'])throw new RuntimeException('Image mismatch');
 $id=wc_get_product_id_by_sku($r['sku']);$p=$id?wc_get_product($id):null;if($p&&$p->get_meta('_tgs_batch')!=='20261221')throw new RuntimeException('Unrelated existing SKU');$existing[$r['key']]=$id;
 if($p)$before[$id]=['post'=>get_post($id,ARRAY_A),'meta'=>get_post_meta($id)];
}
if(!$apply){echo wp_json_encode(['dry_run'=>true,'existing'=>$existing,'gross_weights'=>'Awaiting actual packaged weights']).PHP_EOL;return;}
$backup=getenv('THEOBROMA_GIFT_SEED_BACKUP');if(!$backup||!str_starts_with($backup,'/tmp/')||file_exists($backup))throw new RuntimeException('New backup required');
$json=wp_json_encode(['before'=>$before,'existing'=>$existing],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);if(file_put_contents($backup,$json,LOCK_EX)!==strlen($json))throw new RuntimeException('Backup failed');chmod($backup,0600);
$term=get_term_by('slug','chocolate-sets','product_cat');if(!$term)throw new RuntimeException('Sets category missing');$results=[];
foreach($m['items'] as $index=>$r){
 $p=$existing[$r['key']]?wc_get_product($existing[$r['key']]):new WC_Product_Simple();
 $p->set_name($r['name']);$p->set_slug($r['sku']);$p->set_sku($r['sku']);$p->set_regular_price($r['price']);$p->set_sale_price('');$p->set_stock_status('instock');$p->set_manage_stock(false);$p->set_virtual(false);$p->set_weight('');
 $p->set_length((string)$r['dimensions_cm'][0]);$p->set_width((string)$r['dimensions_cm'][1]);$p->set_height((string)$r['dimensions_cm'][2]);$p->set_category_ids([(int)$term->term_id]);$p->set_menu_order(-4+$index);
 $pieces=[];foreach($r['slots'] as $g=>$n){if($n)$pieces[]=$n.' шт. по '.$g.' г';}$desc=implode(' и ',$pieces).'. Выберите любимые вкусы шоколада в фирменной подарочной коробке Theobroma.';
 $p->set_short_description($desc);$p->set_description('<p>'.esc_html($desc).'</p><p>Белая коробка с золотым тиснением. Вес шоколада: '.(int)$r['net_grams'].' г. Вкусы можно заменить в пределах выбранного формата.</p><p>Состав, сведения об аллергенах и условия хранения указаны в карточках выбранного шоколада и на его упаковке.</p>');
 $c=['enabled'=>true,'groups'=>[]];foreach($r['slots'] as $g=>$n){if(!$n)continue;$allowed=[];foreach(\Theobroma\GiftSets\Model::candidates((string)$g) as $part){$allowed[$part->get_id()]=['default'=>(int)($r['defaults'][$part->get_id()]??0),'extra'=>'0.00'];}$c['groups'][$g]=['slots'=>$n,'allowed'=>$allowed];}
 $p->update_meta_data('_tgs_config',$c);$p->update_meta_data('_tgs_enabled','yes');$p->update_meta_data('_tgs_batch','20261221');$p->update_meta_data('_tgs_format',$r['key']);$p->update_meta_data('_tgs_net_grams',$r['net_grams']);$p->update_meta_data('_tgs_weight_pending','yes');$p->set_status('publish');$p->save();
 $images=get_posts(['post_type'=>'attachment','post_status'=>'inherit','numberposts'=>1,'fields'=>'ids','meta_key'=>'_theobroma_asset_sha256','meta_value'=>$r['sha256']]);$image=(int)($images[0]??0);
 if(!$image){$temp=wp_tempnam('gift-'.$r['key'].'.webp');copy($root.'/'.$r['image'],$temp);$image=media_handle_sideload(['name'=>'gift-set-'.$r['key'].'-20261221.webp','tmp_name'=>$temp],$p->get_id(),$r['name']);if(is_wp_error($image))throw new RuntimeException($image->get_error_message());update_post_meta($image,'_wp_attachment_image_alt',$r['name']);update_post_meta($image,'_theobroma_asset_sha256',$r['sha256']);}
 update_post_meta($p->get_id(),'_thumbnail_id',$image);update_post_meta($p->get_id(),'_theobroma_product_detail_image_id',$image);wc_delete_product_transients($p->get_id());
 $results[]=['id'=>$p->get_id(),'sku'=>$p->get_sku(),'url'=>$p->get_permalink(),'price'=>$p->get_price(),'net_grams'=>$r['net_grams'],'gross_weight'=>null];
}
echo wp_json_encode(['products'=>$results],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL;
