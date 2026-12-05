<?php
declare(strict_types=1);
// Consultas de lectura de las Fases 3 a 6: pagos, reporte de vínculo horario-curso y horario personal.
require_once __DIR__.'/security.php';
require_once __DIR__.'/online_enrollment_report.php';

function paymentList(PDO $db,array $q): array {
    $w=['e.year_id=?',scopeSql($db,'e.year_id','e.section_id')];$a=[required($q,'year_id',64)];
    if(!empty($q['status'])){$w[]='p.status=?';$a[]=choice((string)$q['status'],['PENDIENTE','CONFIRMADO']);}
    if(!empty($q['registered'])){$w[]=$q['registered']==='1'?'p.operation_code IS NOT NULL':'p.operation_code IS NULL';}
    if(!empty($q['section_id'])){$w[]='e.section_id=?';$a[]=$q['section_id'];}
    if(!empty($q['search'])){$w[]="(CONCAT(s.last_name,' ',s.first_name) LIKE ? OR s.code LIKE ? OR p.operation_code LIKE ? OR e.number LIKE ?)";for($i=0;$i<4;$i++)$a[]='%'.required($q,'search',100).'%';}
    return page($db,'FROM payments p JOIN enrollments e ON e.id=p.enrollment_id JOIN students s ON s.id=e.student_id JOIN grades g ON g.id=e.grade_id JOIN sections sec ON sec.id=e.section_id WHERE '.implode(' AND ',$w),
        "p.id,p.enrollment_id,p.status,p.method,p.operation_code,p.amount,p.registered_at,p.confirmed_at,e.number enrollment_number,e.status enrollment_status,s.code student_code,CONCAT(s.last_name,' ',s.first_name) student_name,g.grade_name,sec.section_name",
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
    $operation=$resource==='payment-confirm'?(($v['action']??'')==='annul'?'ANULAR':'CONFIRMAR'):'REGISTRAR_MODIFICAR';
    $payment=one($db,'SELECT id FROM payments WHERE enrollment_id=?',[$id]);
    $reason=[403=>'Permiso, pertenencia o CSRF rechazado',404=>'Recurso no encontrado',409=>'Conflicto de estado, duplicidad o concurrencia',422=>'Datos incompletos o no válidos'][$status]??'Error al procesar operación';
    if($payment)run($db,"INSERT INTO payment_events(payment_id,action,actor_id,detail,result) VALUES(?,?,?,?,'RECHAZO')",[$payment['id'],$operation,$actor['id'],'HTTP '.$status.': '.$reason]);
    auditEvent($db,$resource.'.rechazo.'.$status,$id,$actor['id']);
}
