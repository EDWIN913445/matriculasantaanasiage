<?php
declare(strict_types=1);
// Integración HTTP de las Fases 3 a 6: pagos por QR, portal del estudiante, elección de turno,
// inscripción a cursos, horario personal y vínculo horario-curso. Se incluye desde integration.php
// sobre la base aislada; todos los datos son ficticios y exclusivos de la prueba.
if(PHP_SAPI!=='cli')exit;

// --- Sin sesión, los recursos nuevos exigen autenticación.
$cookie='';$csrf='';
foreach(['payments','payment-settings','enrollment-online','schedule-links','portal'] as $r)http($r,['year_id'=>'y-2026'],null,'GET',401);
foreach(['payments','payment-confirm','payment-settings','enrollment-shift','course-registrations','portal-payment','portal-shift','portal-courses'] as $r)http($r,[],['x'=>1],'POST',401);
check(true,'Fases 3 a 6: los recursos nuevos rechazan sesiones anónimas');

// --- Escenario aislado: dos secciones del 1.º grado con turnos distintos y cursos propios.
login();
$morning=one($db,"SELECT shift_id FROM section_shifts WHERE section_id='s-1a' AND year_id='y-2026'")['shift_id'];
run($db,"INSERT INTO school_shifts(id,year_id,name,start_time,end_time,status) VALUES('oe-tarde','y-2026','Tarde OE','13:30','18:00','Activo')");
foreach([['s-oe1','OE1',5],['s-oe2','OE2',1]] as [$sid,$sectionName,$cap])run($db,"INSERT INTO sections(id,grade_id,level_name,grade_name,section_name,classroom,shift_name,phase_name,capacity,leader_name,sort_order) VALUES(?,?,?,?,?,?,?,?,?,?,?)",[$sid,'g-1','Secundaria','1.º grado',$sectionName,'Aula de prueba','Por turno','Regular',$cap,'Por confirmar',90]);
run($db,"INSERT INTO section_shifts(section_id,year_id,shift_id) VALUES('s-oe1','y-2026',?),('s-oe2','y-2026','oe-tarde')",[$morning]);
foreach([['c-oe1','Comunicación OE',2],['c-oe2','Matemática OE',1],['c-oe3','Arte OE',1]] as $i=>[$cid,$cname,$hours])run($db,'INSERT INTO courses(id,section_id,course_name,hours,sort_order) VALUES(?,?,?,?,?)',[$cid,'s-oe2',$cname,$hours,$i]);

