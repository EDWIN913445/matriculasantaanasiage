<?php
// Included in the HTTP integration suite; all writes use its isolated fixture DB.
$roomBody=['code'=>'QA-AULA','name'=>'Aula ficticia','type'=>'Aula','site_id'=>'ie-1','capacity'=>40,'status'=>'Activo'];
$room=http('rooms',[],$roomBody);http('rooms',[],$roomBody,'POST',409);http('rooms',[],[...$roomBody,'code'=>'BAD','capacity'=>0],'POST',422);http('rooms',[],[...$roomBody,'code'=>'BAD','capacity'=>1.5],'POST',422);
check(true,'Ambientes: código único por sede y capacidad entera positiva');
$other=http('rooms',[],[...$roomBody,'site_id'=>'ie-2']);check($other['id']!==$room['id'],'El código puede repetirse en otra sede');
$turnBody=['year_id'=>'y-2026','name'=>'Turno QA','start_time'=>'08:00','end_time'=>'13:00','status'=>'Activo'];
$turn=http('shifts',[],$turnBody);http('shifts',[],$turnBody,'POST',409);http('shifts',[],[...$turnBody,'name'=>'Invertido','start_time'=>'14:00'],'POST',422);
check(true,'Turnos: nombre anual único y horario invertido rechazado');
$link=['year_id'=>'y-2026','section_id'=>'s-1b','room_id'=>$room['id'],'shift_id'=>$turn['id']];http('section-catalogs',[],$link);
$read=http('section-catalogs',['year_id'=>'y-2026']);check($read['rooms'][0]['room_id']===$room['id']&&$read['shifts'][0]['shift_id']===$turn['id'],'Aula y turno se conservan en consulta independiente');
$room=http('rooms',['id'=>$room['id']],[...$room,'status'=>'Inactivo'],'PATCH');$turn=http('shifts',['id'=>$turn['id']],[...$turn,'status'=>'Inactivo'],'PATCH');http('section-catalogs',[],$link);
$read=http('section-catalogs',['year_id'=>'y-2026']);check($read['rooms'][0]['status']==='Inactivo'&&$read['shifts'][0]['status']==='Inactivo','Desactivar conserva referencias y muestra el estado');
http('section-catalogs',[],[...$link,'section_id'=>'s-2a'],'POST',422);check(true,'No se asignan catálogos inactivos a nuevas secciones');
$room=http('rooms',['id'=>$room['id']],[...$room,'status'=>'Activo'],'PATCH');$turn=http('shifts',['id'=>$turn['id']],[...$turn,'status'=>'Activo'],'PATCH');
$blockBody=['year_id'=>'y-2026','grade_id'=>'g-1','section_id'=>'s-1b','staff_id'=>'st-2','area_name'=>'Matemática','weekday'=>1,'start_time'=>'08:00','end_time'=>'08:45'];
$block=http('schedule',[],$blockBody);http('schedule',[],[...$blockBody,'start_time'=>'08:30','end_time'=>'09:30'],'POST',409);
http('schedule',[],[...$blockBody,'staff_id'=>'st-1'],'POST',409);
http('section-catalogs',[],[...$link,'section_id'=>'s-1a']);http('schedule',[],[...$blockBody,'section_id'=>'s-1a'],'POST',409);
check(true,'Cruces rechazan misma sección con otro docente y mismo docente en otra sección');
http('schedule',[],[...$blockBody,'start_time'=>'07:30'],'POST',409);http('schedule',[],[...$blockBody,'staff_id'=>'st-4'],'POST',422);
http('schedule',[],[...$blockBody,'area_name'=>'Área inexistente'],'POST',422);check(true,'Horario: persistencia, cruces, turno, docente y áreas validados en servidor');
$blocks=http('schedule',['year_id'=>'y-2026','staff_id'=>'st-2','section_id'=>'s-1b']);check(count($blocks)===1&&$blocks[0]['id']===$block['id'],'Consulta horaria por docente y sección');
$block=http('schedule',['id'=>$block['id']],[...$blockBody,'start_time'=>'09:00','end_time'=>'09:45'],'PATCH');http('shifts',['id'=>$turn['id']],[...$turn,'start_time'=>'09:30'],'PATCH',409);check(true,'Editar turno no invalida bloques guardados');
http('schedule',['id'=>$block['id']],['year_id'=>'y-2026','action'=>'delete'],'PATCH');check(!http('schedule',['year_id'=>'y-2026']),'Eliminar bloque persiste');
$specialBody=['year_id'=>'y-2026','date'=>'2026-05-12','description'=>'Jornada local QA','type'=>'Actividad','teaching'=>0,'status'=>'Activo'];
$special=http('special-dates',[],$specialBody);$calendar=http('attendance',['year_id'=>'y-2026','section_id'=>'s-1b','month'=>5]);
check($calendar['days'][11]['blocked']&&$calendar['days'][11]['reason']==='Jornada local QA','Fecha administrativa bloquea asistencia con motivo');
http('special-dates',[],[...$specialBody,'date'=>'2026-01-01'],'POST',422);check(true,'Fecha especial respeta periodo lectivo');
$special=http('special-dates',['id'=>$special['id']],[...$special,'teaching'=>1],'PATCH');$calendar=http('attendance',['year_id'=>'y-2026','section_id'=>'s-1b','month'=>5]);check(!$calendar['days'][11]['blocked'],'Editar condición lectiva actualiza el calendario compartido');
$special=http('special-dates',['id'=>$special['id']],[...$special,'status'=>'Retirado'],'PATCH');check($special['status']==='Retirado','Retirar fecha conserva registro');
// Send version 1, then the main suite generates version 2.
http('payroll-send',[],['payroll_id'=>$p['id'],'version'=>2],'POST',409);
$sent=http('payroll-send',[],['payroll_id'=>$p['id'],'version'=>1]);$sentAgain=http('payroll-send',[],['payroll_id'=>$p['id'],'version'=>1]);
check($sent['status']==='Enviada'&&$sentAgain['delivery']===$sent['delivery'],'Envío guarda actor, fecha y versión exacta; repetir es idempotente');
$token=$csrf;$csrf='';http('payroll-send',[],['payroll_id'=>$p['id'],'version'=>1],'POST',403);$csrf=$token;check(true,'Envío rechaza petición sin token de sesión');
login('receptor.demo','ReceptorSantaAna!');$inbox=http('payroll-inbox');$received=http('payroll-inbox',['id'=>$p['id']]);
check($inbox['total']===1&&$received['students']===$p['students']&&$received['version']===1,'Responsable consulta exactamente la versión recibida');
http('payroll-send',[],['payroll_id'=>$p['id'],'version'=>1],'POST',403);http('payrolls',[],null,'GET',403);check(true,'Receptor no puede enviar ni consultar versiones sin envío');
login('consulta.demo','ConsultaSantaAna!');http('payroll-inbox',[],null,'GET',403);http('payroll-send',[],['payroll_id'=>$p['id'],'version'=>1],'POST',403);check(true,'Cuenta de consulta sin permisos de envío ni bandeja');login();
// Exercise two independent DB connections, with separate simulated valid sessions.
$racePayroll=http('payrolls',[],[...$pay,'type'=>'Adicional'],'POST',201);
$workers=[];foreach([1,2] as $i){$proc=proc_open([PHP_BINARY,__DIR__.'/send-worker.php',$racePayroll['id']],[0=>['pipe','r'],1=>['pipe','w'],2=>['file',$log,'a']],$wp);$workers[]=[$proc,$wp];}
$results=[];foreach($workers as [$proc,$wp]){$results[]=trim(stream_get_contents($wp[1]));fclose($wp[0]);fclose($wp[1]);proc_close($proc);}
check($results===['OK','OK']&&(int)one($db,'SELECT COUNT(*) n FROM payroll_deliveries WHERE payroll_id=?',[$racePayroll['id']])['n']===1,'Primer envío concurrente desde dos conexiones deja una recepción');
