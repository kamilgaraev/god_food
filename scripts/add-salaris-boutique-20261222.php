<?php
declare(strict_types=1);
// CLI-only, additive content import. No theme files or existing stores are changed.
if(PHP_SAPI!=='cli')exit(1);
require '/var/www/html/wp-load.php';
$host=(string)wp_parse_url(home_url('/'),PHP_URL_HOST);
if(!in_array($host,['theobroma.one','theobroma.uit-dev.ru'],true)||!post_type_exists('theobroma_boutique'))throw new RuntimeException('Unexpected site');
$root=$argv[1]??'';$mode=$argv[2]??'dry-run';
if(!in_array($mode,['dry-run','apply','verify','update-map'],true))throw new RuntimeException('Unknown mode');
$m=json_decode((string)file_get_contents($root.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);$b=$m['boutique'];$image=$root.'/'.$m['image'];
if(hash_file('sha256',$image)!==$m['image_sha256']||getimagesize($image)[0]!==1400)throw new RuntimeException('Image mismatch');
$key=theobroma_buy_meta_key('source_key');
$ids=get_posts(['post_type'=>'theobroma_boutique','post_status'=>'any','posts_per_page'=>-1,'fields'=>'ids','meta_key'=>$key,'meta_value'=>$b['source_key']]);
if(count($ids)>1)throw new RuntimeException('Duplicate source records');
$all=get_posts(['post_type'=>theobroma_buy_post_types(),'post_status'=>'any','posts_per_page'=>-1]);$before=[];
foreach($all as $p){if(in_array($p->ID,$ids,true))continue;if($p->post_title===$b['title']||str_contains(mb_strtolower($p->post_title),'саларис'))throw new RuntimeException('Existing Salaris requires manual review');$before[$p->ID]=['post'=>(array)$p,'meta'=>get_post_meta($p->ID)];}
if($mode==='dry-run'){echo wp_json_encode(['host'=>$host,'existing'=>$ids,'create'=>$b,'image_bytes'=>filesize($image)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL;return;}
$createdPost=0;$attachment=0;
try{
 if($mode==='update-map'){
  if(!$ids)throw new RuntimeException('Boutique is absent');
  $id=(int)$ids[0];$field=theobroma_buy_meta_key('map_url');$current=theobroma_buy_meta('map_url',$id);
  if($current!==$b['map_url']){
   $expected='https://yandex.ru/maps/?text=%D0%9C%D0%BE%D1%81%D0%BA%D0%B2%D0%B0%2C%20%D0%A2%D0%A6%20%D0%A1%D0%B0%D0%BB%D0%B0%D1%80%D0%B8%D1%81';
   if($current!==$expected)throw new RuntimeException('Map link changed concurrently; inspect first');
   $own=['post'=>(array)get_post($id),'meta'=>get_post_meta($id)];$backup='/tmp/theobroma-salaris-map-before-20261222.json';
   if(file_exists($backup))throw new RuntimeException('Map backup exists; inspect prior run');
   if(file_put_contents($backup,wp_json_encode($own,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX)===false)throw new RuntimeException('Map backup failed');chmod($backup,0600);
   if(!update_post_meta($id,$field,$b['map_url'],$current))throw new RuntimeException('Map update failed');
   $own['meta'][$field]=[$b['map_url']];
   if(['post'=>(array)get_post($id),'meta'=>get_post_meta($id)]!==$own)throw new RuntimeException('Unexpected boutique change');
  }
 }
 if(!$ids){
  if($mode!=='apply')throw new RuntimeException('Boutique is absent');
  $backup='/tmp/theobroma-salaris-before-20261222.json';if(file_exists($backup))throw new RuntimeException('Backup exists; inspect prior run');
  if(file_put_contents($backup,wp_json_encode(['host'=>$host,'existing_entries'=>$before],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX)===false)throw new RuntimeException('Backup failed');chmod($backup,0600);
  require_once ABSPATH.'wp-admin/includes/image.php';
  $upload=wp_upload_bits('theobroma-salaris-20261222.webp',null,(string)file_get_contents($image));if($upload['error'])throw new RuntimeException((string)$upload['error']);
  $attachment=wp_insert_attachment(['post_mime_type'=>'image/webp','post_title'=>'Бутик Theobroma в ТЦ «Саларис»','post_status'=>'inherit'],$upload['file'],0,true);
  if(is_wp_error($attachment))throw new RuntimeException($attachment->get_error_message());
  update_post_meta($attachment,'_wp_attachment_image_alt','Бутик Theobroma — Москва, ТЦ «Саларис»');
  wp_update_attachment_metadata($attachment,wp_generate_attachment_metadata($attachment,$upload['file']));
  $meta=[$key=>$b['source_key'],theobroma_buy_meta_key('image_id')=>(string)$attachment];
  foreach(['address','hours','map_url'] as $field)$meta[theobroma_buy_meta_key($field)]=$b[$field];
  $createdPost=wp_insert_post(['post_type'=>'theobroma_boutique','post_status'=>'publish','post_title'=>$b['title'],'post_name'=>'salaris','menu_order'=>$b['menu_order'],'meta_input'=>$meta],true);
  if(is_wp_error($createdPost))throw new RuntimeException($createdPost->get_error_message());$ids=[$createdPost];
 }
 $id=(int)$ids[0];$p=get_post($id);if($p->post_title!==$b['title']||$p->post_status!=='publish'||(int)$p->menu_order!==$b['menu_order'])throw new RuntimeException('Boutique fields mismatch');
 foreach(['address','hours','map_url'] as $field){if(theobroma_buy_meta($field,$id)!==$b[$field])throw new RuntimeException('Metadata mismatch: '.$field);}
 $aid=(int)theobroma_buy_meta('image_id',$id);$file=get_attached_file($aid);if(!$file||hash_file('sha256',$file)!==$m['image_sha256'])throw new RuntimeException('Stored image mismatch');
 foreach($before as $pid=>$snapshot){if(['post'=>(array)get_post($pid),'meta'=>get_post_meta($pid)]!==$snapshot)throw new RuntimeException('Existing entry changed: '.$pid);}
 if($createdPost)update_post_meta($id,'_theobroma_salaris_import_20261222',['attachment'=>$aid,'image_sha256'=>$m['image_sha256']]);
 echo wp_json_encode(['host'=>$host,'verified'=>true,'id'=>$id,'attachment'=>$aid,'image'=>theobroma_buy_image_url($id),'bytes'=>filesize($file),'existing_entries_unchanged'=>count($before)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL;
}catch(Throwable $e){if(is_int($createdPost)&&$createdPost>0)wp_delete_post($createdPost,true);if(is_int($attachment)&&$attachment>0)wp_delete_attachment($attachment,true);throw $e;}
