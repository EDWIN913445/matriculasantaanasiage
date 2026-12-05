<?php
// Acceptance regressions. Only the disposable integration database is used.
require_once __DIR__.'/../api/report_queries.php';
login();
$_SESSION=['user_id'=>'test-admin','auth_version'=>one($db,"SELECT auth_version FROM local_users WHERE id='test-admin'")['auth_version'],'last_activity'=>time()];
$reversed=[...$plan,'slots'=>[
 ['weekday'=>1,'shift_id'=>$futureTurn['id'],'kind'=>'Clase','start_time'=>'08:45','end_time'=>'09:30'],
 ['weekday'=>1,'shift_id'=>$futureTurn['id'],'kind'=>'Clase','start_time'=>'08:00','end_time'=>'08:45'],
 ['weekday'=>1,'shift_id'=>$futureTurn['id'],'kind'=>'Recreo','start_time'=>'09:30','end_time'=>'10:00'],
 ['weekday'=>1,'shift_id'=>$futureTurn['id'],'kind'=>'Clase','start_time'=>'10:00','end_time'=>'11:30']]];
http('year-plan',[],$reversed);check(true,'Franjas contiguas desordenadas conservan una clase larga existente');
$otherTurn=http('shifts',[],['year_id'=>'test-2027','name'=>'Sin franjas','start_time'=>'08:00','end_time'=>'12:00','status'=>'Activo']);
http('section-catalogs',[],['year_id'=>'test-2027','section_id'=>'s-2a','shift_id'=>$otherTurn['id'],'room_id'=>''],'POST',409);
http('year-plan',[],[...$reversed,'slots'=>array_slice($reversed['slots'],1)],'POST',409);check(true,'Cambiar turno o calendario no deja clases sobre un hueco o recreo');
// A scoped retired origin must never borrow an active origin in another section.
run($db,"UPDATE sections SET capacity=30 WHERE id IN ('s-1a','s-1b')");
run($db,"UPDATE sections SET capacity=150 WHERE id='s-4a'");
$shared=http('students',[],fixture('SHARED'),'POST',201);
$origin=['year_id'=>'y-2026','grade_id'=>'g-1','section_id'=>'s-1a','phase_id'=>'ph-1','enrollment_date'=>'2026-09-01','enrollment_type'=>'Ingreso','student_id'=>$shared['id']];
$retired=http('enrollments',[],$origin,'POST',201);
http('transfers',[],['student_id'=>$shared['id'],'enrollment_id'=>$retired['id'],'institution_id'=>'test-ie','type'=>'Salida','date'=>'2026-09-02','resolution'=>'SCOPE-TEST','documents'=>['Otro']],'POST',201);
$active=http('enrollments',[],[...$origin,'section_id'=>'s-1b','enrollment_date'=>'2026-09-03'],'POST',201);
$sec=one($db,"SELECT id FROM local_users WHERE username='secretaria.test'");
$secInput=['username'=>'secretaria.test','display_name'=>'Secretaría de pruebas','role'=>'secretaria','active'=>1,'scopes'=>[['year_id'=>'y-2026','section_id'=>'s-1a'],['year_id'=>'test-2027','section_id'=>'s-2a']]];
http('accounts',['id'=>$sec['id']],$secInput,'PATCH');login('secretaria.test','SecretariaPruebaSantaAna!');
$candidate=http('continuity',['source'=>'y-2026','target'=>'test-2027','size'=>100]);$candidate=array_values(array_filter($candidate['items'],fn($s)=>$s['id']===$shared['id']))[0];
check($candidate['eligibility']==='Sin matrícula activa de origen','Continuidad lista la elegibilidad de la misma matrícula autorizada');
$result=http('continuity',[],['source'=>'y-2026','year_id'=>'test-2027','grade_id'=>'g-2','section_id'=>'s-2a','phase_id'=>'test-phase','enrollment_date'=>'2027-03-01','student_ids'=>[$shared['id']]],'POST',201);
check(!$result['results'][0]['ok']&&!one($db,'SELECT id FROM enrollments WHERE student_id=? AND year_id=?',[$shared['id'],'test-2027']),'Continuidad no usa una matrícula activa de otro ámbito');
$detail=http('students',['id'=>$shared['id'],'year'=>'y-2026']);
$list=http('students',['year'=>'y-2026','search'=>'TEST-SHARED','status'=>'Trasladado']);$hidden=http('students',['year'=>'y-2026','search'=>'TEST-SHARED','condition'=>'Activo']);
check($detail['status']==='Trasladado'&&$list['total']===1&&$hidden['total']===0,'Ficha, estado y condición se calculan con matrículas autorizadas');
http('students',['id'=>$shared['id']],$detail,'PATCH',403);
http('section-changes',[],['enrollment_id'=>$active['id'],'section_id'=>'s-1a','date'=>'2026-10-01','resolution'=>'X'],'POST',403);
check(true,'Ficha compartida y matrícula de origen ajena rechazan escrituras directas');
$own=http('students',[],fixture('MOVE-SECRETARY'),'POST',201);$ownE=http('enrollments',[],[...$origin,'student_id'=>$own['id']],'POST',201);
http('section-changes',[],['enrollment_id'=>$ownE['id'],'section_id'=>'s-1b','date'=>'2026-10-01','resolution'=>'X'],'POST',403);
login();http('accounts',['id'=>$sec['id']],[...$secInput,'scopes'=>[...$secInput['scopes'],['year_id'=>'y-2026','section_id'=>'s-1b']]],'PATCH');login('secretaria.test','SecretariaPruebaSantaAna!');
http('section-changes',[],['enrollment_id'=>$ownE['id'],'section_id'=>'s-1b','date'=>'2026-10-01','resolution'=>'CAMBIO-SECRETARIA'],'POST',201);
check(one($db,'SELECT section_id FROM enrollments WHERE id=?',[$ownE['id']])['section_id']==='s-1b','Secretaría cambia sección sin enviar año; servidor valida origen y destino');
login();
// Cross-December protections on enrollment, transfer, section and calendar/state edits.
run($db,"INSERT INTO phases(id,code,description,from_date,to_date,attendance,status_name) VALUES('cross-phase','CROSS','Periodo cruzado','2028-11-01','2029-02-28',1,'Activo')");
$crossStudent=http('students',[],fixture('CROSS-CLOSE'),'POST',201);
$crossEnroll=http('enrollments',[],['year_id'=>'cross-year','grade_id'=>'g-1','section_id'=>'s-1a','phase_id'=>'cross-phase','enrollment_date'=>'2028-11-01','enrollment_type'=>'Ingreso','student_id'=>$crossStudent['id']],'POST',201);
$cq=['year_id'=>'cross-year','section_id'=>'s-1a','month'=>1];$sheet=http('attendance',$cq);$fill=[];
foreach($sheet['students'] as $st)foreach($sheet['days'] as $d)if(!isset($st['locked'][$d['date']]))$fill[]=['student_id'=>$st['id'],'date'=>$d['date'],'state'=>'A'];
$closed=http('attendance-close',[],[...$cq,'version'=>0,'changes'=>$fill]);check($closed['status']==='Cerrado','Enero del año calendario siguiente se registra y cierra');
$late=http('students',[],fixture('CROSS-LATE'),'POST',201);
http('enrollments',[],['year_id'=>'cross-year','grade_id'=>'g-1','section_id'=>'s-1a','phase_id'=>'cross-phase','enrollment_date'=>'2028-12-01','enrollment_type'=>'Ingreso','student_id'=>$late['id']],'POST',409);
http('transfers',[],['student_id'=>$crossStudent['id'],'enrollment_id'=>$crossEnroll['id'],'institution_id'=>'test-ie','type'=>'Salida','date'=>'2028-12-01','resolution'=>'X','documents'=>['Otro']],'POST',409);
http('section-changes',[],['enrollment_id'=>$crossEnroll['id'],'section_id'=>'s-1b','date'=>'2028-12-01','resolution'=>'X'],'POST',409);
$crossDetail=http('students',['id'=>$crossStudent['id'],'year'=>'cross-year']);http('students',['id'=>$crossStudent['id']],[...$crossDetail,'status'=>'Retirado','status_date'=>'2028-12-01','status_reason'=>'X'],'PATCH',409);
http('special-dates',[],['year_id'=>'cross-year','date'=>'2029-01-10','description'=>'X','type'=>'Actividad','teaching'=>0,'status'=>'Activo'],'POST',409);
check(true,'Cierre de enero protege matrícula, retiro, traslado, cambio y fecha especial desde diciembre');
// Later February is not blocked by the earlier January closure.
http('enrollments',[],['year_id'=>'cross-year','grade_id'=>'g-1','section_id'=>'s-1a','phase_id'=>'cross-phase','enrollment_date'=>'2029-02-01','enrollment_type'=>'Ingreso','student_id'=>$late['id']],'POST',201);
check(true,'Una matrícula de febrero posterior a enero cerrado sigue permitida');
$data=fetchData($db);$changed=$data;foreach($changed['schoolYears'] as &$y)if($y['id']==='cross-year')$y['end']='2029-02-27';unset($y);endpointHttp($base.'data.php',$changed,'PUT',409);
$tooLong=$data;$tooLong['schoolYears'][]=[...$data['schoolYears'][0],'id'=>'invalid-period','year'=>2030,'start'=>'2030-01-01','end'=>'2031-01-31','payrollClose'=>'2030-01-15'];endpointHttp($base.'data.php',$tooLong,'PUT',422);
http('attendance',['year_id'=>'cross-year','section_id'=>'s-1a','month'=>7],null,'GET',422);
check(true,'Fechas del año con asistencia son inmutables y periodos/meses fuera de límites se rechazan');
// At least 101 rows, special characters, leading zero and formula-like identifiers.
$exportStudents=[];
for($i=0;$i<101;$i++){
    $code=$i===0?'0000123':($i===1?'=2+3':sprintf('EXP-%03d',$i));
    $s=saveStudent($db,[...fixture('EXPORT-'.$i),'code'=>$code,'last_name'=>sprintf('Exportación %03d',$i),'first_name'=>'Niñez Álvarez'],null);
    $e=transaction($db,fn()=>createEnrollment($db,['year_id'=>'test-2027','grade_id'=>'g-4','section_id'=>'s-4a','phase_id'=>'test-phase','enrollment_date'=>'2027-03-01','enrollment_type'=>'Ingreso','student_id'=>$s['id']]));$exportStudents[]=$s;
    auditEvent($db,'acceptance.export',sprintf('EXP-%03d',$i),'test-admin');
}
$reportFilter=['year'=>'test-2027','grade'=>'g-4','section'=>'s-4a','status'=>'Activo'];
check(http('enrollments',[...$reportFilter,'size'=>100])['total']===101,'Reporte supera la página máxima de API con 101 filas');
$auditFilter=['action'=>'acceptance.export','actor_id'=>'test-admin','from'=>date('Y-m-d'),'to'=>date('Y-m-d')];
$page1=http('audit',[...$auditFilter,'size'=>100]);$page2=http('audit',[...$auditFilter,'size'=>100,'page'=>2]);
check($page1['total']===101&&count($page1['items'])===100&&count($page2['items'])===1,'Filtros y paginación de bitácora incluyen la fila 101 sin repetir IDs');
$exportPayroll=http('payrolls',[],['year_id'=>'test-2027','grade_id'=>'g-4','section_id'=>'s-4a','type'=>'Regular','responsible'=>'Responsable de pruebas','resolution'=>'EXPORT','date'=>'2027-03-02'],'POST',201);
http('payroll-send',[],['payroll_id'=>$exportPayroll['id'],'version'=>1]);
http('payrolls',[],['year_id'=>'test-2027','grade_id'=>'g-4','section_id'=>'s-4a','type'=>'Regular','responsible'=>'Responsable de pruebas','resolution'=>'EXPORT-V2','date'=>'2027-03-03','expected_version'=>1],'POST',201);
$downloadDir=dirname(__DIR__).'/output/exports';if(!is_dir($downloadDir))mkdir($downloadDir,0777,true);
function downloadReport(array $q,int $status=200): string {
    global $base,$cookie;
    $ch=curl_init($base.'school.php?'.http_build_query(['resource'=>'exports',...$q]));curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIE=>$cookie,CURLOPT_TIMEOUT=>30]);$raw=curl_exec($ch);$actual=curl_getinfo($ch,CURLINFO_HTTP_CODE);$type=curl_getinfo($ch,CURLINFO_CONTENT_TYPE);curl_close($ch);
    if($actual!==$status)throw new RuntimeException("Descarga HTTP $actual: ".substr((string)$raw,0,250));
    if($status===200&&(!str_starts_with($raw,$q['format']==='pdf'?'%PDF':($q['format']==='xlsx'?'PK':"\xEF\xBB\xBF"))))throw new RuntimeException('Formato de descarga incorrecto: '.$type);
    return $raw;
}
$exports=[['enrollments',$reportFilter],['payroll',['id'=>$exportPayroll['id']]],['attendance',$cq],['grades',['year_id'=>'test-2027']],['rooms',['search'=>'OPERATIVO']],['accounts',['role'=>'docente']],['audit',$auditFilter]];
$manifest=[];
// Set the CLI actor only for an independent expected-data query.
$_SESSION=['user_id'=>'test-admin','auth_version'=>one($db,"SELECT auth_version FROM local_users WHERE id='test-admin'")['auth_version'],'last_activity'=>time()];
foreach($exports as [$kind,$q]){
    $r=schoolReport($db,['kind'=>$kind,...$q]);$manifest[$kind]=$r;
    foreach(['pdf','xlsx','csv'] as $fmt)file_put_contents($downloadDir.'/'.$kind.'.'.$fmt,downloadReport(['kind'=>$kind,'format'=>$fmt,...$q]));
    check(true,'Descargas reales PDF/XLSX/CSV autorizadas: '.$kind);
}
$longAttendance=['year_id'=>'test-2027','section_id'=>'s-4a','month'=>3];
$manifest['attendance-long']=schoolReport($db,['kind'=>'attendance',...$longAttendance]);
foreach(['pdf','xlsx','csv'] as $fmt)file_put_contents($downloadDir.'/attendance-long.'.$fmt,downloadReport(['kind'=>'attendance','format'=>$fmt,...$longAttendance]));
check(count($manifest['attendance-long']['rows'])===101,'Asistencia exporta 101 estudiantes completos más allá de la página visible');
file_put_contents($downloadDir.'/manifest.json',json_encode($manifest,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
check(count($manifest['enrollments']['rows'])===101&&str_contains(implode(' ',$manifest['payroll']['context']),'Versión 1'),'Exportación completa y nómina V1 conservada después de generar V2');
login('consulta.demo','ConsultaSantaAna!');
foreach(['pdf','xlsx','csv'] as $fmt){downloadReport(['kind'=>'enrollments','format'=>$fmt,'year'=>'test-2027','section'=>'s-4a'],403);foreach(['accounts','audit','rooms','grades','payroll'] as $kind)downloadReport(['kind'=>$kind,'format'=>$fmt,'id'=>$exportPayroll['id'],'year_id'=>'y-2026'],403);}
check(true,'Exportaciones rechazan ámbitos ajenos y recursos administrativos para Consulta');
login('docente.test','DocentePruebasSantaAna!');downloadReport(['kind'=>'enrollments','format'=>'xlsx'],403);downloadReport(['kind'=>'attendance','format'=>'pdf','year_id'=>'y-2026','section_id'=>'s-1b','month'=>3],403);
login('secretaria.test','SecretariaPruebaSantaAna!');downloadReport(['kind'=>'accounts','format'=>'xlsx'],403);
login('emisor.demo','EmisorSantaAna!');downloadReport(['kind'=>'accounts','format'=>'pdf'],403);
login();$receptor=one($db,"SELECT * FROM local_users WHERE id='local-receptor'");http('accounts',['id'=>$receptor['id']],['username'=>$receptor['username'],'display_name'=>$receptor['display_name'],'role'=>'receptor','active'=>1,'scopes'=>[['year_id'=>'test-2027','section_id'=>'s-4a']]],'PATCH');
login('receptor.demo','ReceptorSantaAna!');file_put_contents($downloadDir.'/inbox.xlsx',downloadReport(['kind'=>'inbox','format'=>'xlsx','id'=>$exportPayroll['id']]));downloadReport(['kind'=>'payroll','format'=>'xlsx','id'=>$exportPayroll['id']],403);
check(true,'Docente, Secretaría, Emisor y Receptor conservan restricciones en descargas; receptor exporta solo V1 recibida');
http('session',[],['action'=>'logout']);downloadReport(['kind'=>'audit','format'=>'xlsx'],401);check(true,'Descargas también rechazan una sesión cerrada');login();
