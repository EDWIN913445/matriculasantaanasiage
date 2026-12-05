<?php
// CLI only. Additive schema update; never resets existing data.
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../api/config.php';
$isMaria=str_contains((string)db()->getAttribute(PDO::ATTR_SERVER_VERSION),'MariaDB');
$sql=file_get_contents(__DIR__.($isMaria?'/schema.sql':'/schema_mysql9.sql'));
// The database is chosen by config.php, never by a USE statement from the schema.
$sql=preg_replace('/CREATE DATABASE IF NOT EXISTS ie_22627.*?;\s*USE ie_22627;/s','',$sql);
if($isMaria)db()->exec($sql);
else foreach(explode(';',preg_replace('/^--.*$/m','',$sql)) as $statement){
    if(!trim($statement))continue;
    try{db()->exec($statement);}catch(PDOException $e){
        // Solo las instrucciones aditivas duplicadas; no ignorar truncamientos ni errores de datos.
        if(!preg_match('/^\s*ALTER TABLE/i',$statement)||!in_array($e->errorInfo[1]??0,[1060,1061,1826],true))throw $e;
    }
}
if(getenv('IE22627_ENV')==='production'){
    db()->exec("UPDATE local_users SET active=0,auth_version=auth_version+1 WHERE username IN ('emisor.demo','receptor.demo','consulta.demo')");
}
echo "Esquema actualizado sin eliminar datos.\n";
