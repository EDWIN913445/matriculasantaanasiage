<?php
declare(strict_types=1);
require_once __DIR__.'/domain.php';

function studentDetail(PDO $db,string $id,string $year=''): array {
    if($year&&!one($db,'SELECT id FROM school_years WHERE id=?',[$year]))fail('Año escolar no encontrado.',404);
    $s=one($db,'SELECT * FROM students WHERE id=?',[$id]); if(!$s)fail('Estudiante no encontrado.',404);
    if(function_exists('assertStudentScope'))assertStudentScope($db,$id);
    if(!$year&&function_exists('scopeSql')){$visible=one($db,'SELECT e.status FROM enrollments e WHERE e.student_id=? AND '.scopeSql($db,'e.year_id','e.section_id').' ORDER BY e.enrollment_date DESC,e.id DESC LIMIT 1',[$id]);if($visible)$s['status']=$visible['status'];}
    $s['address']=one($db,'SELECT department,province,district,address FROM student_addresses WHERE student_id=?',[$id]);
    $s['guardians']=rows($db,'SELECT g.*,sg.relationship,sg.is_primary FROM guardians g JOIN student_guardians sg ON sg.guardian_id=g.id WHERE sg.student_id=? ORDER BY sg.is_primary DESC,g.name',[$id]);
    $s['history']=rows($db,'SELECT h.* FROM enrollment_status_history h JOIN enrollments e ON e.id=h.enrollment_id WHERE e.student_id=?'.(function_exists('scopeSql')?' AND '.scopeSql($db,'e.year_id',enrollmentSectionAtSql('e','h.effective_date')):'').($year?' AND e.year_id=?':'').' ORDER BY h.effective_date DESC,h.id', $year?[$id,$year]:[$id]);
    if($year){
        $e=one($db,'SELECT e.status FROM enrollments e WHERE e.student_id=? AND e.year_id=? AND '.(function_exists('scopeSql')?scopeSql($db,'e.year_id','e.section_id'):'1=1').' ORDER BY e.enrollment_date DESC,e.id DESC LIMIT 1',[$id,$year]);
        if(!$e&&one($db,'SELECT id FROM enrollments WHERE student_id=? AND year_id=?',[$id,$year]))fail('Matrícula del año fuera de su ámbito autorizado.',403);
        $s['status']=$e['status']??'Sin matrícula';$s['context_year']=$year;
    }
    if(function_exists('currentActor')&&(currentActor($db)['role']??'')==='consulta'){ $s=array_intersect_key($s,array_flip(['id','code','first_name','last_name','status','version']));$s['guardians']=[];$s['history']=[];$s['address']=[]; }
    return $s;
}
function listStudents(PDO $db,array $q): array {
    $where=[function_exists('studentScopeSql')?studentScopeSql($db,'s.id'):'1=1']; $args=[];
    if(!empty($q['search'])){ $where[]='(s.first_name LIKE ? OR s.last_name LIKE ? OR CONCAT(s.last_name,\' \',s.first_name) LIKE ? OR s.document_number LIKE ? OR s.code LIKE ?)'; for($i=0;$i<5;$i++)$args[]='%'.$q['search'].'%'; }
    // Una ficha sin matrícula (en el año consultado o en ningún año) se muestra como «Sin matrícula».
    $statusExpr="COALESCE((SELECT es.status FROM enrollments es WHERE es.student_id=s.id AND ".(function_exists('scopeSql')?scopeSql($db,'es.year_id','es.section_id'):'1=1').(!empty($q['year'])?' AND es.year_id='.$db->quote($q['year']):'')." ORDER BY es.enrollment_date DESC,es.id DESC LIMIT 1),'Sin matrícula')";
    if(!empty($q['status'])){ $where[]=$statusExpr.'=?';$args[]=$q['status']; }
    $ew=['e.student_id=s.id','e.id=(SELECT latest.id FROM enrollments latest WHERE latest.student_id=s.id AND latest.year_id=e.year_id AND '.(function_exists('scopeSql')?scopeSql($db,'latest.year_id','latest.section_id'):'1=1').' ORDER BY latest.enrollment_date DESC,latest.id DESC LIMIT 1)']; $ea=[];
    foreach(['year'=>'year_id','grade'=>'grade_id','section'=>'section_id'] as $key=>$column)if(!empty($q[$key])){$ew[]="e.{$column}=?";$ea[]=$q[$key];}
    $condition=(string)($q['condition']??'');
    if($condition!==''&&$condition!=='Sin matrícula'){$ew[]='e.status=?';$ea[]=$condition;}
    $placement=!empty($q['grade'])||!empty($q['section']);
    if($condition==='Sin matrícula'){ $where[]='NOT EXISTS (SELECT 1 FROM enrollments e WHERE '.implode(' AND ',$ew).')';array_push($args,...$ea); }
    elseif($condition!==''||$placement){ $where[]='EXISTS (SELECT 1 FROM enrollments e WHERE '.implode(' AND ',$ew).')';array_push($args,...$ea); }
    elseif(!empty($q['year'])&&empty($q['search'])){
        // Solo el año: matriculados en ese año más las fichas nuevas que aún no tienen ninguna matrícula,
        // para que una ficha recién guardada no desaparezca del listado predeterminado.
        $where[]='(EXISTS (SELECT 1 FROM enrollments e WHERE '.implode(' AND ',$ew).') OR NOT EXISTS (SELECT 1 FROM enrollments none_e WHERE none_e.student_id=s.id))';array_push($args,...$ea);
    }
    // Con texto de búsqueda y sin grado, sección ni condición, se busca en todas las fichas del ámbito;
    // el estado se informa respecto del año consultado.
    return page($db,'FROM students s WHERE '.implode(' AND ',$where),((function_exists('currentActor')&&(currentActor($db)['role']??'')==='consulta')?'s.id,s.code,s.first_name,s.last_name,':'s.*,').$statusExpr.' AS status',$args,'s.last_name,s.first_name,s.id',$q);
}
// Compatibilidad: la lógica vive en el caso de uso GuardarEstudiante (arquitectura hexagonal).
function saveStudent(PDO $db,array $v,?string $id): array {
    return \IE22627\Http\EstudiantesController::guardar($db,$v,$id);
}
function assertNoClosedAttendance(PDO $db,array $e,string $date): void {
    if(one($db,'SELECT m.id FROM attendance_months m JOIN school_years y ON y.id=m.year_id WHERE m.year_id=? AND m.section_id=? AND m.closed_at IS NOT NULL AND '.attendanceMonthEndSql().'>=? LIMIT 1',[$e['year_id'],$e['section_id'],$date]))fail('La fecha afecta un mes de asistencia cerrado. Use una fecha posterior.',409);
}
