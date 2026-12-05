<?php
declare(strict_types=1);
require_once __DIR__.'/planning.php';

function auditList(PDO $db,array $q): array {
    $w=['1=1'];$a=[];
    foreach(['actor_id','action'] as $key)if(!empty($q[$key])){$w[]="$key=?";$a[]=required($q,$key,100);}
    if(!empty($q['from'])){$w[]='occurred_at>=?';$a[]=dateValue(required($q,'from')).' 00:00:00';}
    if(!empty($q['to'])){$w[]='occurred_at<?';$a[]=(new DateTimeImmutable(dateValue(required($q,'to'))))->modify('+1 day')->format('Y-m-d');}
    if(!empty($q['search'])){$w[]='(action LIKE ? OR target_id LIKE ? OR actor_id LIKE ?)';for($i=0;$i<3;$i++)$a[]='%'.required($q,'search',100).'%';}
    if(!empty($q['from'])&&!empty($q['to'])&&$q['from']>$q['to'])fail('El rango de fechas no es válido.');
    return page($db,'FROM security_audit WHERE '.implode(' AND ',$w),'id,occurred_at,actor_id,action,target_id',$a,'id DESC',$q);
}
function roomList(PDO $db,array $q): array {
    $all=rows($db,'SELECT r.*,i.name site_name,(SELECT COUNT(*) FROM section_rooms sr WHERE sr.room_id=r.id) references_count FROM rooms r JOIN institutions i ON i.id=r.site_id ORDER BY i.name,r.code,r.id');
    return array_values(array_filter($all,fn($r)=>empty($q['search'])||mb_stripos(json_encode($r,JSON_UNESCAPED_UNICODE),$q['search'])!==false));
}
function accountList(PDO $db,array $q): array {
    $w=['1=1'];$a=[];
    if(!empty($q['role'])){$w[]='u.role=?';$a[]=choice(required($q,'role'),array_keys(ROLE_PERMISSIONS));}
    if(isset($q['active'])&&$q['active']!==''){$w[]='u.active=?';$a[]=(int)choice((string)$q['active'],['0','1']);}
    if (($search = trim((string)($q['search'] ?? ''))) !== '') {
        $w[] = "(u.username LIKE ? OR u.display_name LIKE ? OR s.code LIKE ? OR CONCAT(s.last_name,' ',s.first_name) LIKE ? OR CONCAT(s.first_name,' ',s.last_name) LIKE ?)";
        $a = [...$a, ...array_fill(0, 5, "%$search%")];
    }
    $users = rows($db, "SELECT u.id,u.username,u.display_name,u.role,u.active,u.auth_version,
        CONCAT(s.last_name,' ',s.first_name,' · ',s.code) student_label
        FROM local_users u
        LEFT JOIN student_accounts sa ON sa.user_id=u.id AND u.role='estudiante'
        LEFT JOIN students s ON s.id=sa.student_id
        WHERE ".implode(' AND ', $w).' ORDER BY u.display_name,u.id', $a);
    return array_map(fn($u) => safeUser($db, $u), $users);
}
function reportAllPages(callable $list,array $q): array {
    $items=[];for($p=1;;$p++){$r=$list([...$q,'page'=>$p,'size'=>100]);array_push($items,...$r['items']);if(count($items)>=$r['total']||!$r['items'])return $items;}
}
function schoolReport(PDO $db,array $q): array {
    $kind=required($q,'kind',30);
    $resource=['enrollments'=>'enrollments','payroll'=>'payrolls','inbox'=>'payroll-inbox','attendance'=>'attendance','grades'=>'section-catalogs','rooms'=>'rooms','accounts'=>'accounts','audit'=>'audit','schedule'=>'enrollment-online','my-schedule'=>'portal','payments'=>'payments'][$kind]??'';
    if(!$resource)fail('Reporte no encontrado.',404);
    authorizeSchoolRequest($db,$resource,'GET',(string)($q['id']??''),$q);
    $institution=one($db,'SELECT name FROM institutions ORDER BY id LIMIT 1')['name']??'I.E. Santa Ana, Chincha Alta';
    $r=['title'=>'','headers'=>[],'rows'=>[],'types'=>[],'context'=>[], 'institution'=>$institution,'actor'=>currentActor($db)['display_name'],'issued'=>date('Y-m-d H:i:s')];
    if(in_array($kind,['schedule','my-schedule'],true)){
        // Fase 5: horario personal con el motor de exportación existente; exige pago confirmado.
        $enrollment=$kind==='my-schedule'?\IE22627\Http\MatriculaEnLineaController::matriculaDelPortal($db,$q):required($q,'enrollment_id',64);
        $r=[...$r,...enrollmentScheduleReport($db,$enrollment)];
    }elseif($kind==='payments'){
        $r['title']='Pagos de matrícula';$r['headers']=['Estudiante','Código','Grado','Sección','Matrícula','Referencia','Método','Operación','Importe (S/)','Pagador declarado','Relación','Reportado por','Estado','Verificación','Pagador verificado','Confirmado'];
        foreach(reportAllPages(fn($f)=>paymentList($db,$f),$q) as $p)$r['rows'][]=[$p['student_name'],$p['student_code'],$p['grade_name'],$p['section_name'],$p['enrollment_number'],$p['reference']??'',$p['method']??'',$p['operation_code']??'',$p['amount']===null?'':(float)$p['amount'],$p['payer_name']??'',$p['payer_relationship']??'',$p['reported_channel']??'',$p['status'],$p['verification_method']??'',$p['verified_payer_name']??'',$p['confirmed_at']??''];
    }elseif($kind==='enrollments'){
        $r['title']='Estudiantes por sección';$r['headers']=['Código','Estudiante','Año','Grado','Sección','Matrícula','Estado'];
        foreach(reportAllPages(fn($f)=>listEnrollments($db,$f),$q) as $e)$r['rows'][]=[$e['code'],$e['student_name'],(int)$e['year_number'],$e['grade_name'],$e['section_name'],$e['number'],$e['status']];
    }elseif(in_array($kind,['payroll','inbox'],true)){
        $id=required($q,'id',64);if($kind==='inbox'&&!one($db,'SELECT payroll_id FROM payroll_deliveries WHERE payroll_id=?',[$id]))fail('Nómina recibida no encontrada.',404);
        $p=payrollDetail($db,$id);$r['title']='Nómina '.$p['number'];
        $r['context']=[$p['year_number'].' · '.$p['grade_name'].' · Sección '.$p['section_name'].' · '.$p['type'].' · Versión '.$p['version'],'Responsable: '.$p['responsible'].' · Resolución: '.$p['resolution'].' · '.$p['date'],'Estado: '.$p['status']];
        $r['headers']=['N.º','Código','Apellidos y nombres'];foreach($p['students'] as $i=>$s)$r['rows'][]=[$i+1,$s['student_code'],$s['student_name']];
    }elseif($kind==='attendance'){
        $s=attendanceSheet($db,$q);$r['title']='Asistencia mensual';$r['context']=[$s['year'].'-'.str_pad((string)$q['month'],2,'0',STR_PAD_LEFT).' · '.$s['grade'].' · Sección '.$s['section'].' · '.$s['status']];
        $r['headers']=['Código','Estudiante',...array_map(fn($d)=>(string)$d['day'],$s['days'])];
        $map=[];foreach($s['records'] as $a)$map[$a['student_id'].'|'.$a['date']]=$a['state'];
        foreach($s['students'] as $st)$r['rows'][]=[$st['code'],$st['name'],...array_map(fn($d)=>$st['locked'][$d['date']]??$map[$st['id'].'|'.$d['date']]??'',$s['days'])];
        $r['notes']=['A: Asistió · F: Faltó · T: Tardanza · FJ: Falta justificada · TJ: Tardanza justificada','NA: Día no académico · SM: Sin matrícula · TR: Trasladado · RE: Retirado · FA: Fallecido'];
        foreach($s['days'] as $d)if($d['reason']&&!$d['weekend'])$r['notes'][]=$d['date'].': '.$d['reason'];
    }elseif($kind==='rooms'){
        $r['title']='Ambientes';$r['headers']=['Código','Nombre','Tipo','Sede','Ubicación','Superficie (m²)','Condición','Capacidad','Estado','Secciones'];
        foreach(roomList($db,$q) as $v)$r['rows'][]=[$v['code'],$v['name'],$v['type'],$v['site_name'],$v['location'],$v['surface_m2']===null?'':(float)$v['surface_m2'],$v['physical_condition']??'',(int)$v['capacity'],$v['status'],(int)$v['references_count']];
    }elseif($kind==='grades'){
        $year=required($q,'year_id',64);$y=one($db,'SELECT year_number FROM school_years WHERE id=?',[$year]);if(!$y)fail('Año no encontrado.',404);
        $r['title']='Grados y secciones';$r['context']=['Año escolar '.$y['year_number']];$r['headers']=['Grado','Sección','Nivel','Ambiente','Turno','Aforo','Estado'];
        foreach(rows($db,"SELECT g.grade_name,s.section_name,s.level_name,COALESCE(r.name,s.classroom) room_name,COALESCE(t.name,s.shift_name) shift_name,s.capacity,COALESCE(st.status_name,'Activo') status FROM sections s JOIN grades g ON g.id=s.grade_id LEFT JOIN section_rooms sr ON sr.section_id=s.id LEFT JOIN rooms r ON r.id=sr.room_id LEFT JOIN section_shifts sh ON sh.section_id=s.id AND sh.year_id=? LEFT JOIN school_shifts t ON t.id=sh.shift_id LEFT JOIN section_settings st ON st.section_id=s.id ORDER BY g.sort_order,s.sort_order,s.section_name,s.id",[$year]) as $v)$r['rows'][]=[$v['grade_name'],$v['section_name'],$v['level_name'],$v['room_name'],$v['shift_name'],(int)$v['capacity'],$v['status']];
    }elseif($kind==='accounts'){
        $r['title']='Cuentas institucionales';$r['headers']=['Usuario','Nombre','Perfil','Estado','Ámbitos autorizados','Cierre mensual'];
        foreach(accountList($db,$q) as $u)$r['rows'][]=[$u['username'],$u['display_name'],$u['role'],$u['active']?'Activo':'Inactivo',$u['role']==='administrador'?'Institución completa':count($u['scopes']).' año/sección',in_array('attendance.close',$u['permissions'],true)?'Sí':'No'];
    }else{
        $r['title']='Bitácora restringida';$r['headers']=['N.º','Fecha','Cuenta (ID)','Operación','Registro (ID)'];$r['types']=[1=>'datetime'];
        foreach(reportAllPages(fn($f)=>auditList($db,$f),$q) as $v)$r['rows'][]=[(int)$v['id'],$v['occurred_at'],$v['actor_id']??'',$v['action'],$v['target_id']];
    }
    if(!in_array($kind,['payroll','inbox','attendance','schedule','my-schedule'],true)){
        $labels=['year'=>'Año escolar','year_id'=>'Año escolar','grade'=>'Grado','section'=>'Sección','status'=>'Estado','search'=>'Búsqueda','role'=>'Perfil','active'=>'Estado de cuenta','action'=>'Operación','actor_id'=>'Cuenta (ID)','from'=>'Desde','to'=>'Hasta'];
        foreach($labels as $key=>$label)if(isset($q[$key])&&$q[$key]!==''){
            $value=$q[$key];
            if(in_array($key,['year','year_id'],true))$value=one($db,'SELECT year_number value FROM school_years WHERE id=?',[$value])['value']??'';
            if($key==='grade')$value=one($db,'SELECT grade_name value FROM grades WHERE id=?',[$value])['value']??'';
            if($key==='section')$value=one($db,'SELECT section_name value FROM sections WHERE id=?',[$value])['value']??'';
            if($key==='active')$value=$value==='1'?'Activo':'Inactivo';
            $r['context'][]=$label.': '.$value;
        }
    }
    return $r;
}