run($db,"UPDATE courses SET code=CONCAT('TEST-',id) WHERE id IN ('c-oe1','c-oe2','c-oe3')");
$db->exec($schema);
// --- Fase 6: bloques vinculados al curso, horas pedagógicas, curso o docente inactivo y reporte.
$block=['year_id'=>'y-2026','staff_id'=>'st-1','section_id'=>'s-oe2','grade_id'=>'g-1','weekday'=>1];
$b1=http('schedule',[],[...$block,'course_id'=>'c-oe1','start_time'=>'14:00','end_time'=>'15:30']);
check($b1['course_id']==='c-oe1'&&$b1['area_name']==='Comunicación OE','Fase 6: el bloque queda vinculado al curso y conserva el nombre del área');
http('schedule',[],[...$block,'course_id'=>'c-oe1','weekday'=>2,'start_time'=>'14:00','end_time'=>'14:45'],'POST',409);
check(true,'Fase 6: un curso no supera sus horas pedagógicas semanales');
http('schedule',[],[...$block,'staff_id'=>'st-2','course_id'=>'c-oe2','start_time'=>'15:30','end_time'=>'16:15']);
http('schedule',[],[...$block,'staff_id'=>'st-2','course_id'=>'c-oe3','weekday'=>2,'start_time'=>'14:00','end_time'=>'14:45']);
check(true,'Fase 6: varios cursos y bloques semanales por sección');
http('schedule',[],[...$block,'staff_id'=>'st-2','course_id'=>'c-oe2','weekday'=>1,'start_time'=>'15:00','end_time'=>'15:45'],'POST',409);
check(true,'Fase 6: la sección no admite bloques superpuestos');
http('schedule',[],[...$block,'course_id'=>'c-1','start_time'=>'16:15','end_time'=>'17:00'],'POST',422);
check(true,'Fase 6: el curso debe pertenecer a la sección del bloque');
run($db,"UPDATE staff SET status_name='Inactivo' WHERE id='st-3'");
http('schedule',[],[...$block,'staff_id'=>'st-3','course_id'=>'c-oe2','weekday'=>3,'start_time'=>'14:00','end_time'=>'14:45'],'POST',422);
run($db,"UPDATE staff SET status_name='Activo' WHERE id='st-3'");
check(true,'Fase 6: un docente inactivo no recibe programación nueva');
run($db,"INSERT INTO schedule_blocks(id,year_id,staff_id,section_id,area_name,weekday,start_time,end_time) VALUES('oe-legacy','y-2026','st-2','s-oe1','Tutoría OE',5,'08:00','08:45'),('oe-legacy-2','y-2026','st-2','s-oe2','Matemática OE',4,'14:00','14:45')");
$db->exec($schema);
check(one($db,"SELECT course_id FROM schedule_blocks WHERE id='oe-legacy-2'")['course_id']==='c-oe2'&&one($db,"SELECT course_id FROM schedule_blocks WHERE id='oe-legacy'")['course_id']===null,'Fase 6: la migración vincula filas antiguas por nombre y conserva las que no coinciden');
$links=http('schedule-links',['year_id'=>'y-2026']);
$coverage=array_column($links['coverage'],null,'id');
check(in_array('oe-legacy',array_column($links['unlinked'],'id'),true)&&$coverage['c-oe1']['programmed_minutes']===90&&$coverage['c-oe1']['required_minutes']===90,'Fase 6: el reporte lista bloques sin curso y la cobertura de horas por curso');
run($db,"DELETE FROM schedule_blocks WHERE id='oe-legacy-2'");
run($db,"UPDATE courses SET status='Inactivo' WHERE id='c-oe3'");
http('schedule',[],[...$block,'staff_id'=>'st-2','course_id'=>'c-oe3','weekday'=>3,'start_time'=>'14:00','end_time'=>'14:45'],'POST',409);
check(one($db,"SELECT COUNT(*) n FROM schedule_blocks WHERE course_id='c-oe3'")['n']==1,'Fase 6: un curso inactivo conserva su historial y no admite programación nueva');

