<?php
declare(strict_types=1);
// Consultas de lectura de las Fases 3 a 6: pagos, reporte de vínculo horario-curso y horario personal.
require_once __DIR__.'/security.php';
require_once __DIR__.'/online_enrollment_report.php';

function paymentList(PDO $db,array $q): array {
    $w=['e.year_id=?',scopeSql($db,'e.year_id','e.section_id')];$a=[required($q,'year_id',64)];
    if(!empty($q['status'])){$w[]='p.status=?';$a[]=choice((string)$q['status'],['PENDIENTE','CONFIRMADO','FALLIDO']);}
    if (isset($q['registered']) && $q['registered'] !== '') {
        $registered = choice((string)$q['registered'], ['0', '1']);
        $w[] = $registered === '1' ? 'p.operation_code IS NOT NULL' : 'p.operation_code IS NULL';
    }
    if(!empty($q['section_id'])){$w[]='e.section_id=?';$a[]=$q['section_id'];}
    if(!empty($q['verification'])){$w[]='p.verification_method=?';$a[]=choice((string)$q['verification'],['Manual','Pasarela']);}
    if(!empty($q['search'])){$w[]="(CONCAT(s.last_name,' ',s.first_name) LIKE ? OR s.code LIKE ? OR p.operation_code LIKE ? OR e.number LIKE ? OR p.reference LIKE ? OR p.payer_name LIKE ? OR p.verified_payer_name LIKE ?)";for($i=0;$i<7;$i++)$a[]='%'.required($q,'search',100).'%';}
    return page($db,'FROM payments p JOIN enrollments e ON e.id=p.enrollment_id JOIN students s ON s.id=e.student_id JOIN grades g ON g.id=e.grade_id JOIN sections sec ON sec.id=e.section_id WHERE '.implode(' AND ',$w),
        "p.id,p.enrollment_id,p.reference,p.status,p.method,p.operation_code,p.amount,p.registered_at,p.confirmed_at,p.payer_name,p.payer_relationship,p.reported_channel,p.verification_method,p.verified_payer_name,p.failure_reason,e.number enrollment_number,e.status enrollment_status,s.code student_code,CONCAT(s.last_name,' ',s.first_name) student_name,g.grade_name,sec.section_name",
        $a,'p.status DESC,s.last_name,s.first_name,p.id',$q);
}

// Detalle de un pago con su bitácora. El ámbito de la matrícula ya se verificó en authorizeSchoolRequest.
function paymentDetailForEnrollment(PDO $db,string $enrollmentId): array {
    $p=one($db,'SELECT id FROM payments WHERE enrollment_id=?',[$enrollmentId]);
    if(!$p)fail('Pago de matrícula no encontrado.',404);
    return componerRepositorioPagos($db)->detalle($p['id']);
}

// Filas del horario personal para la exportación PDF/XLSX/CSV con el motor existente.
// La descarga exige el pago confirmado (control en el servidor).
function enrollmentScheduleReport(PDO $db,string $enrollmentId): array {
    $view=\IE22627\Http\MatriculaEnLineaController::consultar($db,$enrollmentId);
    try {
        \IE22627\Domain\Matricula\ReglasCambioSeccion::exigirActiva($view['enrollment']);
        \IE22627\Domain\Pago\ReglasPago::exigirConfirmado($view['payment']);
    }
    catch(\IE22627\Domain\Shared\ReglaNegocioError $e){ throw \IE22627\Http\ErroresHttp::traducir($e); }
    $days=[1=>'Lunes',2=>'Martes',3=>'Miércoles',4=>'Jueves',5=>'Viernes',6=>'Sábado',7=>'Domingo'];$e=$view['enrollment'];
    return [
        'title'=>'Horario del estudiante',
        'context'=>[$e['student_name'].' · '.$e['student_code'].' · Matrícula '.$e['number'],$e['year_number'].' · '.$e['grade_name'].' · Sección '.$e['section_name'].($view['shift']?' · Turno '.$view['shift']['name']:'')],
        'headers'=>['Día','Inicio','Fin','Curso','Docente'],
        'rows'=>array_map(fn($b)=>[$days[(int)$b['weekday']]??(string)$b['weekday'],substr($b['start_time'],0,5),substr($b['end_time'],0,5),$b['course_name'],$b['staff_name']],$view['schedule']),
        'notes'=>$view['schedule']?[]:['Aún no hay cursos inscritos con horario programado.'],
        // El PDF usa la cuadrícula semanal (horas × días); XLSX y CSV conservan la lista.
        'grid'=>enrollmentWeekGrid($db,$view),
    ];
}

// Franjas (clase y recreo) del turno de la sección en el año, en los días laborables del plan.
function enrollmentShiftSlots(PDO $db,array $view): array {
    if(!$view['shift'])return [];
    $plan=yearPlan($db,$view['enrollment']['year_id']);
    return array_values(array_filter($plan['slots'],fn($s)=>$s['shift_id']===$view['shift']['id']&&in_array((int)$s['weekday'],$plan['work_days'],true)));
}

