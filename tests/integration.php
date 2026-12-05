<?php
declare(strict_types=1);
// Creates an isolated database. Never drops/truncates a database or existing table.
if(PHP_SAPI!=='cli')exit;
putenv('IE22627_ENV=test');
require_once __DIR__.'/../api/config.php';
$name='ie22627_test_'.date('Ymd_His').'_'.bin2hex(random_bytes(2));
$host=getenv('IE22627_DB_HOST')?:'127.0.0.1';$port=getenv('IE22627_DB_PORT')?:'3306';
$root=new PDO("mysql:host=$host;port=$port;charset=utf8mb4",getenv('IE22627_DB_USER')?:'root',getenv('IE22627_DB_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$root->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");putenv('IE22627_DB_NAME='.$name);
require_once __DIR__.'/catalog-fixture.php';
define('IE22627_LIBRARY_ONLY',true);require_once __DIR__.'/../api/data.php';require_once __DIR__.'/../api/attendance.php';
$db=db();$schema=preg_replace('/CREATE DATABASE IF NOT EXISTS ie_22627.*?;\s*USE ie_22627;/s','',file_get_contents(__DIR__.'/../database/schema.sql'));
$db->exec($schema);$db->exec($schema);replaceData($db,seedData());
require_once __DIR__.'/../database/local-access.php';seedLocalAccess($db);seedLocalAccess($db);
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$address=stream_socket_get_name($socket,false);fclose($socket);
$log=__DIR__.'/http-test.log';$process=proc_open([PHP_BINARY,'-S',$address,'-t',dirname(__DIR__)],[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes);
if(!is_resource($process))throw new RuntimeException('No se pudo iniciar el servidor de prueba.');
$base='http://'.$address.'/api/';$checks=0;$cookie='';$csrf='';
function check(bool $condition,string $label): void {global $checks;if(!$condition)throw new RuntimeException('FALLO: '.$label);$checks++;echo "OK $checks · $label\n";}
function http(string $resource,array $query=[],?array $body=null,string $method='POST',int $status=200): array {
    global $base;return endpointHttp($base.'school.php?'.http_build_query(['resource'=>$resource,...$query]),$body,$method,$status);
}
function endpointHttp(string $url,?array $body=null,string $method='POST',int $status=200): array {
    global $cookie,$csrf;
    $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15]);
    curl_setopt($ch,CURLOPT_COOKIE,$cookie);
    curl_setopt($ch,CURLOPT_HEADERFUNCTION,function($ch,$line)use(&$cookie){if(preg_match('/^Set-Cookie: (IE22627SESSION=[^;]+)/i',$line,$m))$cookie=$m[1];return strlen($line);});
    if($body!==null)curl_setopt_array($ch,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-CSRF-Token: '.$csrf],CURLOPT_POSTFIELDS=>json_encode($body)]);
    $raw=curl_exec($ch);$actual=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);$result=json_decode($raw?:'',true);
    if($actual!==$status||!is_array($result))throw new RuntimeException("HTTP $url: esperado $status, recibido $actual: $raw");return $result;
}
function login(string $username='admin.test',string $password='AdminPruebasSantaAna!'): void {global $csrf;$s=http('session',[],['username'=>$username,'password'=>$password]);$csrf=$s['csrf'];}
function fixture(string $n): array {return ['code'=>'TEST-'.$n,'document_type'=>'Otro','document_number'=>'FICTICIO-'.$n,'first_name'=>'Persona ficticia','last_name'=>'Prueba '.$n,'birth_date'=>'2019-02-10','sex'=>'No especificado','status'=>'Activo','guardians'=>[['name'=>'Tutor ficticio '.$n,'relationship'=>'Tutor','email'=>'tutor@example.invalid','is_primary'=>true]]];}
try {
    for($i=0;$i<30;$i++){ $c=@fsockopen(explode(':',$address)[0],(int)explode(':',$address)[1]);if($c){fclose($c);break;}usleep(100000); }
    check(count(calendarDays(2024,2))===29&&count(calendarDays(2025,2))===28&&count(calendarDays(2026,4))===30,'Días de febrero bisiesto, febrero regular y abril');
    check(calendarDays(2026,3)[0]['weekend']&& !calendarDays(2026,3)[1]['weekend'],'Fines de semana calculados correctamente');
    require __DIR__.'/access-regressions.php';
    http('payrolls',[],null,'GET',401);http('payroll-inbox',[],null,'GET',401);http('payroll-send',[],['payroll_id'=>'x','version'=>1],'POST',401);check(true,'Nóminas y envíos rechazan sesiones anónimas');
    http('session',[],['username'=>'emisor.demo','password'=>'incorrecta'],'POST',401);login();check(true,'Acceso local verifica contraseña e inicia sesión');
    $s1=http('students',[],fixture('A'),'POST',201);$s2=http('students',[],fixture('B'),'POST',201);$s3=http('students',[],fixture('C'),'POST',201);
    check(count($s1['guardians'])===1&&$s1['version']===1,'Alta transaccional de estudiante y representante');
    http('students',[],[...fixture('X'),'code'=>'TEST-A'],'POST',409);check(true,'Código de estudiante duplicado rechazado');
    http('students',[],[...fixture('X'),'document_number'=>'FICTICIO-A'],'POST',409);check(true,'Documento duplicado rechazado');
    http('students',[],[...fixture('D'),'document_type'=>'DNI','document_number'=>'123'],'POST',422);check(true,'DNI inválido rechazado');
    $edited=http('students',['id'=>$s1['id']],[...$s1,'additional_info'=>'Edición ficticia'],'PATCH');http('students',['id'=>$s1['id']],$s1,'PATCH',409);$s1=$edited;check(true,'Edición obsoleta de ficha rechazada');
    $payload=['year_id'=>'y-2026','grade_id'=>'g-1','section_id'=>'s-1a','phase_id'=>'ph-1','enrollment_date'=>'2026-03-09','enrollment_type'=>'Ingreso'];
    $e1=http('enrollments',[],[...$payload,'student_id'=>$s1['id']],'POST',201);
    http('enrollments',[],[...$payload,'student_id'=>$s1['id']],'POST',409);check(true,'Matrícula anual duplicada rechazada');
    run($db,'UPDATE sections SET capacity=1 WHERE id=?',['s-1a']);http('enrollments',[],[...$payload,'student_id'=>$s2['id']],'POST',409);check(true,'Sección llena rechazada por el servidor');
    http('enrollments',[],[...$payload,'year_id'=>'y-2025','student_id'=>$s2['id']],'POST',403);check(true,'Año cerrado rechazado por guard de seguridad');
    http('academic-status',[],['kind'=>'section','id'=>'s-1b','status'=>'Cerrado']);http('enrollments',[],[...$payload,'section_id'=>'s-1b','student_id'=>$s2['id']],'POST',409);check(true,'Sección cerrada rechazada');
    http('academic-status',[],['kind'=>'section','id'=>'s-1b','status'=>'Activo']);http('academic-status',[],['kind'=>'grade','id'=>'g-1','status'=>'Inactivo']);http('enrollments',[],[...$payload,'section_id'=>'s-1b','student_id'=>$s2['id']],'POST',409);check(true,'Grado inactivo rechazado');http('academic-status',[],['kind'=>'grade','id'=>'g-1','status'=>'Activo']);
    $e2=http('enrollments',[],[...$payload,'section_id'=>'s-1b','student_id'=>$s2['id']],'POST',201);run($db,'UPDATE sections SET capacity=1 WHERE id=?',['s-1b']);
    $change=['enrollment_id'=>$e1['id'],'section_id'=>'s-1a','date'=>'2026-04-01','resolution'=>'PRUEBA'];http('section-changes',[],$change,'POST',409);check(true,'Cambio a la misma sección rechazado');
    http('section-changes',[],[...$change,'section_id'=>'s-1b'],'POST',409);check(true,'Cambio a sección llena rechazado');
    run($db,'UPDATE sections SET capacity=3 WHERE id=?',['s-1b']);http('section-changes',[],[...$change,'section_id'=>'s-1b'],'POST',201);check(one($db,'SELECT section_id FROM enrollments WHERE id=?',[$e1['id']])['section_id']==='s-1b','Cambio actualiza matrícula e historial');
    $data=fetchData($db);replaceData($db,$data);check((int)one($db,'SELECT COUNT(*) n FROM enrollments')['n']===2,'Guardado administrativo conserva matrículas y referencias');
    $data['grades'][0]['sections'][1]['capacity']=1;try{replaceData($db,$data);check(false,'Aforo inferior');}catch(DomainError){check(true,'Administración impide reducir aforo por debajo de ocupación');}
    // Add a future year and phase only to the isolated fixture database.
    run($db,"INSERT INTO school_years SELECT 'test-2027',2027,'2027-03-01','2027-12-20','2027-04-30',evaluation_type,0,180,shift_name,pedagogical_hours,'Activo' FROM school_years WHERE id='y-2026'");
    run($db,"INSERT INTO phases(id,code,description,from_date,to_date,attendance,status_name) VALUES('test-phase','TEST','Fase ficticia 2027','2027-03-01','2027-12-20',1,'Activo')");
    $mass=['source'=>'y-2026','year_id'=>'test-2027','grade_id'=>'g-2','section_id'=>'s-2a','phase_id'=>'test-phase','enrollment_date'=>'2027-03-01','student_ids'=>[$s1['id'],$s2['id'],$s3['id']]];
    $r=http('continuity',[],$mass,'POST',201);check($r['results'][0]['ok']&&$r['results'][1]['ok']&&!$r['results'][2]['ok'],'Continuidad informa éxito y error individual sin matrícula de origen');
    $r=http('continuity',[],$mass,'POST',201);check(count(array_filter($r['results'],fn($x)=>$x['ok']))===0,'Repetir continuidad no duplica matrículas');
    $r=http('continuity',['source'=>'y-2026','target'=>'test-2027']);check($r['items'][0]['eligibility']==='Ya matriculado','Elegibilidad indica estudiantes ya matriculados');
    $pay=['year_id'=>'y-2026','grade_id'=>'g-1','section_id'=>'s-1b','type'=>'Regular','responsible'=>'Responsable ficticio','resolution'=>'R-TEST','date'=>'2026-04-01'];
    $p=http('payrolls',[],$pay,'POST',201);check(count($p['students'])===2&&$p['version']===1,'Nómina persiste instantánea de estudiantes');
    require __DIR__.'/stage3.php';
    http('payrolls',[],$pay,'POST',409);$p2=http('payrolls',[],[...$pay,'expected_version'=>1],'POST',201);check($p2['version']===2,'Regenerar nómina requiere confirmación de versión');
    $sheetQ=['year_id'=>'y-2026','section_id'=>'s-1b','month'=>3];$sheet=http('attendance',$sheetQ);check(count($sheet['students'])===1,'Asistencia de marzo conserva la sección histórica anterior al cambio');
    http('non-teaching-days',[],['year_id'=>'y-2026','date'=>'2026-03-10','reason'=>'Jornada ficticia'],'POST',201);$sheet=http('attendance',$sheetQ);check($sheet['students'][0]['locked']['2026-03-10']==='NA','Día no lectivo bloqueado');
    http('attendance',[],[...$sheetQ,'version'=>0,'changes'=>[['student_id'=>$s2['id'],'date'=>'2026-03-10','state'=>'A']]],'POST',409);check(true,'API rechaza escribir día no lectivo');
    http('attendance-close',[],[...$sheetQ,'version'=>0,'changes'=>[]],'POST',409);check(true,'Cierre incompleto revierte toda la transacción');
    $changes=[];foreach($sheet['students'] as $s)foreach($sheet['days'] as $day)if(!isset($s['locked'][$day['date']]))$changes[]=['student_id'=>$s['id'],'date'=>$day['date'],'state'=>'A'];
    $saved=http('attendance',[],[...$sheetQ,'version'=>0,'changes'=>$changes]);check($saved['status']==='Pendiente de cierre','Guardado completo queda pendiente de cierre');
    http('attendance',[],[...$sheetQ,'version'=>0,'changes'=>[]],'POST',409);check(true,'Edición concurrente de asistencia rechazada');
    $closed=http('attendance-close',[],[...$sheetQ,'version'=>$saved['month']['version'],'changes'=>[]]);check($closed['status']==='Cerrado','Cierre de mes persistido');
    http('attendance',[],[...$sheetQ,'version'=>$closed['month']['version'],'changes'=>[]],'POST',409);check(true,'Mes cerrado de solo lectura en servidor');
    http('non-teaching-days',[],['year_id'=>'y-2026','date'=>'2026-03-11','reason'=>'No permitido'],'POST',409);check(true,'No se alteran días no lectivos de mes cerrado');
    run($db,"INSERT INTO external_institutions(id,code,name,department) VALUES('test-ie','TEST-IE','Institución ficticia','Ica')");
    $tr=http('transfers',[],['student_id'=>$s2['id'],'enrollment_id'=>$e2['id'],'institution_id'=>'test-ie','type'=>'Salida','date'=>'2026-04-02','resolution'=>'T-TEST','documents'=>['DNI','Ficha única de matrícula']],'POST',201);
    $td=http('transfers',['id'=>$tr['id']]);check($td['status']==='Aplicado'&&count($td['documents'])===2,'Traslado de salida persiste estado, documentos e historial');
    $sheet=http('attendance',['year_id'=>'y-2026','section_id'=>'s-1b','month'=>4]);$transferred=array_values(array_filter($sheet['students'],fn($s)=>$s['id']===$s2['id']))[0];check($transferred['locked']['2026-04-02']==='TR','Traslado determina estado especial a partir de su fecha');
    $still=http('payrolls',['id'=>$p['id']]);check(count($still['students'])===2,'Nómina histórica no cambia tras traslado');
    require __DIR__.'/regressions.php';
    $list=http('students',['search'=>'TEST','page'=>1,'size'=>2]);check($list['total']===4&&count($list['items'])===2,'Búsqueda y paginación desde servidor');
    http('students',['id'=>'missing'],null,'GET',404);check(true,'Recurso inexistente responde 404');
    http('students',[],['code'=>'incompleto'],'POST',422);check(true,'Validación de campos obligatorios responde 422');
    $c1=http('students',[],fixture('CONCURRENT-1'),'POST',201);$c2=http('students',[],fixture('CONCURRENT-2'),'POST',201);
    run($db,"UPDATE sections SET capacity=1 WHERE id='s-3a'");
    $workers=[];
    foreach([$c1,$c2] as $student){
        $v=[...$payload,'grade_id'=>'g-3','section_id'=>'s-3a','student_id'=>$student['id']];
        $p=proc_open([PHP_BINARY,__DIR__.'/enroll-worker.php',json_encode($v)],[0=>['pipe','r'],1=>['pipe','w'],2=>['file',$log,'a']],$wp);
        $workers[]=[$p,$wp];
    }
    $out=[];foreach($workers as [$p,$wp]){$out[]=json_decode(stream_get_contents($wp[1]),true);fclose($wp[0]);fclose($wp[1]);proc_close($p);}
    check(count(array_filter($out,fn($r)=>$r['ok']))===1,'Dos conexiones simultáneas no consumen la misma última vacante');
    check((int)one($db,"SELECT COUNT(*) n FROM enrollments WHERE section_id='s-3a' AND year_id='y-2026'")['n']===1,'Aforo conservado tras la carrera de matrícula');
    require __DIR__.'/operational.php';
    require __DIR__.'/completion.php';
    require __DIR__.'/online-enrollment.php';
    require __DIR__.'/corrections.php';
    echo "\n$checks comprobaciones correctas. Base aislada conservada: $name\n";
} finally {proc_terminate($process);proc_close($process);}