// --- Fase 3: pago pendiente al matricular, configuración, registro, confirmación y anulación.
$enrollStudent=function(string $n,string $section='s-oe1'){
    $s=http('students',[],fixture($n),'POST',201);
    return [$s,http('enrollments',[],['year_id'=>'y-2026','student_id'=>$s['id'],'grade_id'=>'g-1','section_id'=>$section,'phase_id'=>'ph-1','enrollment_date'=>'2026-11-20','enrollment_type'=>'Ingreso'],'POST',201)];
};
[$st1,$en1]=$enrollStudent('OE1');
$pay=http('payments',['year_id'=>'y-2026','search'=>'TEST-OE1']);
check($pay['total']===1&&$pay['items'][0]['status']==='PENDIENTE'&&$pay['items'][0]['operation_code']===null,'Fase 3: cada matrícula nace con su pago PENDIENTE');
http('payments',[],['enrollment_id'=>$en1['id'],'method'=>'Yape','operation_code'=>'OE-0001'],'POST',409);
check(http('payment-settings',['year_id'=>'y-2026'])['amount']===null,'Fase 3: sin importe ni QR configurados no se registran pagos (no hay importes por defecto)');
$qr='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
http('payment-settings',[],['year_id'=>'y-2026','amount'=>'0','qr_image'=>$qr],'POST',422);
http('payment-settings',[],['year_id'=>'y-2026','amount'=>'1.00','qr_image'=>'data:text/html;base64,PHNjcmlwdD4='],'POST',422);
$settings=http('payment-settings',[],['year_id'=>'y-2026','amount'=>'1.00','qr_image'=>$qr,'account_label'=>'Cuenta de prueba','instructions'=>'Importe ficticio de prueba','classes_start_date'=>'2026-12-17']);
check($settings['amount']==='1.00'&&$settings['classes_start_date']==='2026-12-17','Fase 3: Administración configura importe, QR e inicio de clases del año');
http('payments',[],['enrollment_id'=>$en1['id'],'method'=>'Efectivo','operation_code'=>'OE-0001'],'POST',422);
http('payments',[],['enrollment_id'=>$en1['id'],'method'=>'Yape','operation_code'=>'<b>'],'POST',422);
$p1=http('payments',[],['enrollment_id'=>$en1['id'],'method'=>'Yape','operation_code'=>'oe-0001']);
check($p1['status']==='PENDIENTE'&&$p1['operation_code']==='OE-0001'&&$p1['amount']==='1.00','Fase 3: el registro guarda método, código único normalizado e importe configurado');
$p1=http('payments',[],['enrollment_id'=>$en1['id'],'method'=>'Plin','operation_code'=>'OE-0002']);
[$st2,$en2]=$enrollStudent('OE2');
http('payments',[],['enrollment_id'=>$en2['id'],'method'=>'Yape','operation_code'=>'OE-0002'],'POST',409);
check(true,'Fase 3: un código de operación no se repite entre pagos');
http('enrollment-shift',[],['enrollment_id'=>$en1['id'],'shift_id'=>'oe-tarde'],'POST',409);
http('course-registrations',[],['enrollment_id'=>$en1['id'],'course_ids'=>['c-oe1']],'POST',409);
downloadReport(['kind'=>'schedule','format'=>'pdf','enrollment_id'=>$en1['id']],409);
check(true,'Fase 3: sin pago confirmado el servidor bloquea turno, cursos y descarga del horario');
login('secretaria.test','SecretariaPruebaSantaAna!');
http('payment-confirm',[],['enrollment_id'=>$en1['id'],'action'=>'confirm'],'POST',403);
http('payment-settings',[],['year_id'=>'y-2026','amount'=>'2.00','qr_image'=>$qr],'POST',403);
check(true,'Fase 3: Secretaría sin permiso asignado no confirma pagos ni configura importes');
login();
http('payment-confirm',[],['enrollment_id'=>$en2['id'],'action'=>'confirm'],'POST',409);
$p1=http('payment-confirm',[],['enrollment_id'=>$en1['id'],'action'=>'confirm']);
check($p1['status']==='CONFIRMADO'&&$p1['confirmed_by_name']!==null&&$p1['confirmed_at']!==null,'Fase 3: el personal autorizado confirma el pago con usuario y fecha');
http('payments',[],['enrollment_id'=>$en1['id'],'method'=>'Yape','operation_code'=>'OE-0003'],'POST',409);
http('payment-confirm',[],['enrollment_id'=>$en1['id'],'action'=>'annul'],'POST',422);
$p1=http('payment-confirm',[],['enrollment_id'=>$en1['id'],'action'=>'annul','reason'=>'Prueba de anulación']);
check($p1['status']==='PENDIENTE'&&$p1['confirmed_at']===null,'Fase 3: la anulación exige motivo y devuelve el pago a PENDIENTE');
$p1=http('payment-confirm',[],['enrollment_id'=>$en1['id'],'action'=>'confirm']);
check(array_column($p1['events'],'action')===['CREADO','REGISTRADO','MODIFICADO','CONFIRMADO','ANULADO','CONFIRMADO'],'Fase 3: creación, registro, modificación, confirmación y anulación quedan auditadas');
$detail=http('payments',['enrollment_id'=>$en1['id']]);
check($detail['status']==='CONFIRMADO'&&count($detail['events'])===6&&$detail['student_code']==='TEST-OE1','Fase 3: el detalle del pago incluye estudiante y bitácora');