// Horario personal como cuadrícula semanal: una fila por franja y una columna por día laborable.
function enrollmentWeekGrid(PDO $db,array $view): array {
    $names=[1=>'Lunes',2=>'Martes',3=>'Miércoles',4=>'Jueves',5=>'Viernes',6=>'Sábado',7=>'Domingo'];
    $slots=enrollmentShiftSlots($db,$view);
    $days=array_values(array_unique(array_merge(array_map(fn($s)=>(int)$s['weekday'],$slots),array_map(fn($b)=>(int)$b['weekday'],$view['schedule']))));sort($days);
    if(!$days)$days=[1,2,3,4,5];
    $ranges=[];
    foreach($slots as $s)$ranges[$s['start_time'].'|'.$s['end_time']]=$s['kind'];
    if(!$ranges)foreach($view['schedule'] as $b)$ranges[$b['start_time'].'|'.$b['end_time']]='Clase';
    ksort($ranges);
    $rows=[];
    foreach($ranges as $key=>$kind){
        [$start,$end]=explode('|',$key);$row=[substr($start,0,5).'–'.substr($end,0,5)];
        foreach($days as $d){
            if($kind==='Recreo'){$row[]='Recreo';continue;}
            $cell='';
            foreach($view['schedule'] as $b)if((int)$b['weekday']===$d&&$b['start_time']<$end&&$b['end_time']>$start)$cell=$b['course_name']."\n".$b['staff_name'];
            $row[]=$cell;
        }
        $rows[]=$row;
    }
    $courses=[];
    foreach($view['schedule'] as $b){$k=$b['course_name'];$courses[$k]['staff'][$b['staff_name']]=true;$courses[$k]['min']=($courses[$k]['min']??0)+(strtotime($b['end_time'])-strtotime($b['start_time']))/60;}
    ksort($courses);
    $notes=array_map(fn($name,$c)=>$name.': '.implode(', ',array_keys($c['staff'])).' · '.(int)$c['min'].' min por semana',array_keys($courses),$courses);
    return ['headers'=>['Hora',...array_map(fn($d)=>$names[$d],$days)],'rows'=>$rows,'notes'=>$notes?['Cursos y docentes:',...$notes]:[]];
}

// Contexto de solo lectura para el portal del estudiante: ficha, apoderados, sección (aula, tutor,
// compañeros), franjas del turno y próximas fechas del calendario. Siempre de la matrícula propia.
function enrollmentPortalContext(PDO $db,array $view): array {
    $e=$view['enrollment'];
    $student=one($db,'SELECT s.code,s.document_type,s.document_number,s.first_name,s.last_name,s.birth_date,s.sex,a.department,a.province,a.district,a.address FROM students s LEFT JOIN student_addresses a ON a.student_id=s.id WHERE s.id=?',[$e['student_id']]);
    $section=one($db,"SELECT s.leader_name tutor,COALESCE(r.name,s.classroom) room,r.code room_code,r.location room_location,(SELECT COUNT(*) FROM enrollments x WHERE x.section_id=s.id AND x.year_id=? AND x.status='Activo') classmates FROM sections s LEFT JOIN section_rooms sr ON sr.section_id=s.id LEFT JOIN rooms r ON r.id=sr.room_id WHERE s.id=?",[$e['year_id'],$e['section_id']]);
    $guardians=rows($db,'SELECT g.name,sg.relationship,g.phone,g.email,sg.is_primary FROM student_guardians sg JOIN guardians g ON g.id=sg.guardian_id WHERE sg.student_id=? ORDER BY sg.is_primary DESC,g.name',[$e['student_id']]);
    $dates=rows($db,"SELECT date,description,type,teaching FROM special_dates WHERE year_id=? AND status='Activo' AND date>=? ORDER BY date LIMIT 6",[$e['year_id'],date('Y-m-d')]);
    $institution=one($db,'SELECT name,district FROM institutions ORDER BY id LIMIT 1');
    return [
        'student'=>$student?:null,
        'section'=>$section?['tutor'=>$section['tutor'],'room'=>$section['room'],'room_code'=>$section['room_code'],'room_location'=>$section['room_location'],'classmates'=>(int)$section['classmates']]:null,
        'guardians'=>array_map(fn($g)=>[...$g,'is_primary'=>(bool)$g['is_primary']],$guardians),
        'slots'=>array_map(fn($s)=>['weekday'=>(int)$s['weekday'],'kind'=>$s['kind'],'start_time'=>$s['start_time'],'end_time'=>$s['end_time']],enrollmentShiftSlots($db,$view)),
        'upcoming_dates'=>array_map(fn($d)=>[...$d,'teaching'=>(bool)$d['teaching']],$dates),
        'institution'=>$institution?:null,
        'today'=>date('Y-m-d'),
    ];
}

// Evidencia del intento rechazado después del rollback, incluso ante denegación del permiso.
// Solo identificadores y motivo controlado; nunca se serializa el cuerpo de la solicitud.
function auditRejectedPayment(PDO $db,string $resource,array $v,int $status): void {
    if (!in_array($resource,['payments','payment-confirm','portal-payment'],true)) return;
    $actor=currentActor($db); if (!$actor) return;
    $id=is_string($v['enrollment_id']??null)?$v['enrollment_id']:'';
    if($resource==='portal-payment' && $id==='') {
        $account=componerRepositorioCuentaEstudiante($db);
        $student=$account->estudianteDeUsuario($actor['id']);
        $id=$student?($account->matriculaVigente($student)['id']??''):'';
    }
    $operation=$resource==='payment-confirm'?(['annul'=>'ANULAR','fail'=>'MARCAR_FALLIDO','reopen'=>'REABRIR'][$v['action']??'']??'CONFIRMAR'):'REGISTRAR_MODIFICAR';
    $payment=one($db,'SELECT id FROM payments WHERE enrollment_id=?',[$id]);
    $reason=[403=>'Permiso, pertenencia o CSRF rechazado',404=>'Recurso no encontrado',409=>'Conflicto de estado, duplicidad o concurrencia',422=>'Datos incompletos o no válidos'][$status]??'Error al procesar operación';
    if($payment)run($db,"INSERT INTO payment_events(payment_id,action,actor_id,detail,result) VALUES(?,?,?,?,'RECHAZO')",[$payment['id'],$operation,$actor['id'],'HTTP '.$status.': '.$reason]);
    auditEvent($db,$resource.'.rechazo.'.$status,$id,$actor['id']);
}
