<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/../api/access.php';
$_SESSION=['user_id'=>'local-emisor','csrf'=>'test-token','auth_version'=>1];$_SERVER['HTTP_X_CSRF_TOKEN']='test-token';
sendPayroll(db(),['payroll_id'=>$argv[1],'version'=>1]);echo 'OK';
