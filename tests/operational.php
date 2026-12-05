<?php
// Included by integration.php. All records and credentials are isolated fixtures.
login();
run($db,"UPDATE sections SET capacity=30 WHERE id='s-1a'");
$scopeStudent=http('students',[],fixture('AMBITO'),'POST',201);
http('enrollments',[],['year_id'=>'y-2026','grade_id'=>'g-1','section_id'=>'s-1a','phase_id'=>'ph-1','student_id'=>$scopeStudent['id'],'enrollment_date'=>'2026-06-01','enrollment_type'=>'Ingreso'],'POST',201);
$readonly=['username'=>'lectura.test','display_name'=>'Lectura restringida','role'=>'consulta','active'=>1,'password'=>'LecturaPruebasSantaAna!','scopes'=>[['year_id'=>'y-2026','section_id'=>'s-1a']]];
$reader=http('accounts',[],$readonly);$accountId=$reader['id'];
http('accounts',[],[...$readonly,'display_name'=>'Colisión'],'POST',409);
check(one($db,'SELECT display_name FROM local_users WHERE id=?',[$accountId])['display_name']==='Lectura restringida','Colisión de usuario no modifica otra cuenta');
login('lectura.test','LecturaPruebasSantaAna!');$readerCookie=$cookie;$readerCsrf=$csrf;
$limited=endpointHttp($base.'data.php');check(!$limited['staff']&&!$limited['assignments']&&count($limited['grades'])===1&&count($limited['grades'][0]['sections'])===1,'Lectura limitada no recibe personal ni secciones ajenas');
foreach(['accounts','audit','rooms','payrolls','payroll-inbox','transfers','continuity'] as $r)http($r,[],null,'GET',403);
foreach(['students','enrollments','attendance','attendance-close','year-plan','vacancies','academic-status'] as $r)http($r,[],[],'POST',403);
endpointHttp($base.'data.php',fetchData($db),'PUT',403);
http('attendance',['year_id'=>'y-2026','section_id'=>'s-1b','month'=>3],null,'GET',403);
http('enrollments',['year'=>'y-2026','section'=>'s-1b'],null,'GET',403);
http('students',['id'=>$s2['id']],null,'GET',403);
check(true,'Consulta rechaza escrituras, guardado global, recursos sensibles y solicitudes directas a otra sección');
$visible=http('students');foreach($visible['items'] as $item){check(!isset($item['document_number'])&&!isset($item['disability'])&&!isset($item['birth_date']),'Lista de consulta limita datos personales');}
$report=http('enrollments',['size'=>100]);foreach($report['items'] as $item)if($item['section_id']!=='s-1a'||isset($item['guardian_id'])||isset($item['observations']))throw new RuntimeException('Fuga en exportación');
check(true,'Datos de exportación y paginación quedan limitados por el servidor');
login();$adminCookie=$cookie;$adminCsrf=$csrf;
http('accounts',['id'=>$accountId],[...$readonly,'scopes'=>[]],'PATCH');
$cookie=$readerCookie;$csrf=$readerCsrf;http('catalogs',[],null,'GET',401);check(true,'Cambio de ámbitos revoca una sesión ya emitida');
login('lectura.test','LecturaPruebasSantaAna!');check(http('students')['total']===0,'Cuenta sin ámbitos no obtiene alumnos');
$readerCookie=$cookie;$readerCsrf=$csrf;$cookie=$adminCookie;$csrf=$adminCsrf;
http('accounts',['id'=>$accountId],[...$readonly,'password'=>'OtraClavePruebasSantaAna!'],'PATCH');$cookie=$readerCookie;$csrf=$readerCsrf;http('catalogs',[],null,'GET',401);
http('session',[],['username'=>'lectura.test','password'=>'LecturaPruebasSantaAna!'],'POST',401);check(true,'Restablecer contraseña revoca sesiones e invalida la clave anterior');
login('lectura.test','OtraClavePruebasSantaAna!');$readerCookie=$cookie;$readerCsrf=$csrf;$cookie=$adminCookie;$csrf=$adminCsrf;
http('accounts',['id'=>$accountId],[...$readonly,'password'=>'','active'=>0],'PATCH');$cookie=$readerCookie;$csrf=$readerCsrf;http('catalogs',[],null,'GET',401);check(true,'Desactivar cuenta revoca el acceso sin depender del navegador');
login('docente.test','DocentePruebasSantaAna!');$context=['year_id'=>'y-2026','section_id'=>'s-1a','month'=>6];$teacher=http('attendance',$context);
http('students',[],null,'GET',403);http('attendance',['year_id'=>'y-2026','section_id'=>'s-1b','month'=>6],null,'GET',403);http('attendance-close',[],[...$context,'changes'=>[]],'POST',403);
$teacher=http('attendance',[],[...$context,'version'=>$teacher['month']['version']??0,'changes'=>[]]);check(true,'Docente registra en su sección, sin ficha privada ni cierre implícito');
login();$teacherUser=one($db,"SELECT id FROM local_users WHERE username='docente.test'");
http('accounts',['id'=>$teacherUser['id']],['username'=>'docente.test','display_name'=>'Docente de pruebas','role'=>'docente','active'=>1,'close_attendance'=>true,'scopes'=>[['year_id'=>'y-2026','section_id'=>'s-1a']]],'PATCH');
login('docente.test','DocentePruebasSantaAna!');$changes=[];foreach($teacher['students'] as $s)foreach($teacher['days'] as $d)if(!isset($s['locked'][$d['date']]))$changes[]=['student_id'=>$s['id'],'date'=>$d['date'],'state'=>'A'];
$teacher=http('attendance-close',[],[...$context,'version'=>$teacher['month']['version'],'changes'=>$changes]);check($teacher['status']==='Cerrado','Cierre mensual disponible solo tras concesión específica');
$overview=http('attendance-summary',['year_id'=>'y-2026','section_id'=>'s-1a']);check(array_values(array_filter($overview,fn($m)=>$m['month']===6))[0]['status']==='Cerrado','Resumen mensual refleja estado cerrado y conserva la hoja para PDF');
login('secretaria.test','SecretariaPruebaSantaAna!');http('rooms',[],null,'GET',403);http('attendance',[],null,'GET',403);http('enrollments',[],['year_id'=>'y-2026','section_id'=>'s-1b','student_id'=>$s2['id']],'POST',403);
$secretaryStudent=http('students',[],fixture('SECRETARIA'),'POST',201);check($secretaryStudent['code']==='TEST-SECRETARIA','Secretaría crea ficha propia pendiente de matrícula');
login('emisor.demo','EmisorSantaAna!');http('students',[],null,'GET',403);http('attendance',[],null,'GET',403);http('accounts',[],null,'GET',403);check(true,'Emisor carece de acceso general a fichas, asistencia y cuentas');
// Scope a receptor to another section; even an existing delivery ID must be denied.
run($db,"DELETE FROM user_scopes WHERE user_id='local-receptor'");run($db,"INSERT INTO user_scopes VALUES('local-receptor','y-2026','s-1a')");
login('receptor.demo','ReceptorSantaAna!');$deliveredPayroll=one($db,"SELECT p.id FROM payrolls p JOIN payroll_deliveries d ON d.payroll_id=p.id WHERE p.section_id='s-1b' LIMIT 1");http('payroll-inbox',['id'=>$deliveredPayroll['id']],null,'GET',403);check(http('payroll-inbox')['total']===0,'Receptor solo ve versiones recibidas correspondientes a su ámbito');
login();
// Annual planning: preserve legacy 2026 values and modify a separate year only.
$before=http('vacancies',['year_id'=>'y-2026']);$future=http('vacancies',[],['year_id'=>'test-2027','items'=>[['grade_id'=>'g-1','regular'=>23,'special'=>2]]]);
check((int)$future[0]['regular']===23&&http('vacancies',['year_id'=>'y-2026'])===$before,'Vacantes 2027 persisten sin modificar 2026');
foreach([-1,1.5,'dos'] as $n)http('vacancies',[],['year_id'=>'test-2027','items'=>[['grade_id'=>'g-1','regular'=>$n,'special'=>0]]],'POST',422);check(true,'Vacantes rechazan negativos, decimales y texto en el servidor');
$newRoom=http('rooms',[],['code'=>'OPERATIVO','name'=>'Laboratorio','type'=>'Aula','site_id'=>'ie-1','capacity'=>40,'status'=>'Activo','location'=>'Pabellón B, piso 2','surface_m2'=>54.5,'physical_condition'=>'Regular']);
$newRoom=http('rooms',['id'=>$newRoom['id']],[...$newRoom,'physical_condition'=>'Bueno'],'PATCH');check($newRoom['location']==='Pabellón B, piso 2'&&(float)$newRoom['surface_m2']===54.5,'Ambiente conserva ubicación, superficie y condición física separada del estado');
$futureTurn=http('shifts',[],['year_id'=>'test-2027','name'=>'Plan 2027','start_time'=>'08:00','end_time'=>'12:00','status'=>'Activo']);
$plan=['year_id'=>'test-2027','work_days'=>[1,2,3,4],'pedagogical_minutes'=>45,'slots'=>[
 ['weekday'=>1,'shift_id'=>$futureTurn['id'],'kind'=>'Clase','start_time'=>'08:00','end_time'=>'09:30'],
 ['weekday'=>1,'shift_id'=>$futureTurn['id'],'kind'=>'Recreo','start_time'=>'09:30','end_time'=>'10:00'],
 ['weekday'=>1,'shift_id'=>$futureTurn['id'],'kind'=>'Clase','start_time'=>'10:00','end_time'=>'11:30']]];
