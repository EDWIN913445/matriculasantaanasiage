<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

const STUDENT_STATES = ['Activo','Retirado','Trasladado','Fallecido'];
const ATTENDANCE_STATES = ['A','F','T','FJ','TJ','NA','SM','TR','RE','FA'];
class DomainError extends RuntimeException {
    public function __construct(string $message, public int $status = 422) { parent::__construct($message); }
}
function fail(string $message, int $status = 422): never { throw new DomainError($message, $status); }
function rows(PDO $db, string $sql, array $args = []): array { $q=$db->prepare($sql); $q->execute($args); return $q->fetchAll(); }
function one(PDO $db, string $sql, array $args = []): array { return rows($db,$sql,$args)[0] ?? []; }
function run(PDO $db, string $sql, array $args = []): void { $q=$db->prepare($sql); $q->execute($args); }
function uid(string $prefix): string { return $prefix.'-'.bin2hex(random_bytes(10)); }
function required(array $v, string $key, int $max = 180): string {
    $s=$v[$key]??''; if(!is_string($s) || trim($s)==='' || mb_strlen($s)>$max) fail("Revise el campo {$key} (obligatorio, máximo {$max} caracteres)."); return trim($s);
}
function optional(array $v, string $key, int $max=1000): string { $s=$v[$key]??''; if(!is_string($s)||mb_strlen($s)>$max) fail("Revise el campo {$key}."); return trim($s); }
function choice(string $value, array $choices): string { if(!in_array($value,$choices,true)) fail('Estado u opción no válida.'); return $value; }
function dateValue(string $s): string { $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s); if(!$d||$d->format('Y-m-d')!==$s) fail('Fecha no válida.'); return $s; }
function transaction(PDO $db, callable $fn): mixed {
    // Los bloqueos de año serializan las escrituras. Leer el estado confirmado tras esperar,
    // sin reutilizar la instantánea anterior a adquirir el bloqueo (carreras por vacantes/pagos).
    $db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $db->beginTransaction(); try { lockRequestActor($db); $result=$fn(); $db->commit(); return $result; } catch(Throwable $e) { if($db->inTransaction())$db->rollBack(); throw $e; }
}
function lockRequestActor(PDO $db): void {
    // Access changes wait for writes already in progress; subsequent writes see revocation.
    if(PHP_SAPI==='cli'||($_GET['resource']??'')==='session'||empty($_SESSION['user_id']))return;
    one($db,'SELECT id FROM local_users WHERE id=? LOCK IN SHARE MODE',[$_SESSION['user_id']]);
    if(function_exists('currentActor')&&!currentActor($db))fail('Inicie sesión para acceder al sistema.',401);
}
function schoolPeriodMonths(array $y): array {
    $start=dateValue($y['start_date']);$end=dateValue($y['end_date']);
    if($start>$end)fail('El fin del periodo debe ser posterior al inicio.');
    $date=(new DateTimeImmutable($start))->modify('first day of this month');$last=new DateTimeImmutable($end);$months=[];
    while($date<=$last){$months[]=$date;if(count($months)>12)fail('El periodo lectivo admite hasta doce meses calendario distintos.');$date=$date->modify('+1 month');}
    return $months;
}
function attendanceMonthEndSql(string $year='y',string $month='m'): string {
    return "LAST_DAY(CONCAT(YEAR({$year}.start_date)+(IF({$month}.month<MONTH({$year}.start_date),1,0)),'-',LPAD({$month}.month,2,'0'),'-01'))";
}
function page(PDO $db, string $from, string $select, array $args, string $order, array $query): array {
    $p=max(1,(int)($query['page']??1)); $size=min(100,max(1,(int)($query['size']??15)));
    $total=(int)one($db,'SELECT COUNT(*) total '.$from,$args)['total'];
    return ['items'=>rows($db,"SELECT {$select} {$from} ORDER BY {$order} LIMIT {$size} OFFSET ".(($p-1)*$size),$args),'total'=>$total,'page'=>$p,'size'=>$size];
}
function enrollmentHistory(PDO $db, string $id, ?string $from, string $to, string $reason, string $date): void {
    run($db,'INSERT INTO enrollment_status_history (id,enrollment_id,previous_status,new_status,reason,effective_date) VALUES (?,?,?,?,?,?)',[uid('eh'),$id,$from,$to,$reason,$date]);
}
function lockYear(PDO $db,string $id,bool $active=true): array {
    $y=one($db,'SELECT * FROM school_years WHERE id=? FOR UPDATE',[$id]); if(!$y)fail('Año escolar no encontrado.',404);
    if($active&&$y['status_name']!=='Activo')fail('El año escolar está inactivo o cerrado.',409); return $y;
}
function sectionCapacity(PDO $db,string $year,string $section,?string $grade=null): array {
    $s=one($db,"SELECT s.*,COALESCE(ss.status_name,'Activo') section_status,COALESCE(gs.status_name,'Activo') grade_status FROM sections s LEFT JOIN section_settings ss ON ss.section_id=s.id LEFT JOIN grade_settings gs ON gs.grade_id=s.grade_id WHERE s.id=? FOR UPDATE",[$section]);
    if(!$s)fail('Sección no encontrada.',404);
    if($grade!==null&&$s['grade_id']!==$grade)fail('La sección no pertenece al grado seleccionado.');
    if($s['section_status']!=='Activo'||$s['grade_status']!=='Activo')fail('El grado o la sección está inactivo o cerrado.',409);
    $n=(int)one($db,"SELECT COUNT(*) n FROM enrollments WHERE year_id=? AND section_id=? AND status='Activo'",[$year,$section])['n'];
    $s['available']=max(0,(int)$s['capacity']-$n); return $s;
}
function ensureSeat(array $section): void { if($section['available']<1)fail('La sección no tiene vacantes.',409); }
function calendarDays(int $year,int $month): array {
    if($year<1900||$year>2200||$month<1||$month>12)fail('Mes o año no válido.');
    $d=new DateTimeImmutable(sprintf('%04d-%02d-01',$year,$month)); $result=[];
    for($i=1;$i<=(int)$d->format('t');$i++){ $day=$d->setDate($year,$month,$i); $result[]=['date'=>$day->format('Y-m-d'),'day'=>$i,'weekend'=>(int)$day->format('N')>=6]; } return $result;
}
