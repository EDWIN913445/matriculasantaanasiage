<?php
declare(strict_types=1);
// Integración HTTP de las correcciones del 2026-12-05 (se incluye desde integration.php sobre la base
// aislada; todos los datos son ficticios): fichas sin matrícula, pagador declarado y verificado,
// confirmación automática por pasarela, coherencia sección–turno–cursos, cruces de ambiente entre
// años y cambio de la hora pedagógica con cursos programados.
if(PHP_SAPI!=='cli')exit;
login();
$morning=one($db,"SELECT shift_id FROM section_shifts WHERE section_id='s-1a' AND year_id='y-2026'")['shift_id'];
$plan26=http('year-plan',['year_id'=>'y-2026']);$minutes26=(int)$plan26['pedagogical_minutes'];
$amount=http('payment-settings',['year_id'=>'y-2026'])['amount'];
run($db,"UPDATE school_year_settings SET classes_start_date='2027-01-31' WHERE year_id='y-2026'");
foreach([["s-cx1","CX1"],["s-cx2","CX2"]] as [$sid,$cxName])run($db,"INSERT INTO sections(id,grade_id,level_name,grade_name,section_name,classroom,shift_name,phase_name,capacity,leader_name,sort_order) VALUES(?,?,?,?,?,?,?,?,?,?,?)",[$sid,'g-1','Secundaria','1.º grado',$cxName,'Aula de prueba','Por turno','Regular',5,'Por confirmar',95]);
run($db,"INSERT INTO section_shifts(section_id,year_id,shift_id) VALUES('s-cx1','y-2026',?),('s-cx2','y-2026','oe-tarde')",[$morning]);
run($db,"INSERT INTO courses(id,section_id,course_name,hours,sort_order,code) VALUES('c-cx1','s-cx1','Comunicación CX',1,1,'COM-CX1'),('c-cx2','s-cx2','Comunicación CX tarde',1,1,'COM-CX2')");
$db->exec($schema);

// --- 1. Ficha recién guardada sin matrícula: visible, buscable y «Sin matrícula».
$new=http('students',[],fixture('CX-NUEVA'),'POST',201);
$byYear=array_column(http('students',['year'=>'y-2026','size'=>200])['items'],null,'id');
check(isset($byYear[$new['id']])&&$byYear[$new['id']]['status']==='Sin matrícula','Ficha nueva: el listado predeterminado (solo año) incluye la ficha sin matrícula como «Sin matrícula»');
$found=http('students',['year'=>'y-2026','search'=>'TEST-CX-NUEVA']);
check($found['total']===1&&$found['items'][0]['status']==='Sin matrícula','Ficha nueva: se encuentra por código con el año seleccionado');
check(http('students',['year'=>'y-2026','search'=>'Prueba CX-NUEVA'])['total']===1,'Ficha nueva: se encuentra por apellidos');
check(http('students',['year'=>'y-2026','grade'=>'g-1','search'=>'TEST-CX-NUEVA'])['total']===0,'Ficha nueva: con grado o sección solo se listan matriculados');
check(http('students',['year'=>'y-2026','condition'=>'Sin matrícula','search'=>'TEST-CX-NUEVA'])['total']===1&&http('students',['year'=>'y-2026','status'=>'Sin matrícula','search'=>'TEST-CX-NUEVA'])['total']===1,'Ficha nueva: los filtros «Sin matrícula» la incluyen');
$detail=http('students',['id'=>$new['id'],'year'=>'y-2026']);
check($detail['status']==='Sin matrícula'&&$detail['guardians'][0]['name']==='Tutor ficticio CX-NUEVA','Ficha nueva: la consulta muestra la ficha y su representante');
login('secretaria.test','SecretariaPruebaSantaAna!');
check(http('students',['year'=>'y-2026','search'=>'TEST-CX-NUEVA'])['total']===0,'Ámbito: Secretaría no ve fichas sin matrícula registradas por otro usuario');
http('students',['id'=>$new['id']],null,'GET',403);
$own=http('students',[],fixture('CX-SEC'),'POST',201);
check(http('students',['year'=>'y-2026','search'=>'TEST-CX-SEC'])['items'][0]['id']===$own['id'],'Ámbito: Secretaría encuentra la ficha sin matrícula que registró');
login();

