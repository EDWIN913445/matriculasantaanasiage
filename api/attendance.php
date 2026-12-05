<?php
declare(strict_types=1);
require_once __DIR__.'/enrollments.php';

function attendanceSheet(PDO $db,array $q): array {
    $year=required($q,'year_id',64);$section=required($q,'section_id',64);$month=(int)($q['month']??0);
    $y=one($db,'SELECT * FROM school_years WHERE id=?',[$year]);if(!$y)fail('Año no encontrado.',404);
    $sec=one($db,'SELECT s.*,g.grade_name FROM sections s JOIN grades g ON g.id=s.grade_id WHERE s.id=?',[$section]);if(!$sec)fail('Sección no encontrada.',404);
    $calendarYear=function_exists('attendanceCalendarYear')?attendanceCalendarYear($y,$month):(int)$y['year_number'];
    $days=calendarDays($calendarYear,$month);$start=$days[0]['date'];$end=$days[count($days)-1]['date'];
    $holidays=array_column(rows($db,'SELECT date,reason FROM non_teaching_days WHERE year_id=?',[$year]),'reason','date');
    $config=one($db,'SELECT work_days FROM school_week_config WHERE year_id=?',[$year]);$workdays=$config?array_map('intval',explode(',',$config['work_days'])):[1,2,3,4,5];
    foreach($days as &$day){$day['weekend']=!in_array((int)(new DateTimeImmutable($day['date']))->format('N'),$workdays,true);$day['reason']=$holidays[$day['date']]??($day['weekend']?'Fin de semana':(($day['date']<$y['start_date']||$day['date']>$y['end_date'])?'Fuera del periodo lectivo':''));$day['blocked']=$day['reason']!=='';}unset($day);
    $m=one($db,'SELECT * FROM attendance_months WHERE year_id=? AND section_id=? AND month=?',[$year,$section,$month]);
    // Fetch every interval for students who ever belonged to this section. A later
    // enrollment in another section must supersede an earlier terminal interval.
    $enrollments=rows($db,"SELECT e.*,s.code,CONCAT(s.last_name,' ',s.first_name) student_name FROM enrollments e JOIN students s ON s.id=e.student_id WHERE e.year_id=? AND e.enrollment_date<=? AND EXISTS(SELECT 1 FROM enrollments relevant WHERE relevant.student_id=e.student_id AND relevant.year_id=e.year_id AND (relevant.section_id=? OR EXISTS(SELECT 1 FROM section_changes c WHERE c.enrollment_id=relevant.id AND (c.previous_section_id=? OR c.new_section_id=?)))) ORDER BY s.last_name,s.first_name,e.student_id,e.enrollment_date,e.id",[$year,$end,$section,$section,$section]);
    foreach($enrollments as &$e){
        $e['changes']=rows($db,'SELECT * FROM section_changes WHERE enrollment_id=? ORDER BY date,id',[$e['id']]);
        $e['history']=rows($db,'SELECT * FROM enrollment_status_history WHERE enrollment_id=? ORDER BY effective_date,created_at,id',[$e['id']]);
    }unset($e);
    $students=attendanceStudents($enrollments,$days,$section);$eligible=[];
    $records=$m?rows($db,'SELECT student_id,date,state FROM attendance_records WHERE month_id=? ORDER BY date,student_id',[$m['id']]):[];
    $map=[];foreach($records as $r)$map[$r['student_id'].'|'.$r['date']]=$r['state'];
    foreach($students as $s)foreach($days as $day)if(!isset($s['locked'][$day['date']]))$eligible[]=$s['id'].'|'.$day['date'];
    $filled=count(array_filter($eligible,fn($key)=>isset($map[$key])));$status=$m&&$m['closed_at']?'Cerrado':($filled===0?'Sin datos':($filled<count($eligible)?'Registro parcial':'Pendiente de cierre'));
    return ['month'=>$m?:null,'days'=>$days,'students'=>array_values($students),'records'=>$records,'status'=>$status,'filled'=>$filled,'expected'=>count($eligible),'year'=>$calendarYear,'grade'=>$sec['grade_name'],'section'=>$sec['section_name']];
}
// Compatibilidad: la lógica vive en el caso de uso GuardarAsistencia.
function saveAttendance(PDO $db,array $v,bool $close=false): array {
    return \IE22627\Http\AsistenciaController::guardar($db,$v,$close);
}
// El algoritmo de intervalos vive en el dominio (ReglasAsistencia::estudiantesDeHoja).
function attendanceStudents(array $enrollments,array $days,string $section): array {
    return \IE22627\Domain\Asistencia\ReglasAsistencia::estudiantesDeHoja($enrollments,$days,$section);
}
