<?php
// Se incluye en audit-regressions.php, únicamente en su base nueva de ensayo.
function race(array $requests):array{
 $workers=[];$start=microtime(true)+0.7;
 foreach($requests as $r){$proc=proc_open([PHP_BINARY,__DIR__.'/audit-worker.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file',__DIR__.'/http-test.log','a']],$pipes);fwrite($pipes[0],json_encode([...$r,'start_at'=>$start]));fclose($pipes[0]);$workers[]=[$proc,$pipes];}
 $results=[];foreach($workers as [$proc,$pipes]){$raw=stream_get_contents($pipes[1]);fclose($pipes[1]);$exit=proc_close($proc);$r=json_decode($raw,true);if($exit||!is_array($r))throw new RuntimeException('Worker inválido: '.$raw);$results[]=$r;}
 if(count(array_unique(array_column($results,'connection')))!==count($requests))throw new RuntimeException('Las conexiones no son independientes');
 return $results;
}
function assertAudit(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
login();
$morning=http('shifts',[],['year_id'=>'y-2026','name'=>'Mañana auditoría','start_time'=>'07:00','end_time'=>'13:00','status'=>'Activo']);
http('section-catalogs',[],['year_id'=>'y-2026','section_id'=>'s-1a','room_id'=>'','shift_id'=>$morning['id']]);
$qr='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
http('payment-settings',[],['year_id'=>'y-2026','amount'=>'1.00','qr_image'=>$qr,'account_label'=>'Cuenta ficticia','classes_start_date'=>'2026-12-17']);
run($db,"UPDATE courses SET hours=2 WHERE id='c-1'");
$block=['year_id'=>'y-2026','grade_id'=>'g-1','section_id'=>'s-1a','staff_id'=>'st-1','course_id'=>'c-1','weekday'=>1,'start_time'=>'08:00','end_time'=>'08:45'];
auditCase('C-múltiplos-y-total-exacto',function()use($block,$eid){
 http('schedule',[],[...$block,'end_time'=>'08:10'],'POST',409);
 http('schedule',[],$block);
 $v=http('enrollment-online',['enrollment_id'=>$eid]);$offers=array_column($v['offering'],null,'id');assertAudit(!$offers['c-1']['available'],'45/90 debe quedar incompleto');
 http('schedule',[],[...$block,'weekday'=>2]);
 $v=http('enrollment-online',['enrollment_id'=>$eid]);$offers=array_column($v['offering'],null,'id');assertAudit($offers['c-1']['available'],'90/90 debe quedar disponible');
 http('schedule',[],[...$block,'weekday'=>3],'POST',409);
});
auditCase('F-confirmar-mismo-turno-y-rollback',function()use($eid,$morning,$db){
 http('course-registrations',[],['enrollment_id'=>$eid,'course_ids'=>['c-1']],'POST',409);
 $r=http('enrollment-shift',[],['enrollment_id'=>$eid,'shift_id'=>$morning['id']]);assertAudit(!$r['changed'],'No debe mover la sección');
 assertAudit(http('enrollment-online',['enrollment_id'=>$eid])['shift_confirmed'],'Confirmación debe persistir');
 http('course-registrations',[],['enrollment_id'=>$eid,'course_ids'=>['c-1']]);
 http('course-registrations',[],['enrollment_id'=>$eid,'course_ids'=>['c-1','ajeno']],'POST',409);
 assertAudit(array_column(rows($db,'SELECT course_id FROM course_registrations WHERE enrollment_id=?',[$eid]),'course_id')===['c-1'],'Un rechazo no debe reemplazar parcialmente');
});
auditCase('A-pertenencia-todos-los-formatos',function()use($eid){login('audit.student','Auditoria-Pruebas-2026!');foreach(['pdf','xlsx','csv'] as $f){exportStatus('my-schedule',$f,'otra-matricula',403);exportStatus('schedule',$f,$eid,403);}login();});
auditCase('G-catálogo-compartido-y-conservación',function()use($base,$db,$eid){
 $data=endpointHttp($base.'data.php');$source=null;foreach($data['grades'] as $g)foreach($g['sections'] as $s)foreach($s['courses'] as $c)if($c['id']==='c-1')$source=$c;
 $new=[...$source,'id'=>'audit-shared'];foreach($data['grades'] as &$g)foreach($g['sections'] as &$s)if($s['id']==='s-1b')$s['courses'][]=$new;unset($g,$s);
 endpointHttp($base.'data.php',$data,'PUT');assertAudit(one($db,"SELECT catalog_id FROM courses WHERE id='audit-shared'")['catalog_id']===$source['catalogId'],'Oferta debe compartir catálogo explícito');
 $data=endpointHttp($base.'data.php');foreach($data['grades'] as &$g)foreach($g['sections'] as &$s)foreach($s['courses'] as &$c)if($c['id']==='c-1')$c['status']='Inactivo';unset($g,$s,$c);
 endpointHttp($base.'data.php',$data,'PUT');assertAudit(one($db,"SELECT status FROM courses WHERE id='audit-shared'")['status']==='Inactivo','Inhabilitar debe alcanzar todas las ofertas');
 http('course-registrations',[],['enrollment_id'=>$eid,'course_ids'=>['c-1']],'POST',409);
 assertAudit((int)one($db,'SELECT COUNT(*) n FROM course_registrations WHERE enrollment_id=?',[$eid])['n']===1,'Inscripción histórica conservada');
 $data=endpointHttp($base.'data.php');foreach($data['grades'] as &$g)foreach($g['sections'] as &$s)foreach($s['courses'] as &$c)if($c['catalogId']===$source['catalogId'])$c['status']='Activo';unset($g,$s,$c);endpointHttp($base.'data.php',$data,'PUT');
});
auditCase('G-alta-sin-código-y-cambio-duplicado',function()use($base){$data=endpointHttp($base.'data.php');$data['grades'][0]['sections'][0]['courses'][]=['id'=>'nuevo-sin-codigo','name'=>'Curso de prueba','hours'=>1];endpointHttp($base.'data.php',$data,'PUT',422);});
auditCase('H-teléfono-o-correo-y-legado',function()use($db,$student){
 $v=fixture('SOLO-TELEFONO');unset($v['guardians'][0]['email']);$v['guardians'][0]['phone']='000-PRUEBA';http('students',[],$v,'POST',201);
 http('students',[],fixture('SOLO-CORREO'),'POST',201);
 run($db,"UPDATE guardians g JOIN student_guardians sg ON sg.guardian_id=g.id SET g.phone='',g.email='' WHERE sg.student_id=?",[$student['id']]);
 $old=http('students',['id'=>$student['id']]);http('students',['id'=>$student['id']],$old,'PATCH',422);
 $old['guardians'][0]['email']='tutor@example.invalid';http('students',['id'=>$student['id']],$old,'PATCH');
});
$registered=one($db,'SELECT operation_code,method FROM payments WHERE enrollment_id=?',[$eid]);
$confirm=['resource'=>'payment-confirm','body'=>['enrollment_id'=>$eid,'action'=>'confirm','reviewed_operation_code'=>$registered['operation_code'],'reviewed_method'=>$registered['method'],'verified_payer_name'=>'Pagador Ficticio','verified_amount'=>'1.00']];
$annul=['resource'=>'payment-confirm','body'=>['enrollment_id'=>$eid,'action'=>'annul','reason'=>'Ensayo concurrente']];
auditCase('I-confirmaciones-simultáneas',function()use($db,$eid,$confirm){run($db,"UPDATE payments SET status='PENDIENTE',confirmed_by=NULL,confirmed_at=NULL WHERE enrollment_id=?",[$eid]);$r=race([$confirm,$confirm]);assertAudit(count(array_filter($r,fn($x)=>$x['ok']))===1,'Solo una confirmación debe tener éxito');});
auditCase('I-anulaciones-simultáneas',function()use($annul){$r=race([$annul,$annul]);assertAudit(count(array_filter($r,fn($x)=>$x['ok']))===1,'Solo una anulación debe tener éxito');});
auditCase('I-confirmación-frente-anulación',function()use($confirm,$annul,$db,$eid){race([$confirm,$annul]);$p=one($db,'SELECT * FROM payments WHERE enrollment_id=?',[$eid]);assertAudit(($p['status']==='CONFIRMADO')===($p['confirmed_at']!==null&&$p['confirmed_by']!==null),'Estado de confirmación inconsistente');});
$enrollAudit=function($code)use($db){$s=http('students',[],fixture($code),'POST',201);$e=http('enrollments',[],['year_id'=>'y-2026','grade_id'=>'g-1','section_id'=>'s-1a','phase_id'=>'ph-1','student_id'=>$s['id'],'enrollment_date'=>'2026-11-20','enrollment_type'=>'Ingreso'],'POST',201);return $e['id'];};
$e2=$enrollAudit('RACE2');$e3=$enrollAudit('RACE3');
auditCase('I-operación-duplicada-concurrente',function()use($e2,$e3,$db){$r=race(array_map(fn($id)=>['resource'=>'payments','body'=>['enrollment_id'=>$id,'method'=>'Yape','operation_code'=>'RACE-UNICO','payer_relationship'=>'Otro familiar','payer_name'=>'Pagador Ficticio']],[$e2,$e3]));assertAudit(count(array_filter($r,fn($x)=>$x['ok']))===1,'Código duplicado debe tener un ganador');assertAudit((int)one($db,"SELECT COUNT(*) n FROM payments WHERE operation_code='RACE-UNICO'")['n']===1,'Código duplicado persistido');});
$afternoon=http('shifts',[],['year_id'=>'y-2026','name'=>'Tarde auditoría','start_time'=>'13:00','end_time'=>'18:00','status'=>'Activo']);
http('section-catalogs',[],['year_id'=>'y-2026','section_id'=>'s-1b','shift_id'=>$afternoon['id'],'room_id'=>'']);run($db,"UPDATE sections SET capacity=1 WHERE id='s-1b'");
run($db,"UPDATE payments SET status='CONFIRMADO' WHERE enrollment_id IN (?,?,?)",[$eid,$e2,$e3]);
auditCase('F-última-vacante-dos-estudiantes',function()use($e2,$e3,$afternoon,$db){$r=race(array_map(fn($id)=>['resource'=>'enrollment-shift','body'=>['enrollment_id'=>$id,'shift_id'=>$afternoon['id']]],[$e2,$e3]));assertAudit(count(array_filter($r,fn($x)=>$x['ok']))===1,'Última vacante debe tener un ganador: '.json_encode($r));assertAudit((int)one($db,"SELECT COUNT(*) n FROM enrollments WHERE section_id='s-1b' AND status='Activo'")['n']===1,'Aforo excedido');});
run($db,"UPDATE sections SET capacity=2 WHERE id='s-1b'");
auditCase('F-turno-concurrente-con-inscripción',function()use($eid,$afternoon,$db){$r=race([['resource'=>'enrollment-shift','body'=>['enrollment_id'=>$eid,'shift_id'=>$afternoon['id']]],['resource'=>'course-registrations','body'=>['enrollment_id'=>$eid,'course_ids'=>['c-1']]]]);assertAudit($r[0]['ok'],'El cambio debe completar: '.json_encode($r));assertAudit((int)one($db,'SELECT COUNT(*) n FROM course_registrations WHERE enrollment_id=?',[$eid])['n']===0,'Cambio debe invalidar cursos incluso con inscripción simultánea');});
