<?php
declare(strict_types=1);
// Fase 8: crea una base AISLADA con volumen ficticio para la prueba de carga (tests/load.mjs).
// Nunca toca bases existentes. Todos los datos son ficticios. Solo CLI.
if(PHP_SAPI!=='cli')exit;
putenv('IE22627_ENV=test');
require_once __DIR__.'/../api/config.php';
$students=(int)($argv[1]??600);$users=(int)($argv[2]??20);
$name='ie22627_test_carga_'.date('Ymd_His').'_'.bin2hex(random_bytes(2));
$host=getenv('IE22627_DB_HOST')?:'127.0.0.1';$port=getenv('IE22627_DB_PORT')?:'3306';
$root=new PDO("mysql:host=$host;port=$port;charset=utf8mb4",getenv('IE22627_DB_USER')?:'root',getenv('IE22627_DB_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$root->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");putenv('IE22627_DB_NAME='.$name);
require_once __DIR__.'/catalog-fixture.php';
define('IE22627_LIBRARY_ONLY',true);require_once __DIR__.'/../api/data.php';require_once __DIR__.'/../api/enrollments.php';require_once __DIR__.'/../api/attendance.php';require_once __DIR__.'/../database/local-access.php';
$db=db();$schema=preg_replace('/CREATE DATABASE IF NOT EXISTS ie_22627.*?;\s*USE ie_22627;/s','',file_get_contents(__DIR__.'/../database/schema.sql'));$db->exec($schema);replaceData($db,seedData());seedLocalAccess($db);
$sections=[['s-1a','g-1'],['s-1b','g-1'],['s-2a','g-2'],['s-3a','g-3'],['s-4a','g-4']];
// Capacidad amplia SOLO en esta base de carga para alojar el volumen ficticio y las matrículas de la prueba.
run($db,"UPDATE sections SET capacity=400");
$t0=microtime(true);
for($i=1;$i<=$students;$i++){
    $code=sprintf('CARGA-%04d',$i);
    $s=saveStudent($db,['code'=>$code,'document_type'=>'Otro','document_number'=>'FICTICIO-'.$code,'first_name'=>'Persona ficticia','last_name'=>sprintf('Carga %04d',$i),'birth_date'=>'2012-02-10','sex'=>'No especificado','status'=>'Activo','guardians'=>[['name'=>'Tutor ficticio '.$code,'relationship'=>'Tutor','email'=>'tutor@example.invalid','is_primary'=>true]]],null);
    if($i<=(int)round($students*0.9)){[$sec,$grade]=$sections[$i%count($sections)];
        transaction($db,fn()=>createEnrollment($db,['year_id'=>'y-2026','grade_id'=>$grade,'section_id'=>$sec,'phase_id'=>'ph-1','student_id'=>$s['id'],'enrollment_date'=>'2026-03-09','enrollment_type'=>'Ingreso']));}
}
// Asistencia ficticia de marzo y abril: todas las celdas editables de cada hoja.
$cells=0;$states=['A','A','A','A','A','A','T','F'];
foreach($sections as [$sec]){
    foreach([3,4] as $month){
        $sheet=attendanceSheet($db,['year_id'=>'y-2026','section_id'=>$sec,'month'=>$month]);
        $changes=[];
        foreach($sheet['students'] as $k=>$st)foreach($sheet['days'] as $n=>$d)if(!isset($st['locked'][$d['date']])&&empty($d['weekend'])&&($d['reason']??'')==='')$changes[]=['student_id'=>$st['id'],'date'=>$d['date'],'state'=>$states[($k+$n)%count($states)]];
        if($changes){saveAttendance($db,['year_id'=>'y-2026','section_id'=>$sec,'month'=>$month,'version'=>(int)($sheet['month']['version']??0),'changes'=>$changes]);$cells+=count($changes);}
    }
}
// Cuentas ficticias de carga: contraseña aleatoria generada aquí, entregada solo al proceso de prueba (no se guarda en archivos).
$secret='Carga-'.bin2hex(random_bytes(9));$accounts=[];
for($u=1;$u<=$users;$u++){
    $role=$u<=2?'administrador':($u<=6?'docente':'secretaria');
    $id=sprintf('carga-u%02d',$u);$username=sprintf('carga.%02d',$u);
    run($db,'INSERT INTO local_users(id,username,display_name,password_hash,role) VALUES(?,?,?,?,?)',[$id,$username,'Usuario ficticio de carga '.$u,password_hash($secret,PASSWORD_DEFAULT),$role]);
    if($role==='docente'){$sec=$sections[($u-3)%count($sections)][0];run($db,"INSERT INTO user_scopes(user_id,year_id,section_id) VALUES(?,'y-2026',?)",[$id,$sec]);}
    if($role==='secretaria')foreach($sections as [$sec])run($db,"INSERT INTO user_scopes(user_id,year_id,section_id) VALUES(?,'y-2026',?)",[$id,$sec]);
    $accounts[]=['username'=>$username,'role'=>$role,'section'=>$role==='docente'?$sec:null];
}
$volume=[];foreach(['students','enrollments','attendance_records','payments','local_users','sections'] as $t)$volume[$t]=(int)one($db,"SELECT COUNT(*) n FROM `$t`")['n'];
echo json_encode(['database'=>$name,'secret'=>$secret,'accounts'=>$accounts,'volume'=>$volume,'attendance_cells'=>$cells,'seconds'=>round(microtime(true)-$t0,1)],JSON_UNESCAPED_UNICODE);