// --- 4. Reasignación de ambiente: cruces en cualquier año (el vínculo es por sección).
run($db,"INSERT INTO school_years SELECT 'test-2031',2031,'2031-03-01','2031-12-20','2031-04-30',evaluation_type,0,180,shift_name,pedagogical_hours,'Activo' FROM school_years WHERE id='y-2026'");
$t31=http('shifts',[],['year_id'=>'test-2031','name'=>'Mañana 2031','start_time'=>'08:00','end_time'=>'12:00','status'=>'Activo']);
run($db,"INSERT INTO section_shifts(section_id,year_id,shift_id) VALUES('s-cx1','test-2031',?),('s-cx2','test-2031',?)",[$t31['id'],$t31['id']]);
run($db,"INSERT INTO schedule_blocks(id,year_id,staff_id,section_id,area_name,course_id,weekday,start_time,end_time) VALUES('cx31-a','test-2031','st-1','s-cx1','Tutoría CX',NULL,1,'08:00','08:45'),('cx31-b','test-2031','st-2','s-cx2','Comunicación CX tarde','c-cx2',1,'08:00','08:45')");
$roomA=http('rooms',[],['code'=>'CX-A','name'=>'Aula CX A','type'=>'Aula','site_id'=>'ie-1','capacity'=>40,'status'=>'Activo','location'=>'Pabellón C','surface_m2'=>50,'physical_condition'=>'Bueno']);
$roomB=http('rooms',[],['code'=>'CX-B','name'=>'Aula CX B','type'=>'Aula','site_id'=>'ie-1','capacity'=>40,'status'=>'Activo','location'=>'Pabellón C','surface_m2'=>50,'physical_condition'=>'Bueno']);
http('section-catalogs',[],['year_id'=>'test-2031','section_id'=>'s-cx2','shift_id'=>$t31['id'],'room_id'=>$roomA['id']]);
$cross=http('section-catalogs',[],['year_id'=>'y-2026','section_id'=>'s-cx1','shift_id'=>$morning,'room_id'=>$roomA['id']],'POST',409);
check(str_contains($cross['error'],'ya está ocupado')&&str_contains($cross['error'],'2031')&&!one($db,"SELECT section_id FROM section_rooms WHERE section_id='s-cx1'"),'Ambiente: no se vincula un aula ocupada a la misma hora, aunque el cruce sea de otro año');
http('section-catalogs',[],['year_id'=>'y-2026','section_id'=>'s-cx1','shift_id'=>$morning,'room_id'=>$roomB['id']]);
run($db,"UPDATE schedule_blocks SET start_time='09:00',end_time='09:45' WHERE id='cx31-a'");
http('section-catalogs',[],['year_id'=>'y-2026','section_id'=>'s-cx1','shift_id'=>$morning,'room_id'=>$roomA['id']]);
check(one($db,"SELECT room_id FROM section_rooms WHERE section_id='s-cx1'")['room_id']===$roomA['id'],'Ambiente: sin cruces de horario se permite compartir el aula');
http('section-catalogs',[],['year_id'=>'y-2026','section_id'=>'s-cx1','shift_id'=>$morning,'room_id'=>$roomA['id']]);
check(true,'Ambiente: volver a guardar el mismo vínculo no se rechaza');

// --- 5. Hora pedagógica: no se cambia si deja cursos programados con duración incompatible.
$plan31=['year_id'=>'test-2031','work_days'=>[1,2,3,4,5],'pedagogical_minutes'=>45,'slots'=>[['weekday'=>1,'shift_id'=>$t31['id'],'kind'=>'Clase','start_time'=>'08:00','end_time'=>'09:30'],['weekday'=>1,'shift_id'=>$t31['id'],'kind'=>'Clase','start_time'=>'09:30','end_time'=>'11:00']]];
http('year-plan',[],$plan31);
$blocked=http('year-plan',[],[...$plan31,'pedagogical_minutes'=>30],'POST',409);
check(str_contains($blocked['error'],'de 45 a 30 minutos')&&str_contains($blocked['error'],'Comunicación CX tarde')&&http('year-plan',['year_id'=>'test-2031'])['pedagogical_minutes']===45,'Hora pedagógica: el cambio se bloquea con un curso programado y el plan se conserva');
http('year-plan',[],$plan31);check(true,'Hora pedagógica: guardar el plan sin cambiar la duración sigue permitido');
run($db,"DELETE FROM schedule_blocks WHERE year_id='test-2031'");
check(http('year-plan',[],[...$plan31,'pedagogical_minutes'=>30])['pedagogical_minutes']===30,'Hora pedagógica: sin cursos programados la duración puede cambiar');
http('year-plan',[],$plan31);

