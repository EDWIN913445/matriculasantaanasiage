<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/../api/domain.php';
$host=getenv('IE22627_DB_HOST')?:'127.0.0.1';$port=getenv('IE22627_DB_PORT')?:'3306';$user=getenv('IE22627_DB_USER')?:'root';$password=getenv('IE22627_DB_PASSWORD')?:'';
$root=new PDO("mysql:host=$host;port=$port;charset=utf8mb4",$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$name='ie22627_install_'.date('Ymd_His').'_'.bin2hex(random_bytes(3));$root->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$env=getenv();$env['IE22627_DB_NAME']=$name;$env['IE22627_ENV']='test';$checks=0;
function installationCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo "INSTALACIÓN OK $checks · $label\n";}
function installer(string $script,string $input='',int $expected=0): string {
    global $env;
    $p=proc_open([PHP_BINARY,$script],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);fwrite($pipes[0],$input);fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==$expected)throw new RuntimeException($stderr.$stdout);return $stdout;
}
installer('database/migrate.php');installer('database/migrate.php');
$db=new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
installationCheck((int)$db->query('SELECT COUNT(*) FROM local_users')->fetchColumn()===0&&(int)$db->query('SELECT COUNT(*) FROM institutions')->fetchColumn()===0,'Dos migraciones crean instalación vacía sin cuentas ni ejemplos');
$secret=bin2hex(random_bytes(18));$input=json_encode(['username'=>'primer.admin','display_name'=>'Primer administrador de prueba','password'=>$secret]);
installer('database/create-admin.php',$input);$u=one($db,'SELECT * FROM local_users');
installationCheck($u['role']==='administrador'&&password_verify($secret,$u['password_hash']),'Primer administrador creado por stdin con contraseña aleatoria');
installer('database/create-admin.php',$input,1);installationCheck((int)$db->query('SELECT COUNT(*) FROM local_users')->fetchColumn()===1,'Repetir creación inicial se rechaza y conserva la cuenta existente');
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$address=stream_socket_get_name($socket,false);fclose($socket);
$runtimeUser='ie_test_'.bin2hex(random_bytes(5));$runtimePassword=bin2hex(random_bytes(20));
$root->exec('CREATE USER '.$root->quote($runtimeUser)."@'127.0.0.1' IDENTIFIED BY ".$root->quote($runtimePassword));
$root->exec('GRANT SELECT,INSERT,UPDATE,DELETE ON `'.$name.'`.* TO '.$root->quote($runtimeUser)."@'127.0.0.1'");
$env['IE22627_DB_USER']=$runtimeUser;$env['IE22627_DB_PASSWORD']=$runtimePassword;
$server=proc_open([PHP_BINARY,'-S',$address,'-t',dirname(__DIR__)],[0=>['pipe','r'],1=>['file',__DIR__.'/http-test.log','a'],2=>['file',__DIR__.'/http-test.log','a']],$pipes,null,$env);
try{
 for($i=0;$i<30;$i++){$socket=@fsockopen('127.0.0.1',(int)explode(':',$address)[1]);if($socket){fclose($socket);break;}usleep(100000);}
 $cookie='';$ch=curl_init('http://'.$address.'/api/school.php?resource=session');curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode(['username'=>'primer.admin','password'=>$secret]),CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$cookie){if(preg_match('/^Set-Cookie: (IE22627SESSION=[^;]+)/i',$line,$m))$cookie=$m[1];return strlen($line);}]);$result=json_decode(curl_exec($ch),true);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 installationCheck($status===200&&($result['user']['role']??'')==='administrador'&&strlen($result['csrf']??'')===64,'La cuenta inicial inicia una sesión real con CSRF');
 $payload=['institutions'=>[['id'=>'installation-ie','code'=>'POR-CONFIRMAR','name'=>'Institución de instalación','level'=>'Secundaria','management'=>'Pública','address'=>'','district'=>'','phone'=>'','email'=>'']],'schoolYears'=>[],'phases'=>[],'periods'=>[],'grades'=>[],'vacancies'=>[],'staff'=>[],'assignments'=>[]];
 $ch=curl_init('http://'.$address.'/api/data.php');curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIE=>$cookie,CURLOPT_CUSTOMREQUEST=>'PUT',CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-CSRF-Token: '.$result['csrf']],CURLOPT_POSTFIELDS=>json_encode($payload)]);$raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 installationCheck($status===200&&(int)$db->query('SELECT COUNT(*) FROM institutions')->fetchColumn()===1,'Cuenta MariaDB con solo SELECT/INSERT/UPDATE/DELETE inicia sesión y guarda Administración');
 $limited=new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",$runtimeUser,$runtimePassword,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$denied=false;try{$limited->exec('CREATE TABLE should_not_exist(id INT)');}catch(PDOException){$denied=true;}
 installationCheck($denied,'Cuenta operativa carece de permisos para crear tablas');
}finally{proc_terminate($server);proc_close($server);}
installer('tests/secure-cookies.php');installationCheck(true,'Producción configura cookies Secure/HttpOnly/SameSite y rechaza HTTP');
echo "Base de instalación vacía conservada: $name\n";
