<?php
declare(strict_types=1);
// Run on the explicitly selected WordPress environment; never called by page requests.
$options=getopt('', ['wp-root:','backup:']);
require rtrim($options['wp-root']??'/var/www/html','/').'/wp-load.php';
require_once ABSPATH.'wp-admin/includes/file.php';
require_once ABSPATH.'wp-admin/includes/media.php';
require_once ABSPATH.'wp-admin/includes/image.php';
$backup=$options['backup']??'';
if($backup===''||file_exists($backup))throw new RuntimeException('New backup path required');
$old=get_option('theobroma_videos',null);
if(file_put_contents($backup,wp_json_encode(['exists'=>$old!==null,'value'=>$old],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT))===false)throw new RuntimeException('Cannot back up settings');
chmod($backup,0600);
$root=WP_PLUGIN_DIR.'/theobroma-videos/assets/media/';
$base=set_url_scheme(plugins_url('theobroma-videos/assets/media/'),'https');
$poster=function(string $relative,string $title)use($root):int{
 $key='20261202:'.$relative;
 $existing=get_posts(['post_type'=>'attachment','post_status'=>'inherit','posts_per_page'=>1,'meta_key'=>'_theobroma_media_release','meta_value'=>$key,'fields'=>'ids']);
 if($existing)return (int)$existing[0];
 $temp=wp_tempnam(basename($relative));
 if(!$temp||!copy($root.$relative,$temp))throw new RuntimeException('Cannot stage poster');
 $id=media_handle_sideload(['name'=>basename($relative),'tmp_name'=>$temp],0,$title);
 if(is_wp_error($id)){@unlink($temp);throw new RuntimeException($id->get_error_message());}
 update_post_meta($id,'_theobroma_media_release',$key);
 update_post_meta($id,'_wp_attachment_image_alt',$title);
 return $id;
};
$item=function(string $title,string $video,string $cover)use($poster,$base):array{
 return ['enabled'=>true,'title'=>$title,'description'=>'','video'=>$base.$video,'poster_id'=>$poster($cover,$title),'button_enabled'=>false,'button_text'=>'','button_url'=>''];
};
$settings=theobroma_videos_settings();
$settings['stories']['enabled']=true;
$settings['stories']['title']='Готовим с Theobroma';
$settings['stories']['description']='';
$settings['stories']['items']=[
 $item('Вишнёвый пирог','recipes/recipe-cherry-tart-hq.mp4','recipes/cherry-tart-cover.webp'),
 $item('Ароматный зимний кекс','recipes/recipe-winter-cake-hq.mp4','recipes/winter-cake-cover.webp'),
];
$titles=['Мир Theobroma','Горький шоколад','Как рождается шоколад','Момент вкуса','Маленькое удовольствие','Шоколадная мечта','Маленькие открытия','Пробуем вместе','Шоколадная история'];
$settings['reels']['enabled']=true;
$settings['reels']['title']='Моменты со вкусом';
$settings['reels']['description']='Рассмотрите любимый шоколад поближе';
$settings['reels']['items']=[];
foreach($titles as $i=>$title){$id=sprintf('reel-%02d',$i+1);$settings['reels']['items'][]=$item($title,'reels/'.$id.'-hq.mp4','reels/'.$id.'-hq.webp');}
update_option('theobroma_videos',theobroma_videos_sanitize($settings),false);
echo wp_json_encode(['stories'=>count($settings['stories']['items']),'reels'=>count($settings['reels']['items'])])."\n";