// --- 2. Pagador declarado y verificado.
run($db,"INSERT INTO schedule_blocks(id,year_id,staff_id,section_id,area_name,course_id,weekday,start_time,end_time) VALUES('cx26-a','y-2026','st-2','s-cx1','Comunicación CX','c-cx1',6,'08:00',ADDTIME('08:00',SEC_TO_TIME(?*60))),('cx26-b','y-2026','st-3','s-cx2','Comunicación CX tarde','c-cx2',6,'14:00',ADDTIME('14:00',SEC_TO_TIME(?*60)))",[$minutes26,$minutes26]);
$enrollCx=function(string $n){$s=http('students',[],fixture($n),'POST',201);return [$s,http('enrollments',[],['year_id'=>'y-2026','student_id'=>$s['id'],'grade_id'=>'g-1','section_id'=>'s-cx1','phase_id'=>'ph-1','enrollment_date'=>'2026-11-20','enrollment_type'=>'Ingreso'],'POST',201)];};
[$sx,$ex]=$enrollCx('CX-PAGO');
$pd=http('payments',['enrollment_id'=>$ex['id']]);
check(preg_match('/^MAT-2026-[A-Z0-9]{8}$/',(string)$pd['reference'])===1&&$pd['guardians'][0]['name']==='Tutor ficticio CX-PAGO','Pago: referencia única por matrícula y apoderados de la ficha para declarar al pagador');
http('payments',[],['enrollment_id'=>$ex['id'],'method'=>'Yape','operation_code'=>'CX-0001'],'POST',422);
http('payments',[],['enrollment_id'=>$ex['id'],'method'=>'Yape','operation_code'=>'CX-0001','payer_relationship'=>'Apoderado de la ficha','payer_guardian_id'=>'otro'],'POST',422);
check(true,'Pago: sin pagador o con un apoderado ajeno a la ficha no se registra');
$reg=http('payments',[],['enrollment_id'=>$ex['id'],'method'=>'Yape','operation_code'=>'CX-0001','payer_relationship'=>'Otro familiar','payer_name'=>'Abuela Ficticia Rojas']);
check($reg['payer_name']==='Abuela Ficticia Rojas'&&$reg['payer_guardian_id']===null&&$reg['reported_channel']==='Secretaria'&&$reg['registered_by_name']!==null&&$reg['status']==='PENDIENTE','Pago: queda el pagador real (distinto del apoderado), quién reportó y por qué canal');
$manualVerification=['enrollment_id'=>$ex['id'],'action'=>'confirm','reviewed_operation_code'=>'CX-0001','reviewed_method'=>'Yape','verified_payer_name'=>'Rosa Ficticia Rojas','verified_amount'=>$amount];
http('payment-confirm',[],[...$manualVerification,'verified_amount'=>'999.99'],'POST',409);
check(one($db,'SELECT status FROM payments WHERE enrollment_id=?',[$ex['id']])['status']==='PENDIENTE','Pago: un importe verificado distinto no confirma');
http('payments',[],['enrollment_id'=>$ex['id'],'method'=>'Yape','operation_code'=>'CX-0002','payer_relationship'=>'Otro familiar','payer_name'=>'Abuela Ficticia Rojas']);
http('payment-confirm',[],$manualVerification,'POST',409);
check(one($db,'SELECT status FROM payments WHERE enrollment_id=?',[$ex['id']])['status']==='PENDIENTE','Pago: una operación corregida exige revisar el código nuevo antes de confirmar');
$conf=http('payment-confirm',[],[...$manualVerification,'reviewed_operation_code'=>'CX-0002','verification_note'=>'Visto en la app Yape del colegio']);
check($conf['verification_method']==='Manual'&&$conf['verified_payer_name']==='Rosa Ficticia Rojas'&&$conf['payer_name']==='Abuela Ficticia Rojas'&&$conf['confirmed_by_name']!==null,'Pago: lo verificado y quién confirmó se guardan aparte de lo declarado');
$listed=http('payments',['year_id'=>'y-2026','search'=>'Abuela Ficticia']);
check($listed['total']===1&&$listed['items'][0]['verified_payer_name']==='Rosa Ficticia Rojas'&&$listed['items'][0]['reference']===$pd['reference'],'Pago: «Pagos de matrícula» lista y busca por pagador con la referencia');

