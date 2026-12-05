<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/../api/security.php';
putenv('IE22627_ENV=production');
$_SERVER['HTTPS']='on';startLocalSession();$p=session_get_cookie_params();
if(!$p['secure']||!$p['httponly']||$p['samesite']!=='Strict'||$p['lifetime']!==0)throw new RuntimeException('Cookie insegura.');
session_destroy();$_SERVER['HTTPS']='off';
ob_start();register_shutdown_function(function(){if(http_response_code()!==403||!str_contains(ob_get_clean(),'HTTPS'))throw new RuntimeException('HTTP permitido en producción.');});
startLocalSession();