$oldPlan=http('year-plan',['year_id'=>'y-2026']);http('year-plan',[],$plan);check(http('year-plan',['year_id'=>'test-2027'])['work_days']===[1,2,3,4]&&http('year-plan',['year_id'=>'y-2026'])===$oldPlan,'Días y franjas de 2027 persisten sin modificar el calendario 2026');
http('year-plan',[],[...$plan,'slots'=>[...$plan['slots'],['weekday'=>1,'shift_id'=>$futureTurn['id'],'kind'=>'Clase','start_time'=>'09:00','end_time'=>'09:45']]],'POST',409);
http('year-plan',[],[...$plan,'slots'=>[['weekday'=>1,'shift_id'=>$futureTurn['id'],'kind'=>'Clase','start_time'=>'07:00','end_time'=>'08:30']]],'POST',409);check(true,'Franjas rechazan cruces y horas fuera del turno');
http('section-catalogs',[],['year_id'=>'test-2027','section_id'=>'s-2a','shift_id'=>$futureTurn['id'],'room_id'=>'']);
run($db,"INSERT INTO courses(id,section_id,course_name,hours,sort_order) VALUES('operational-course','s-2a','Matemática',2,0)");
run($db,"UPDATE courses SET code='TEST-OPER' WHERE id='operational-course'");
$db->exec($schema);
$lesson=['year_id'=>'test-2027','grade_id'=>'g-2','section_id'=>'s-2a','staff_id'=>'st-2','area_name'=>'Matemática','weekday'=>1,'start_time'=>'08:00','end_time'=>'09:30'];
http('schedule',[],$lesson);http('schedule',[],[...$lesson,'start_time'=>'09:00','end_time'=>'10:30'],'POST',409);check(true,'Una clase puede ocupar varias franjas y no invadir un recreo');
// A period crossing December has actual calendar years in days and overview.
run($db,"INSERT INTO school_years SELECT 'cross-year',2028,'2028-11-01','2029-02-28','2028-11-30',evaluation_type,0,80,shift_name,pedagogical_hours,'Activo' FROM school_years WHERE id='y-2026'");
$cross=http('attendance-summary',['year_id'=>'cross-year','section_id'=>'s-1a']);$feb=http('attendance',['year_id'=>'cross-year','section_id'=>'s-1a','month'=>2]);
check(array_column($cross,'calendar_year')===[2028,2028,2029,2029]&&$feb['days'][0]['date']==='2029-02-01','Resumen y hoja identifican el año real al cruzar diciembre');
endpointHttp($base.'data.php',['action'=>'reset'],'POST',403);check(true,'Restauración demo deshabilitada también para Administración');
$audit=http('audit');$encoded=json_encode($audit);check($audit['total']>0&&!str_contains($encoded,'password')&&!str_contains($encoded,'csrf')&&!str_contains($encoded,'PruebasSantaAna!'),'Bitácora restringida registra acciones sin contraseñas, tokens ni fichas');
for($attempt=0;$attempt<10;$attempt++)http('session',[],['username'=>'no-existe','password'=>'incorrecta'],'POST',401);
http('session',[],['username'=>'no-existe','password'=>'incorrecta'],'POST',429);check(true,'Intentos de ingreso repetidos quedan limitados por cuenta e IP');
// Clear only isolated fixture rate buckets before leaving the suite authenticated.
run($db,'DELETE FROM login_attempts');login();