// --- 3. Cambio de sección coherente con turno y cursos; reinscripción autorizada.
http('enrollment-shift',[],['enrollment_id'=>$ex['id'],'shift_id'=>$morning]);
http('course-registrations',[],['enrollment_id'=>$ex['id'],'course_ids'=>['c-cx1']]);
$change=http('section-changes',[],['enrollment_id'=>$ex['id'],'section_id'=>'s-cx2','date'=>'2026-11-25','resolution'=>'RD-CX-01','observations'=>'Prueba ficticia'],'POST',201);
check($change['courses_removed']===1&&$change['shift']['id']==='oe-tarde','Cambio de sección: informa cursos retirados y el turno de la sección nueva');
check(one($db,'SELECT COUNT(*) n FROM course_registrations WHERE enrollment_id=?',[$ex['id']])['n']==0&&one($db,'SELECT reason FROM course_registration_history WHERE enrollment_id=? AND course_id=?',[$ex['id'],'c-cx1'])['reason']==='Cambio de sección: RD-CX-01','Cambio de sección: los cursos anteriores pasan al historial de inscripciones');
check(one($db,'SELECT section_id,shift_id FROM enrollment_shift_choices WHERE enrollment_id=?',[$ex['id']])===['section_id'=>'s-cx2','shift_id'=>'oe-tarde'],'Cambio de sección: la confirmación de turno queda en la sección nueva');
$view=http('enrollment-online',['enrollment_id'=>$ex['id']]);
check($view['manual_change']&&!$view['can_choose_shift']&&$view['can_register_courses']&&$view['shift']['id']==='oe-tarde','Cambio de sección: el personal puede volver a inscribir cursos sin otra elección de turno');
http('course-registrations',[],['enrollment_id'=>$ex['id'],'course_ids'=>['c-cx1']],'POST',409);
$re=http('course-registrations',[],['enrollment_id'=>$ex['id'],'course_ids'=>['c-cx2']]);
check($re['course_ids']===['c-cx2'],'Cambio de sección: la reinscripción acepta solo cursos de la sección nueva');
http('enrollment-shift',[],['enrollment_id'=>$ex['id'],'shift_id'=>$morning],'POST',409);
check(http('enrollment-shift',[],['enrollment_id'=>$ex['id'],'shift_id'=>'oe-tarde'])['changed']===false,'Cambio de sección: tras el cambio manual solo se confirma el turno vigente, sin reubicar');
check(one($db,'SELECT COUNT(*) n FROM section_changes WHERE enrollment_id=?',[$ex['id']])['n']==1&&one($db,'SELECT COUNT(*) n FROM enrollment_status_history WHERE enrollment_id=?',[$ex['id']])['n']>=2,'Cambio de sección: el historial de cambios y estados se conserva');
// Regularización de datos previos: una matrícula con turno y cursos de la sección anterior.
[$sy,$ey]=$enrollCx('CX-LEGADO');
run($db,"INSERT INTO enrollment_shift_choices(enrollment_id,section_id,shift_id) VALUES(?,'s-cx1',?)",[$ey['id'],$morning]);
run($db,"INSERT INTO course_registrations(enrollment_id,course_id) VALUES(?,'c-cx1')",[$ey['id']]);
run($db,"INSERT INTO section_changes(id,enrollment_id,previous_section_id,new_section_id,date,resolution,observations,origin) VALUES('chg-cx-legado',?,'s-cx1','s-cx2','2026-11-26','RD-LEGADO','','Manual')",[$ey['id']]);
run($db,"UPDATE enrollments SET section_id='s-cx2' WHERE id=?",[$ey['id']]);
$db->exec($schema);
check(one($db,'SELECT section_id,shift_id FROM enrollment_shift_choices WHERE enrollment_id=?',[$ey['id']])===['section_id'=>'s-cx2','shift_id'=>'oe-tarde']&&one($db,'SELECT COUNT(*) n FROM course_registrations WHERE enrollment_id=?',[$ey['id']])['n']==0&&one($db,'SELECT COUNT(*) n FROM course_registration_history WHERE enrollment_id=?',[$ey['id']])['n']==1,'Migración: regulariza turno y cursos que quedaron en la sección anterior, con historial');

