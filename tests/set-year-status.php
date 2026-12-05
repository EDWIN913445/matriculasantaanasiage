<?php
declare(strict_types=1);
// Auxiliar de la prueba de interfaz: cambia el estado de un año en la base aislada de prueba.
// La interfaz solo permite editar el año activo más reciente, por eso el año 2027 de la prueba
// se activa únicamente durante el paso de continuidad.
if(PHP_SAPI!=='cli'||getenv('IE22627_ENV')!=='test')exit(1);
[, $year, $status] = $argv + [null, '', ''];
if(!in_array($status,['Activo','Inactivo'],true)||!preg_match('/^[a-z0-9-]{1,64}$/',$year))exit(2);
$name=getenv('IE22627_DB_NAME');
if(!$name||!str_starts_with($name,'ie22627_'))exit(3);
$host=getenv('IE22627_DB_HOST')?:'127.0.0.1';$port=getenv('IE22627_DB_PORT')?:'3306';
$db=new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",getenv('IE22627_DB_USER')?:'root',getenv('IE22627_DB_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->prepare('UPDATE school_years SET status_name=? WHERE id=?')->execute([$status,$year]);
