<?php
// Router for the isolated browser QA server. Never deploy this file.
declare(strict_types=1);
if(PHP_SAPI!=='cli-server'){http_response_code(404);exit;}
$path=rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH));
$prefix='/ie-22627/';if(!str_starts_with($path,$prefix)){header('Location: '.$prefix);exit;}
$relative=substr($path,strlen($prefix));
if(in_array($relative,['api/school.php','api/data.php'],true)){require __DIR__.'/../'.$relative;exit;}
$dist=realpath(__DIR__.'/../dist');$file=realpath($dist.'/'.$relative);
if($file&&str_starts_with($file,$dist.DIRECTORY_SEPARATOR)&&is_file($file)){
    $type=['js'=>'text/javascript','css'=>'text/css','svg'=>'image/svg+xml','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','ico'=>'image/x-icon'][pathinfo($file,PATHINFO_EXTENSION)]??'application/octet-stream';
    header('Content-Type: '.$type);readfile($file);exit;
}
header('Content-Type: text/html; charset=utf-8');readfile($dist.'/index.html');
