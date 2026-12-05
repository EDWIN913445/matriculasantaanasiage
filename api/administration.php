<?php
declare(strict_types=1);
require_once __DIR__.'/attendance.php';

function validTime(array $v,string $key): string {
    $t=required($v,$key,8);
    if(!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::00)?$/D',$t))fail('Hora no válida. Use HH:MM.');
    return substr($t,0,5).':00';
}
function timeRange(array $v): array {
    $start=validTime($v,'start_time');$end=validTime($v,'end_time');
    if($end<=$start)fail('La hora de fin debe ser posterior a la hora de inicio.');
    return [$start,$end];
}
function saveRoom(PDO $db,array $v,string $id=''): array {
    return transaction($db,function()use($db,$v,$id){
        rows($db,'SELECT id FROM school_years ORDER BY id FOR UPDATE');
        if($id&&!one($db,'SELECT id FROM rooms WHERE id=?',[$id]))fail('Ambiente no encontrado.',404);
        $capacity=filter_var($v['capacity']??null,FILTER_VALIDATE_INT);
        if($capacity===false||$capacity<1||$capacity>10000)fail('La capacidad debe ser un entero entre 1 y 10000.');
        if($id&&one($db,'SELECT s.id FROM section_rooms r JOIN sections s ON s.id=r.section_id WHERE r.room_id=? AND s.capacity>?',[$id,$capacity]))fail('La capacidad es menor que el aforo de una sección vinculada.',409);
        $surface=$v['surface_m2']??null;if($surface!==null&&$surface!==''&&(!is_numeric($surface)||(float)$surface<=0||(float)$surface>1000000))fail('La superficie debe ser un número positivo.');
        $condition=empty($v['physical_condition'])?null:choice(required($v,'physical_condition'),['Bueno','Regular','Malo']);
        $location=optional($v,'location',180);
        $values=[required($v,'code',40),required($v,'name',100),required($v,'type',80),required($v,'site_id',64),$capacity,choice(required($v,'status'),['Activo','Inactivo'])];
        // An explicit uniqueness check produces a useful error, including for edits.
        if(one($db,'SELECT id FROM rooms WHERE site_id=? AND code=? AND id<>?',[$v['site_id'],trim($v['code']),$id]))fail('El código ya existe en esta sede.',409);
        if($id)run($db,'UPDATE rooms SET code=?,name=?,type=?,site_id=?,capacity=?,status=?,location=?,surface_m2=?,physical_condition=? WHERE id=?',[...$values,$location,$surface?:null,$condition,$id]);
        else {$id=uid('room');run($db,'INSERT INTO rooms(code,name,type,site_id,capacity,status,location,surface_m2,physical_condition,id) VALUES(?,?,?,?,?,?,?,?,?,?)',[...$values,$location,$surface?:null,$condition,$id]);}
        return one($db,'SELECT * FROM rooms WHERE id=?',[$id]);
    });
}
function saveShift(PDO $db,array $v,string $id=''): array {
    return transaction($db,function()use($db,$v,$id){
        $year=required($v,'year_id',64);lockYear($db,$year);[$start,$end]=timeRange($v);
        $old=$id?one($db,'SELECT * FROM school_shifts WHERE id=? FOR UPDATE',[$id]):[];
        if($id&&!$old)fail('Turno no encontrado.',404);
        if($old&&$old['year_id']!==$year)fail('No se puede cambiar el año de un turno.');
        if($id&&one($db,'SELECT id FROM school_time_slots WHERE shift_id=? AND (start_time<? OR end_time>?)',[$id,$start,$end]))fail('El turno dejaría franjas fuera de su rango.',409);
        if($id&&one($db,'SELECT b.id FROM schedule_blocks b JOIN section_shifts s ON s.section_id=b.section_id AND s.year_id=b.year_id WHERE s.shift_id=? AND (b.start_time<? OR b.end_time>?)',[$id,$start,$end]))fail('El rango dejaría bloques del horario fuera del turno.',409);
        $values=[$year,required($v,'name',80),$start,$end,choice(required($v,'status'),['Activo','Inactivo'])];
        if($id)run($db,'UPDATE school_shifts SET year_id=?,name=?,start_time=?,end_time=?,status=? WHERE id=?',[...$values,$id]);
        else {$id=uid('shift');run($db,'INSERT INTO school_shifts(year_id,name,start_time,end_time,status,id) VALUES(?,?,?,?,?,?)',[...$values,$id]);}
        return one($db,'SELECT * FROM school_shifts WHERE id=?',[$id]);
    });
}
function saveSectionCatalogs(PDO $db,array $v): array {
    return transaction($db,function()use($db,$v){
        $year=required($v,'year_id',64);lockYear($db,$year);
        $sid=required($v,'section_id',64);$s=one($db,'SELECT * FROM sections WHERE id=? FOR UPDATE',[$sid]);if(!$s)fail('Sección no encontrada.',404);
        $room=optional($v,'room_id',64);$shift=optional($v,'shift_id',64);
        $oldRoom=one($db,'SELECT room_id FROM section_rooms WHERE section_id=?',[$sid])['room_id']??'';
        if($room){$r=one($db,'SELECT * FROM rooms WHERE id=? FOR UPDATE',[$room]);if(!$r||($r['status']!=='Activo'&&$room!==$oldRoom))fail('Seleccione un ambiente activo.');if((int)$r['capacity']<(int)$s['capacity'])fail('El ambiente no cubre el aforo de la sección.',409);if($room!==$oldRoom)assertRoomFreeForSection($db,$sid,$room);run($db,'INSERT INTO section_rooms(section_id,room_id) VALUES(?,?) ON DUPLICATE KEY UPDATE room_id=VALUES(room_id)',[$sid,$room]);}
        else run($db,'DELETE FROM section_rooms WHERE section_id=?',[$sid]);
        $oldShift=one($db,'SELECT shift_id FROM section_shifts WHERE section_id=? AND year_id=?',[$sid,$year])['shift_id']??'';
        if($shift){$t=one($db,'SELECT * FROM school_shifts WHERE id=? FOR UPDATE',[$shift]);if(!$t||$t['year_id']!==$year||($t['status']!=='Activo'&&$shift!==$oldShift))fail('Seleccione un turno activo del año elegido.');if(one($db,'SELECT id FROM schedule_blocks WHERE year_id=? AND section_id=? AND (start_time<? OR end_time>?)',[$year,$sid,$t['start_time'],$t['end_time']]))fail('El turno no cubre los bloques existentes.',409);
            if(function_exists('yearPlan')&&one($db,'SELECT year_id FROM school_week_config WHERE year_id=?',[$year])){$plan=yearPlan($db,$year);foreach(rows($db,'SELECT * FROM schedule_blocks WHERE year_id=? AND section_id=?',[$year,$sid]) as $b)assertClassSlots($plan['slots'],$plan['work_days'],(int)$b['weekday'],$shift,$b['start_time'],$b['end_time']);}
            run($db,'INSERT INTO section_shifts(section_id,year_id,shift_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE shift_id=VALUES(shift_id)',[$sid,$year,$shift]);}
        else {if(one($db,'SELECT id FROM schedule_blocks WHERE year_id=? AND section_id=?',[$year,$sid]))fail('Conserve el turno mientras existan bloques horarios.',409);run($db,'DELETE FROM section_shifts WHERE section_id=? AND year_id=?',[$sid,$year]);}
        return ['ok'=>true];
    });
}
// El vínculo sección–ambiente no depende del año: al reasignar el ambiente se revisan los bloques de la
// sección en todos los años registrados contra los bloques de otras secciones que ya usan ese ambiente.
function assertRoomFreeForSection(PDO $db,string $section,string $room): void {
    $cross=one($db,"SELECT y.year_number,mine.weekday,TIME_FORMAT(mine.start_time,'%H:%i') start_time,TIME_FORMAT(mine.end_time,'%H:%i') end_time,os.grade_name,os.section_name
        FROM schedule_blocks mine JOIN schedule_blocks other ON other.year_id=mine.year_id AND other.weekday=mine.weekday AND other.section_id<>mine.section_id AND other.start_time<mine.end_time AND other.end_time>mine.start_time
        JOIN section_rooms sr ON sr.section_id=other.section_id AND sr.room_id=? JOIN sections os ON os.id=other.section_id JOIN school_years y ON y.id=mine.year_id
        WHERE mine.section_id=? ORDER BY y.year_number,mine.weekday,mine.start_time LIMIT 1",[$room,$section]);
    if($cross){$days=[1=>'lunes',2=>'martes',3=>'miércoles',4=>'jueves',5=>'viernes',6=>'sábado',7=>'domingo'];
        fail('El ambiente ya está ocupado por '.$cross['grade_name'].' '.$cross['section_name'].' el '.($days[(int)$cross['weekday']]??$cross['weekday']).' de '.$cross['start_time'].' a '.$cross['end_time'].' (año '.$cross['year_number'].'). Reprograme uno de los bloques o elija otro ambiente.',409);}
}
function assertCalendarChange(PDO $db,string $year,string $date): void {
    if(one($db,'SELECT m.id FROM attendance_months m JOIN school_years y ON y.id=m.year_id WHERE m.year_id=? AND m.closed_at IS NOT NULL AND ? BETWEEN DATE_SUB('.attendanceMonthEndSql().',INTERVAL DAY('.attendanceMonthEndSql().')-1 DAY) AND '.attendanceMonthEndSql(),[$year,$date]))fail('Existe una sección con ese mes cerrado. La fecha especial se conserva sin cambios.',409);
    if(one($db,'SELECT ar.id FROM attendance_records ar JOIN attendance_months m ON m.id=ar.month_id WHERE m.year_id=? AND ar.date=?',[$year,$date]))fail('Ya hay asistencias registradas en esa fecha. La información se conserva; límpielas antes de cambiar su condición.',409);
}
function saveSpecialDate(PDO $db,array $v,string $id=''): array {
    return transaction($db,function()use($db,$v,$id){
        $year=required($v,'year_id',64);$y=lockYear($db,$year);$date=dateValue(required($v,'date'));
        if($date<$y['start_date']||$date>$y['end_date'])fail('Fecha fuera del periodo lectivo.');
        $old=$id?one($db,'SELECT * FROM special_dates WHERE id=?',[$id]):[];
        if($id&&!$old)fail('Fecha especial no encontrada.',404);
        if($old&&$old['year_id']!==$year)fail('No se puede cambiar el año de una fecha especial.');
        if(!in_array($v['teaching']??null,[true,false,0,1,'0','1'],true))fail('Seleccione la condición lectiva.');
        $teaching=(int)(bool)$v['teaching'];$status=choice(required($v,'status'),['Activo','Retirado']);
        // Both the old and new dates are protected, including edits/withdrawals.
        foreach(array_unique([$date,...($old?[$old['date']]:[])]) as $d)assertCalendarChange($db,$year,$d);
        if($old)run($db,'DELETE FROM non_teaching_days WHERE year_id=? AND date=?',[$year,$old['date']]);
        $description=required($v,'description');$type=required($v,'type',80);
        if($id)run($db,'UPDATE special_dates SET date=?,description=?,type=?,teaching=?,status=? WHERE id=?',[$date,$description,$type,$teaching,$status,$id]);
        else {$id=uid('date');run($db,'INSERT INTO special_dates(id,year_id,date,description,type,teaching,status) VALUES(?,?,?,?,?,?,?)',[$id,$year,$date,$description,$type,$teaching,$status]);}
        if(!$teaching&&$status==='Activo')run($db,'INSERT INTO non_teaching_days(year_id,date,reason) VALUES(?,?,?) ON DUPLICATE KEY UPDATE reason=VALUES(reason)',[$year,$date,$description]);
        return one($db,'SELECT * FROM special_dates WHERE id=?',[$id]);
    });
}
// Compatibilidad: la lógica vive en el caso de uso ProgramarBloqueHorario.
function saveSchedule(PDO $db,array $v,string $id=''): array {
    return \IE22627\Http\HorarioController::guardar($db,$v,$id);
}
