<?php
// CLI: creates a new restore database; never overwrites an existing destination.
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../api/domain.php';
try {
    $source=getenv('IE22627_DB_NAME')?:'ie_22627';
    $host=getenv('IE22627_DB_HOST')?:'127.0.0.1';$port=getenv('IE22627_DB_PORT')?:'3306';
    $user=getenv('IE22627_DB_USER')?:'root';$password=getenv('IE22627_DB_PASSWORD')?:'';
    $target='ie22627_restore_'.date('Ymd_His').'_'.bin2hex(random_bytes(3));
    // IE22627_BACKUP_DIR permite guardar los respaldos fuera del proyecto (recomendado) y evita rutas largas en Windows.
    $backups=getenv('IE22627_BACKUP_DIR')?:((realpath(__DIR__.'/../output')?:throw new RuntimeException('Cree primero la carpeta output.')).'/backups');
    if(!is_dir($backups))mkdir($backups,0700,true);
    $file=$backups.'/'.$source.'-'.date('Ymd_His').'-'.bin2hex(random_bytes(2)).'.sql';
    $dump=getenv('MYSQLDUMP_BINARY')?:(is_file('C:/xampp/mysql/bin/mysqldump.exe')?'C:/xampp/mysql/bin/mysqldump.exe':'mariadb-dump');
    $env=getenv();$env['MYSQL_PWD']=$password;
    $p=proc_open([$dump,'--host='.$host,'--port='.$port,'--user='.$user,'--single-transaction','--skip-lock-tables','--hex-blob','--default-character-set=utf8mb4','--skip-add-drop-table','--result-file='.$file,$source],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
    if(!is_resource($p))throw new RuntimeException('No se pudo iniciar el respaldo.');
    fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    if(proc_close($p)!==0)throw new RuntimeException('El respaldo no se completó. Revise permisos y el cliente MariaDB. '.trim(mb_substr((string)$err,0,500)));
    $root=new PDO("mysql:host=$host;port=$port;charset=utf8mb4",$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $root->exec("CREATE DATABASE `$target` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $restored=new PDO("mysql:host=$host;port=$port;dbname=$target;charset=utf8mb4",$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $restored->exec(file_get_contents($file));
    $sourceDb=db();$counts=[];
    foreach(rows($sourceDb,"SELECT TABLE_NAME name FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME") as $t){
        $table=str_replace('`','``',$t['name']);$original=rows($sourceDb,"SELECT * FROM `$table`");$copy=rows($restored,"SELECT * FROM `$table`");
        $normalize=static function(array $data):array {$encoded=array_map(fn($v)=>json_encode($v,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),$data);sort($encoded,SORT_STRING);return $encoded;};
        if($normalize($original)!==$normalize($copy))throw new RuntimeException('El contenido restaurado difiere en '.$t['name']);
        $counts[$t['name']]=count($original);
    }
    $result=['source'=>$source,'restored'=>$target,'backup'=>$file,'sha256'=>hash_file('sha256',$file),'tables'=>$counts,'rows'=>array_sum($counts),'equal'=>true];
    file_put_contents($backups.'/last-check.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
    echo 'Respaldo y restauración iguales: '.count($counts).' tablas, '.array_sum($counts).' filas. Base nueva conservada: '.$target."\n";
}catch(Throwable $e){fwrite(STDERR,'No se completó la comprobación: '.$e->getMessage()."\n");exit(1);}