// --- Fase 4: cuenta de estudiante creada por Administración y portal con pertenencia verificada.
$account=['username'=>'estudiante.oe1','display_name'=>'Estudiante ficticio OE1','role'=>'estudiante','active'=>1,'password'=>'PortalPruebas-OE1-2026','student_id'=>$st1['id']];
http('accounts',[],[...$account,'student_id'=>''],'POST',422);
$acc=http('accounts',[],$account);
check($acc['role']==='estudiante'&&$acc['student_id']===$st1['id']&&$acc['permissions']===['portal']&&$acc['scopes']===[],'Fase 4: Administración crea la cuenta del estudiante sin ámbitos de personal');
http('accounts',[],[...$account,'username'=>'estudiante.oe1b'],'POST',409);
check(true,'Fase 4: una sola cuenta por estudiante');
login('estudiante.oe1','PortalPruebas-OE1-2026');
$portal=http('portal');
check($portal['enrollment']['id']===$en1['id']&&$portal['payment']['status']==='CONFIRMADO'&&$portal['settings']['qr_image']===$qr&&count($portal['shifts'])===2&&$portal['can_choose_shift'],'Fase 4: el portal muestra matrícula, pago, QR y turnos de su grado');
foreach(['students','enrollments','payments','attendance','payrolls','accounts'] as $r)http($r,['year_id'=>'y-2026'],null,'GET',403);
http('enrollment-online',['enrollment_id'=>$en2['id']],null,'GET',403);
http('portal',['enrollment_id'=>$en2['id']],null,'GET',403);
http('portal-shift',[],['enrollment_id'=>$en2['id'],'shift_id'=>'oe-tarde'],'POST',403);
http('payment-confirm',[],['enrollment_id'=>$en1['id'],'action'=>'annul','reason'=>'x'],'POST',403);
downloadReport(['kind'=>'schedule','format'=>'pdf','enrollment_id'=>$en1['id']],403);
endpointHttp($base.'data.php',null,'GET',403);
check(true,'Fase 4: el estudiante no accede a recursos del personal, a los datos institucionales ni a matrículas ajenas');
$savedCsrf=$csrf;$csrf='token-invalido';
http('portal-shift',[],['shift_id'=>'oe-tarde'],'POST',403);
$csrf=$savedCsrf;
check(true,'Seguridad: las escrituras del portal exigen el token CSRF de la sesión');
http('portal-payment',[],['method'=>'Yape','operation_code'=>'OE-0009'],'POST',409);
check(true,'Fase 4: un pago confirmado no se modifica desde el portal');

// --- Fase 5: elección de turno, inscripción a cursos y horario personal.
$shift=http('portal-shift',[],['shift_id'=>'oe-tarde']);
$change=one($db,"SELECT * FROM section_changes WHERE enrollment_id=? AND origin='Turno'",[$en1['id']]);
check($shift['changed']&&$shift['section_id']==='s-oe2'&&$change['previous_section_id']==='s-oe1'&&$change['date']==='2026-11-20','Fase 5: el turno reubica en una sección del grado con vacante, fechada en la matrícula');
$portal=http('portal');$offer=array_column($portal['offering'],null,'id');
check($portal['shift']['id']==='oe-tarde'&&$offer['c-oe1']['available']&&!$offer['c-oe3']['available'],'Fase 5: la oferta corresponde a la sección y turno, y excluye cursos inactivos');
http('portal-courses',[],['course_ids'=>['c-oe1','c-oe3']],'POST',409);
http('portal-courses',[],['course_ids'=>['c-oe1','c-oe1']],'POST',409);
http('portal-courses',[],['course_ids'=>['c-1']],'POST',409);
http('portal-courses',[],['course_ids'=>[]],'POST',422);
check(one($db,'SELECT COUNT(*) n FROM course_registrations WHERE enrollment_id=?',[$en1['id']])['n']==0,'Fase 5: inscripciones inválidas (inactivo, duplicado, ajeno o vacío) no guardan nada');
$reg=http('portal-courses',[],['course_ids'=>['c-oe1','c-oe2']]);
check($reg['course_ids']===['c-oe1','c-oe2']&&count(http('portal')['schedule'])===2,'Fase 5: la inscripción atómica genera el horario personal');
$pdf=downloadReport(['kind'=>'my-schedule','format'=>'pdf']);
check(strlen($pdf)>1000,'Fase 5: el estudiante descarga su horario en PDF con el motor existente');
// Segundo estudiante: Secretaría/Administración elige turno por él; la sección de la tarde ya no tiene vacante.
login();
http('payments',[],['enrollment_id'=>$en2['id'],'method'=>'Yape','operation_code'=>'OE-0010']);
http('payment-confirm',[],['enrollment_id'=>$en2['id'],'action'=>'confirm']);
http('enrollment-shift',[],['enrollment_id'=>$en2['id'],'shift_id'=>'oe-tarde'],'POST',409);
check(one($db,'SELECT section_id FROM enrollments WHERE id=?',[$en2['id']])['section_id']==='s-oe1','Fase 5: sin vacante en el turno elegido no hay reubicación');
$view=http('enrollment-online',['enrollment_id'=>$en1['id']]);
check(count($view['schedule'])===2,'Fase 5: Secretaría consulta la matrícula en línea del estudiante');
downloadReport(['kind'=>'schedule','format'=>'pdf','enrollment_id'=>$en1['id']]);
$byCourse=array_column(http('schedule-links',['year_id'=>'y-2026'])['coverage'],'registrations','id');
check($byCourse['c-oe1']===1&&$byCourse['c-oe2']===1&&$byCourse['c-oe3']===0,'RF04: el reporte informa las inscripciones por curso (oferta)');
login('estudiante.oe1','PortalPruebas-OE1-2026');
$back=http('portal-shift',[],['shift_id'=>$morning]);
check($back['section_id']==='s-oe1'&&!one($db,"SELECT id FROM section_changes WHERE enrollment_id=? AND origin='Turno'",[$en1['id']])&&one($db,'SELECT COUNT(*) n FROM course_registrations WHERE enrollment_id=?',[$en1['id']])['n']==0,'Fase 5: volver al turno inicial restaura la sección provisional y reinicia los cursos');
run($db,"UPDATE school_year_settings SET classes_start_date='2026-03-09' WHERE year_id='y-2026'");
http('portal-shift',[],['shift_id'=>'oe-tarde'],'POST',409);
check(!http('portal')['can_choose_shift'],'Fase 5: después del inicio de clases el turno ya no se cambia desde el portal');
login();

