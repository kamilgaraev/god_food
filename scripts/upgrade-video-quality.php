<?php
declare(strict_types=1);
$options=getopt('', ['wp-root:','backup:']);
require rtrim($options['wp-root']??'/var/www/html','/').'/wp-load.php';
require_once ABSPATH.'wp-admin/includes/file.php';
require_once ABSPATH.'wp-admin/includes/media.php';
require_once ABSPATH.'wp-admin/includes/image.php';
$settings=theobroma_videos_settings();
$changes=[];
foreach($settings as $kind=>&$section){
 foreach($section['items'] as &$item){
  $url=$item['video'];$path=parse_url($url,PHP_URL_PATH);
  if(!preg_match('~^/wp-content/plugins/theobroma-videos/assets/media/(reels/reel-0[1-9]|recipes/recipe-(?:cherry-tart|winter-cake))\.mp4$~',(string)$path,$match))continue;
  $file=WP_PLUGIN_DIR.'/theobroma-videos/assets/media/'.$match[1].'-hq.mp4';
  if(!is_file($file))throw new RuntimeException('Missing quality file');
  $item['video']=set_url_scheme(plugins_url('theobroma-videos/assets/media/'.$match[1].'-hq.mp4'),'https');
  $changes[]=$match[1];
 }
 unset($item);
}
unset($section);
if(count($changes)!==11)throw new RuntimeException('Expected exactly eleven video updates; settings left unchanged');
$backup=$options['backup']??'';
if($backup===''||file_exists($backup))throw new RuntimeException('A new backup path is required');
if(file_put_contents($backup,wp_json_encode(get_option('theobroma_videos'),JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT))===false)throw new RuntimeException('Cannot back up settings');
chmod($backup,0600);
foreach($settings['reels']['items'] as &$item){
 $name=basename(parse_url($item['video'],PHP_URL_PATH),'.mp4').'.webp';
 $key='20261202-hq:'.$name;
 $existing=get_posts(['post_type'=>'attachment','post_status'=>'inherit','posts_per_page'=>1,'meta_key'=>'_theobroma_media_release','meta_value'=>$key,'fields'=>'ids']);
 if($existing){$item['poster_id']=(int)$existing[0];continue;}
 $file=WP_PLUGIN_DIR.'/theobroma-videos/assets/media/reels/'.$name;
 $tmp=wp_tempnam($name);if(!$tmp||!copy($file,$tmp))throw new RuntimeException('Cannot stage quality cover');
 $id=media_handle_sideload(['name'=>$name,'tmp_name'=>$tmp],0,$item['title']);
 if(is_wp_error($id)){@unlink($tmp);throw new RuntimeException($id->get_error_message());}
 update_post_meta($id,'_theobroma_media_release',$key);
 update_post_meta($id,'_wp_attachment_image_alt',$item['title']);
 $item['poster_id']=$id;
}
unset($item);
update_option('theobroma_videos',$settings,false);
echo wp_json_encode(['updated'=>count($changes),'preserved'=>'titles, descriptions, buttons, ordering; reel covers upgraded'])."\n";
