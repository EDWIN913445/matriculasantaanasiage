<?php
// CLI (Fase 6): informa bloques horarios sin curso vinculado y la cobertura de horas por curso.
// Solo lectura. Uso: php database/report-schedule-links.php <id-del-año>
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$year=$argv[1]??'';
if(!preg_match('/^[A-Za-z0-9_-]{1,64}$/',$year)){fwrite(STDERR,"Uso: php database/report-schedule-links.php <id-del-año>\n");exit(2);}
$name=getenv('IE22627_DB_NAME')?:'ie_22627';
$host=getenv('IE22627_DB_HOST')?:'127.0.0.1';$port=getenv('IE22627_DB_PORT')?:'3306';
$db=new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",getenv('IE22627_DB_USER')?:'root',getenv('IE22627_DB_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
if(!function_exists('one')){function one(PDO $db,string $sql,array $a=[]):?array{$q=$db->prepare($sql);$q->execute($a);return $q->fetch()?:null;}}
if(!function_exists('rows')){function rows(PDO $db,string $sql,array $a=[]):array{$q=$db->prepare($sql);$q->execute($a);return $q->fetchAll();}}
require_once __DIR__.'/../api/online_enrollment_report.php';
$r=scheduleLinkReport($db,$year);
$days=[1=>'Lun',2=>'Mar',3=>'Mié',4=>'Jue',5=>'Vie',6=>'Sáb',7=>'Dom'];
echo "Año $year · hora pedagógica: {$r['pedagogical_minutes']} min\n\nBloques sin curso vinculado: ".count($r['unlinked'])."\n";
foreach($r['unlinked'] as $b)echo "  - {$b['grade_name']} {$b['section_name']} · {$b['area_name']} · ".($days[(int)$b['weekday']]??$b['weekday'])." ".substr($b['start_time'],0,5)."-".substr($b['end_time'],0,5)." · {$b['staff_name']}\n";
$pend=array_filter($r['coverage'],fn($c)=>$c['status']==='Activo'&&$c['programmed_minutes']!==$c['required_minutes']);
echo "\nCursos activos con horas incompletas o excedidas: ".count($pend)."\n";
foreach($pend as $c)echo "  - {$c['grade_name']} {$c['section_name']} · {$c['course_name']}: {$c['programmed_minutes']} de {$c['required_minutes']} min\n";
echo "
Cursos sin código institucional (RN10, pendientes de regularizar): ".count($r['uncoded'])."
";
foreach($r['uncoded'] as $c)echo "  - {$c['course_name']} · código anterior: ".($c['legacy_code']??'ninguno')." · ofertas: {$c['offers']}
";
