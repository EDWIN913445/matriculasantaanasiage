<?php
declare(strict_types=1);
require_once __DIR__.'/security.php';

function yearPlan(PDO $db,string $year): array {
 $c=one($db,'SELECT * FROM school_week_config WHERE year_id=?',[$year]);
 return ['work_days'=>$c?array_map('intval',explode(',',$c['work_days'])):[1,2,3,4,5],
 'pedagogical_minutes'=>(int)($c['pedagogical_minutes']??45),
 'slots'=>rows($db,'SELECT * FROM school_time_slots WHERE year_id=? ORDER BY weekday,start_time',[$year]),
 'shifts'=>rows($db,'SELECT * FROM school_shifts WHERE year_id=? ORDER BY start_time',[$year])];
}
function saveYearPlan(PDO $db,array $v): array {
 return transaction($db,function()use($db,$v){
  $year=required($v,'year_id',64);lockYear($db,$year);
  $days=$v['work_days']??[];$minutes=filter_var($v['pedagogical_minutes']??45,FILTER_VALIDATE_INT);
  if(!is_array($days)||!count($days)||count($days)!==count(array_unique($days))||array_diff($days,[1,2,3,4,5,6,7])||!$minutes||$minutes<15||$minutes>120)fail('Seleccione días laborables y una duración pedagógica entre 15 y 120 minutos.');
  $slots=$v['slots']??[];if(!is_array($slots)||count($slots)>500)fail('Franjas no válidas.');
  $validated=[];
  foreach($slots as $s){
   $day=filter_var($s['weekday']??null,FILTER_VALIDATE_INT);if(!in_array($day,$days,true))fail('La franja debe estar en un día laborable.');
   $shift=required($s,'shift_id',64);$t=one($db,'SELECT * FROM school_shifts WHERE id=? AND year_id=?',[$shift,$year]);
   [$start,$end]=timeRange($s);if(!$t||$start<$t['start_time']||$end>$t['end_time'])fail('La franja está fuera del turno.',409);
   $kind=choice(required($s,'kind'),['Clase','Recreo']);
   foreach($validated as $old)if($old['weekday']===$day&&$old['shift_id']===$shift&&$start<$old['end_time']&&$end>$old['start_time'])fail('Las franjas de un mismo turno no pueden cruzarse.',409);
   if($kind==='Clase'&&((strtotime($end)-strtotime($start))/60)%$minutes!==0)fail('La franja de clase debe contener un número entero de horas pedagógicas.');
   $validated[]=['weekday'=>$day,'shift_id'=>$shift,'kind'=>$kind,'start_time'=>$start,'end_time'=>$end];
  }
  foreach(rows($db,'SELECT b.*,ss.shift_id FROM schedule_blocks b JOIN section_shifts ss ON ss.year_id=b.year_id AND ss.section_id=b.section_id WHERE b.year_id=?',[$year]) as $b)assertClassSlots($validated,$days,(int)$b['weekday'],$b['shift_id'],$b['start_time'],$b['end_time']);
  // Changing workdays must not reclassify recorded or closed attendance.
  $old=yearPlan($db,$year);
  if($old['pedagogical_minutes']!==$minutes)assertPedagogicalMinutesChange($db,$year,$old['pedagogical_minutes'],$minutes);
  if($old['work_days']!==$days&&(one($db,'SELECT id FROM attendance_months WHERE year_id=? AND closed_at IS NOT NULL',[$year])||one($db,'SELECT ar.id FROM attendance_records ar JOIN attendance_months am ON am.id=ar.month_id WHERE am.year_id=?',[$year])))fail('Los días laborables afectan asistencia registrada; conserve el calendario.',409);
  run($db,'INSERT INTO school_week_config(year_id,work_days,pedagogical_minutes) VALUES(?,?,?) ON DUPLICATE KEY UPDATE work_days=VALUES(work_days),pedagogical_minutes=VALUES(pedagogical_minutes)',[$year,implode(',',$days),$minutes]);
  run($db,'DELETE FROM school_time_slots WHERE year_id=?',[$year]);
  foreach($validated as $s)run($db,'INSERT INTO school_time_slots(id,year_id,shift_id,weekday,kind,start_time,end_time) VALUES(?,?,?,?,?,?,?)',[uid('slot'),$year,$s['shift_id'],$s['weekday'],$s['kind'],$s['start_time'],$s['end_time']]);
  return yearPlan($db,$year);
 });
}
// Cambiar la hora pedagógica no puede dejar cursos programados con una duración incompatible:
// cada bloque debe contener horas pedagógicas enteras y el total debe ser horas del curso × minutos.
// Si algún curso con bloques deja de cumplirlo, se bloquea el cambio y se pide reprogramar primero.
function assertPedagogicalMinutesChange(PDO $db,string $year,int $oldMinutes,int $minutes): void {
 $courses=rows($db,'SELECT c.id,c.course_name,c.hours,g.grade_name,s.section_name,SUM(TIME_TO_SEC(TIMEDIFF(b.end_time,b.start_time))/60) total,SUM(MOD(TIME_TO_SEC(TIMEDIFF(b.end_time,b.start_time))/60,?)<>0) partial FROM schedule_blocks b JOIN courses c ON c.id=b.course_id JOIN sections s ON s.id=c.section_id JOIN grades g ON g.id=s.grade_id WHERE b.year_id=? GROUP BY c.id,c.course_name,c.hours,g.grade_name,s.section_name ORDER BY g.grade_name,s.section_name,c.course_name',[$minutes,$year]);
 // Incompatible: bloques con fracciones de hora, total que excede lo requerido, o un curso que estaba
 // completo con la duración anterior y dejaría de estarlo con la nueva.
 $bad=array_values(array_filter($courses,function($c)use($oldMinutes,$minutes){$t=(int)round((float)$c['total']);$h=(int)$c['hours'];return (int)$c['partial']>0||$t>$h*$minutes||($t===$h*$oldMinutes&&$t!==$h*$minutes);}));
 $unlinked=(int)one($db,'SELECT COUNT(*) n FROM schedule_blocks WHERE year_id=? AND course_id IS NULL AND MOD(TIME_TO_SEC(TIMEDIFF(end_time,start_time))/60,?)<>0',[$year,$minutes])['n'];
 if(!$bad&&!$unlinked)return;
 $list=implode('; ',array_map(fn($c)=>$c['course_name'].' ('.$c['grade_name'].' '.$c['section_name'].'): '.(int)round((float)$c['total']).' min programados, '.((int)$c['hours']*$minutes).' requeridos',array_slice($bad,0,3)));
 fail('No se puede cambiar la hora pedagógica de '.$oldMinutes.' a '.$minutes.' minutos: '.(count($bad)?count($bad).' curso(s) programado(s) quedarían con una duración incompatible ('.$list.(count($bad)>3?'; …':'').')':'').($unlinked?($bad?' y ':'').$unlinked.' bloque(s) sin curso no contienen horas pedagógicas enteras':'').'. Reprograme o elimine esos bloques en «Horario» y vuelva a guardar el plan.',409);
}
function assertClassSlots(array $slots,array $days,int $day,string $shift,string $start,string $end): void {
 if(!in_array($day,$days,true))fail('El bloque está fuera de los días laborables.',409);
 usort($slots,fn($a,$b)=>$a['start_time']<=>$b['start_time']);
 $position=$start;
 foreach($slots as $s){if((int)$s['weekday']!==$day||$s['shift_id']!==$shift||$s['kind']!=='Clase')continue;if($s['start_time']<=$position&&$s['end_time']>$position)$position=$s['end_time'];}
 if($position<$end)fail('El bloque debe cubrir franjas de clase consecutivas sin recreos.',409);
}
function annualVacancies(PDO $db,string $year): array {
 return rows($db,'SELECT g.id grade_id,g.grade_name,COALESCE(v.regular_count,0) regular,COALESCE(v.special_count,0) special FROM grades g LEFT JOIN annual_vacancies v ON v.grade_id=g.id AND v.year_id=? ORDER BY g.sort_order',[$year]);
}
function saveAnnualVacancies(PDO $db,array $v): array {
 return transaction($db,function()use($db,$v){
  $year=required($v,'year_id',64);lockYear($db,$year);
  if(!isset($v['items'])||!is_array($v['items'])||count($v['items'])>100)fail('Vacantes no válidas.');
  foreach($v['items'] as $i){$values=[];foreach(['regular','special'] as $key){$n=filter_var($i[$key]??null,FILTER_VALIDATE_INT);if($n===false||$n<0||$n>100000)fail('Las vacantes deben ser enteros no negativos.');$values[]=$n;}
   run($db,'INSERT INTO annual_vacancies(year_id,grade_id,regular_count,special_count) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE regular_count=VALUES(regular_count),special_count=VALUES(special_count)',[$year,required($i,'grade_id',64),...$values]);
  }return annualVacancies($db,$year);
 });
}
function attendanceCalendarYear(array $y,int $month): int {
 foreach(schoolPeriodMonths($y) as $date)if((int)$date->format('n')===$month)return (int)$date->format('Y');
 fail('El mes está fuera del periodo lectivo.');
}
function attendanceSummary(PDO $db,array $q): array {
 $year=required($q,'year_id',64);$section=required($q,'section_id',64);assertScope($db,$year,$section);
 $y=one($db,'SELECT * FROM school_years WHERE id=?',[$year]);if(!$y)fail('Año no encontrado.',404);
 $result=[];
 foreach(schoolPeriodMonths($y) as $date){$m=(int)$date->format('n');$s=attendanceSheet($db,['year_id'=>$year,'section_id'=>$section,'month'=>$m]);$result[]=['month'=>$m,'calendar_year'=>(int)$date->format('Y'),'status'=>$s['status'],'filled'=>$s['filled'],'expected'=>$s['expected']];}
 return $result;
}
