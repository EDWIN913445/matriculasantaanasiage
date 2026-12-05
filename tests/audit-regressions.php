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
require_once __DIR__.'/../api/Infrastructure/InMemory/RepositoriosMemoria.php';
$failures=[];
function auditCase(string $id,callable $f):void{global $failures;try{$f();echo "AUDITORÍA OK $id\n";}catch(Throwable $e){$failures[$id]=$e->getMessage();echo "AUDITORÍA FALLO $id: ".$e->getMessage()."\n";}}
function expectRule(callable $f):void{try{$f();}catch(\IE22627\Domain\Shared\ReglaNegocioError){return;}throw new RuntimeException('Se aceptó una operación que debía rechazarse');}
function exportStatus(string $kind,string $format,string $enrollment,int $expected):void{
 global $base,$cookie;
 $ch=curl_init($base.'school.php?'.http_build_query(['resource'=>'exports','kind'=>$kind,'format'=>$format,'enrollment_id'=>$enrollment]));
 curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIE=>$cookie]);$body=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 if($status!==$expected)throw new RuntimeException("$kind/$format esperado $expected recibido $status");
 if($expected===200&&strlen($body)<20)throw new RuntimeException('Exportación vacía');
}
try{
 for($i=0;$i<40;$i++){$c=@fsockopen('127.0.0.1',(int)explode(':',$address)[1]);if($c){fclose($c);break;}usleep(100000);}
 login();
 $student=http('students',[],fixture('AUDIT'),'POST',201);
 $en=http('enrollments',[],['year_id'=>'y-2026','student_id'=>$student['id'],'grade_id'=>'g-1','section_id'=>'s-1a','phase_id'=>'ph-1','enrollment_date'=>'2026-11-20','enrollment_type'=>'Ingreso'],'POST',201);
 $eid=$en['id'];
 run($db,"UPDATE payments SET status='CONFIRMADO',method='Yape',operation_code='AUDIT-PAGO',amount=1 WHERE enrollment_id=?",[$eid]);
 $account=http('accounts',[],['username'=>'audit.student','display_name'=>'Estudiante ficticio','role'=>'estudiante','active'=>1,'password'=>'Auditoria-Pruebas-2026!','student_id'=>$student['id']]);
 foreach(['schedule','my-schedule'] as $kind){
  $kind==='schedule'?login():login('audit.student','Auditoria-Pruebas-2026!');
  foreach(['Activo','Retirado','Trasladado','Fallecido'] as $state)foreach(['CONFIRMADO','PENDIENTE'] as $payment){
   run($db,'UPDATE enrollments SET status=? WHERE id=?',[$state,$eid]);run($db,'UPDATE payments SET status=? WHERE enrollment_id=?',[$payment,$eid]);
   foreach(['pdf','xlsx','csv'] as $format)auditCase("A-$kind-$state-$payment-$format",fn()=>exportStatus($kind,$format,$eid,$state==='Activo'&&$payment==='CONFIRMADO'?200:409));
  }
 }
 login();run($db,"UPDATE enrollments SET status='Activo' WHERE id=?",[$eid]);run($db,"UPDATE payments SET status='CONFIRMADO' WHERE enrollment_id=?",[$eid]);
 auditCase('B-migración-con-estudiante',function()use($db,$schema){$before=rows($db,'SELECT * FROM local_users ORDER BY id');$links=rows($db,'SELECT * FROM student_accounts');$db->exec($schema);$db->exec($schema);if($before!==rows($db,'SELECT * FROM local_users ORDER BY id')||$links!==rows($db,'SELECT * FROM student_accounts'))throw new RuntimeException('Se alteraron las cuentas o sus vínculos');});
 auditCase('C-diez-minutos',fn()=>expectRule(fn()=>\IE22627\Domain\Horario\ReglasHorario::exigirHorasPedagogicas(0,10,2,45)));
 auditCase('C-oferta-incompleta',function(){[$available]=\IE22627\Domain\Inscripcion\ReglasInscripcion::disponibilidad(['status'=>'Activo','hours'=>2,'pedagogical_minutes'=>45,'code'=>'PRUEBA'],[['weekday'=>1,'start_time'=>'08:00:00','end_time'=>'08:10:00','staff_status'=>'Activo']]);if($available)throw new RuntimeException('Oferta de 10/90 minutos habilitada');});
 foreach([0,1,2] as $count){
  $area='Legado-'.$count;
  for($i=0;$i<$count;$i++)run($db,'INSERT INTO courses(id,section_id,course_name,hours,sort_order) VALUES(?,?,?,?,?)',["audit-c-$count-$i",'s-1a',$area,1,80+$i]);
  run($db,'INSERT INTO schedule_blocks(id,year_id,staff_id,section_id,area_name,weekday,start_time,end_time) VALUES(?,?,?,?,?,?,?,?)',["audit-b-$count",'y-2026','st-1','s-1a',$area,5,'11:00','11:45']);
  auditCase("D-candidatos-$count",function()use($db,$schema,$count){preg_match('/UPDATE schedule_blocks b SET b.course_id=.*?;/s',$schema,$match);$db->exec($match[0]);$actual=one($db,'SELECT course_id FROM schedule_blocks WHERE id=?',["audit-b-$count"])['course_id'];if($actual!==($count===1?'audit-c-1-0':null))throw new RuntimeException('Vinculación arbitraria: '.$actual);});
 }
 auditCase('E-alta-sin-curso',function(){
  $h=new \IE22627\Infrastructure\InMemory\HorarioMemoria(['doc'],['s|Área'],['y|s'=>['id'=>'t','start_time'=>'07:00:00','end_time'=>'13:00:00']]);
  $y=new \IE22627\Infrastructure\InMemory\AniosMemoria(['y'=>['status_name'=>'Activo']]);
  $s=new \IE22627\Infrastructure\InMemory\SeccionesMemoria(['s'=>['id'=>'s','grade_id'=>'g','capacity'=>10,'section_status'=>'Activo','grade_status'=>'Activo']]);
  expectRule(fn()=>(new \IE22627\Application\UseCases\ProgramarBloqueHorario($h,$y,$s))->ejecutar(['year_id'=>'y','section_id'=>'s','grade_id'=>'g','staff_id'=>'doc','area_name'=>'Área','weekday'=>1,'start_time'=>'08:00','end_time'=>'08:45']));
 });
 auditCase('F-turno-provisional-no-confirmado',function()use($eid){$view=http('enrollment-online',['enrollment_id'=>$eid]);if($view['can_register_courses'])throw new RuntimeException('Se habilita inscripción sin elección explícita');});
 auditCase('G-código-global',function()use($base){$data=endpointHttp($base.'data.php');$n=0;foreach($data['grades'] as &$g)foreach($g['sections'] as &$s)foreach($s['courses'] as &$c){if($c['id']==='c-1'){$c['code']='DUP-AUDIT';$n++;}if($c['id']==='c-4'){$c['code']='dup-audit';$n++;}}unset($g,$s,$c);if($n!==2)throw new RuntimeException('Fixture de cursos incorrecta');endpointHttp($base.'data.php',$data,'PUT',409);});
 auditCase('H-contacto-obligatorio',function(){ $v=fixture('SIN-CONTACTO');unset($v['guardians'][0]['email']);http('students',[],$v,'POST',422);});
 auditCase('I-rechazo-auditado',function()use($db,$eid){$before=(int)one($db,'SELECT COUNT(*) n FROM payment_events')['n'];http('payment-confirm',[],['enrollment_id'=>$eid,'action'=>'confirm','verified_payer_name'=>'Pagador Ficticio','verified_amount'=>'1.00'],'POST',409);$events=rows($db,'SELECT * FROM payment_events ORDER BY id DESC LIMIT 1');if((int)one($db,'SELECT COUNT(*) n FROM payment_events')['n']!==$before+1||($events[0]['result']??'')!=='RECHAZO')throw new RuntimeException('Rechazo sin evidencia durable');});
 require __DIR__.'/audit-acceptance.php';
}finally{proc_terminate($process);proc_close($process);}
echo 'Base ficticia: '.$name."\n";echo 'Hallazgos pendientes: '.count($failures)."\n";
exit($failures?1:0);
