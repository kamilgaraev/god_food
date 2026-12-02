<?php
declare(strict_types=1);
define('ABSPATH',__DIR__);
$hooks=[];$currentPage='';
function add_action($name,$callback,...$args){global $hooks;$hooks[$name][]=$callback;}
function is_front_page(){global $currentPage;return $currentPage==='home';}
function is_page($slug){global $currentPage;return $currentPage===$slug;}
function get_option($key,$default=null){return ['stories'=>['enabled'=>true,'items'=>[['enabled'=>true,'title'=>'Test','video'=>'https://example.test/a.mp4']]],'reels'=>['enabled'=>true,'items'=>[['enabled'=>true,'title'=>'Test','video'=>'https://example.test/a.mp4']]]];}
function sanitize_text_field($s){return strip_tags((string)$s);}
function sanitize_textarea_field($s){return strip_tags((string)$s);}
function esc_url_raw($s,$protocols=[]){return $s;}
function absint($s){return abs((int)$s);}
function esc_attr($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function esc_url($s){return esc_attr($s);}
function wp_json_encode($v){return json_encode($v);}
require dirname(__DIR__).'/theobroma-videos.php';
foreach(['home'=>[false,true],'recipes'=>[true,false],'other'=>[false,false]] as $page=>$expected){
 $currentPage=$page;
 foreach(['stories','reels'] as $i=>$kind){ob_start();theobroma_videos_section($kind);$html=ob_get_clean();if((str_contains($html,'data-video-collection='))!==$expected[$i])throw new RuntimeException("Wrong collection placement: $page $kind");}
}
echo "Video collection placement passed\n";
