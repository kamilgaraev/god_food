<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);require '/var/www/html/wp-load.php';if(getenv('THEOBROMA_ENVIRONMENT')!=='staging')throw new RuntimeException('DEV only');
$patch=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);$before=[];$after=[];
foreach($patch as $p){$file=ABSPATH.$p['file'];if(!isset($before[$file]))$before[$file]=$after[$file]=file_get_contents($file);
 if(str_contains($after[$file],$p['after']))continue;
 if(substr_count($after[$file],$p['before'])!==1)throw new RuntimeException('Patch marker mismatch: '.$p['file']);$after[$file]=str_replace($p['before'],$p['after'],$after[$file]);}
if(getenv('THEOBROMA_APPLY_GIFT_PATCHES')!=='1'){echo json_encode(['dry_run'=>true,'files'=>array_keys($after)]).PHP_EOL;return;}
$backup=$argv[2]??'/tmp/tgs-files-before-20261221.json';if(!preg_match('~^/tmp/tgs-[a-z0-9-]+[.]json$~D',$backup))throw new RuntimeException('Invalid backup path');if(file_exists($backup))throw new RuntimeException('Backup exists');file_put_contents($backup,json_encode($before),LOCK_EX);chmod($backup,0600);
$written=[];try{foreach($after as $file=>$text){if(hash_file('sha256',$file)!==hash('sha256',$before[$file]))throw new RuntimeException('Concurrent file change');if(file_put_contents($file,$text,LOCK_EX)!==strlen($text))throw new RuntimeException('Write failed');$written[]=$file;}}
catch(Throwable $e){foreach($written as $file)file_put_contents($file,$before[$file],LOCK_EX);throw $e;}
echo json_encode(['patched'=>count($written)]).PHP_EOL;
