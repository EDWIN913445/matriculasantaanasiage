<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
if(!preg_match('/^[a-zA-Z0-9,-]{16,128}$/D',$argv[1]??''))exit(1);
session_name('IE22627SESSION');session_id($argv[1]);session_start();
$_SESSION['last_activity']=time()-1801;session_write_close();echo 'OK';