// --- Corrección RN01 en candidatos de continuidad: estudiante no ACTIVO y año de destino inválido.
run($db,"UPDATE students SET status='Retirado' WHERE id=?",[$st2['id']]);
$cand=array_column(http('continuity',['source'=>'y-2026','target'=>'test-2027','search'=>'TEST-OE','size'=>100])['items'],'eligibility','code');
check(($cand['TEST-OE1']??'')==='Elegible'&&($cand['TEST-OE2']??'')==='Estudiante Retirado','RN01: la lista de continuidad excluye al estudiante que no está ACTIVO');
http('continuity',['source'=>'test-2027','target'=>'y-2026'],null,'GET',422);
check(true,'RN01: el año de destino debe ser posterior al de origen');
run($db,"UPDATE students SET status='Activo' WHERE id=?",[$st2['id']]);

// --- Fase 7 (RF07/RN10): código y estado del curso desde Administración (data.php).
$admin=endpointHttp($base.'data.php');
foreach($admin['grades'] as &$g)foreach($g['sections'] as &$s)if($s['id']==='s-oe2')foreach($s['courses'] as &$c){if($c['id']==='c-oe1'){$c['code']='COM-OE';}if($c['id']==='c-oe3'){$c['code']='ART-OE';$c['status']='Inactivo';}}
unset($g,$s,$c);
endpointHttp($base.'data.php',$admin,'PUT');
$saved=array_column(rows($db,"SELECT id,code,status FROM courses WHERE section_id='s-oe2'"),null,'id');
check($saved['c-oe1']['code']==='COM-OE'&&$saved['c-oe3']['status']==='Inactivo'&&$saved['c-oe2']['status']==='Activo','RF07: Administración registra código y habilita o inhabilita cursos');
foreach($admin['grades'] as &$g)foreach($g['sections'] as &$s)if($s['id']==='s-oe2')foreach($s['courses'] as &$c)if($c['id']==='c-oe2')$c['code']='com-oe';
unset($g,$s,$c);
endpointHttp($base.'data.php',$admin,'PUT',409);
check(one($db,"SELECT code FROM courses WHERE id='c-oe2'")['code']==='TEST-c-oe2','RN10: el código de curso es único en la sección sin distinguir mayúsculas');