// --- 2b. Confirmación automática por pasarela (firma HMAC, importe, idempotencia y bitácora).
$hook=endpointHttp($base.'payment_webhook.php',['event_id'=>'evt_cx_0','type'=>'payment.succeeded'],'POST',503);
check(str_contains($hook['error'],'no está configurada'),'Pasarela: sin credencial el receptor responde 503 y se usa el flujo manual');
[$sz,$ez]=$enrollCx('CX-PASARELA');
$ref=one($db,'SELECT reference FROM payments WHERE enrollment_id=?',[$ez['id']])['reference'];
$secret='secreto-ficticio-de-prueba-0123456789abcdef';
putenv('IE22627_PAYMENT_WEBHOOK_SECRET='.$secret);putenv('IE22627_PAYMENT_PROVIDER=pasarela-prueba');
$sendHook=function(array $event,?string $signature=null,?int $ts=null)use($db,$secret){
    $body=json_encode($event);$ts??=time();
    $headers=['x-webhook-timestamp'=>(string)$ts,'x-webhook-signature'=>$signature??\IE22627\Http\NotificacionesPagoController::firma($secret,(string)$ts,$body)];
    try{return [200,\IE22627\Http\NotificacionesPagoController::recibir($db,$headers,$body,time())];}catch(DomainError $e){return [$e->status,['error'=>$e->getMessage()]];}
};
$event=['event_id'=>'evt_cx_0001','type'=>'payment.succeeded','reference'=>$ref,'amount'=>$amount,'currency'=>'PEN','payer_name'=>'Pagador Pasarela Ficticio','operation_code'=>'PSR-CX-0001','provider_payment_id'=>'chr_ficticio_1'];
check($sendHook($event,str_repeat('0',64))[0]===401&&$sendHook($event,null,time()-3600)[0]===401,'Pasarela: firma alterada o notificación vencida se rechazan (401)');
check($sendHook([...$event,'event_id'=>'evt_cx_0000','amount'=>'0.01'])[1]['outcome']==='RECHAZADO_IMPORTE'&&one($db,'SELECT status FROM payments WHERE reference=?',[$ref])['status']==='PENDIENTE','Pasarela: un importe que no coincide no confirma');
[$st,$res]=$sendHook($event);
$pz=one($db,'SELECT * FROM payments WHERE reference=?',[$ref]);
check($st===200&&$res['outcome']==='CONFIRMADO'&&$pz['status']==='CONFIRMADO'&&$pz['verification_method']==='Pasarela'&&$pz['confirmed_by']===null&&$pz['provider']==='pasarela-prueba'&&$pz['verified_payer_name']==='Pagador Pasarela Ficticio','Pasarela: la notificación firmada confirma el pago de la matrícula correcta');
check($sendHook($event)[1]['outcome']==='DUPLICADO'&&one($db,"SELECT COUNT(*) n FROM payment_events WHERE payment_id=? AND action='CONFIRMADO'",[$pz['id']])['n']==1&&one($db,"SELECT times_received FROM payment_notifications WHERE event_id='evt_cx_0001'")['times_received']==2,'Pasarela: la notificación repetida no duplica confirmaciones y queda contada en la bitácora');
$dz=http('payments',['enrollment_id'=>$ez['id']]);
check(count($dz['notifications'])===2&&$dz['events'][count($dz['events'])-1]['actor_name']===null,'Pasarela: el detalle del pago muestra las notificaciones y la confirmación del sistema');
putenv('IE22627_PAYMENT_WEBHOOK_SECRET');putenv('IE22627_PAYMENT_PROVIDER');
