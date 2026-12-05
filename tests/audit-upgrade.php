<?php
declare(strict_types=1);
// H06/H07/RN10: actualización real de una base con la estructura de la entrega original
// (tests/fixtures/schema-entrega-2026-12-04.sql), con datos, cuentas de estudiante, permisos, ámbitos,
// códigos de curso duplicados y bloques antiguos ambiguos. Ejecuta database/migrate.php dos veces.
// Solo crea bases nuevas ie22627_test_upgrade_* / ie22627_test_original_*; las modificaciones estructurales
// se hacen únicamente dentro de la base recién creada por este archivo.
if(PHP_SAPI!=='cli')exit;
putenv('IE22627_ENV=test');date_default_timezone_set('America/Lima');
$host=getenv('IE22627_DB_HOST')?:'127.0.0.1';$port=getenv('IE22627_DB_PORT')?:'3306';
$user=getenv('IE22627_DB_USER')?:'root';$password=getenv('IE22627_DB_PASSWORD')?:'';
$root=new PDO("mysql:host=$host;port=$port;charset=utf8mb4",$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$stamp=date('Ymd_His').'_'.bin2hex(random_bytes(2));
$original='ie22627_test_original_'.$stamp;$name='ie22627_test_upgrade_'.$stamp;
$checks=0;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FALLO: '.$label);$checks++;echo "ACTUALIZACIÓN OK $checks · $label\n";}
function strip(string $sql):string{return preg_replace('/CREATE DATABASE IF NOT EXISTS ie_22627.*?;\s*USE ie_22627;/s','',$sql);}
function connect(string $db):PDO{global $host,$port,$user,$password;return new PDO("mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4",$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}
function structure(PDO $db,string $schema):array{
    $q=$db->prepare('SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME,COLUMN_NAME');$q->execute([$schema]);return $q->fetchAll();
}
function snapshot(PDO $db,string $sql):array{return $db->query($sql)->fetchAll();}
$originalSchema=strip(file_get_contents(__DIR__.'/fixtures/schema-entrega-2026-12-04.sql'));

// 1. Referencia: base vacía creada con el esquema original, migrado dos veces como en la entrega.
$root->exec("CREATE DATABASE `$original` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$ref=connect($original);$ref->exec($originalSchema);$ref->exec($originalSchema);

// 2. Base con datos: herramientas de prueba actuales y regreso a la estructura original.
$root->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");putenv('IE22627_DB_NAME='.$name);
require_once __DIR__.'/../api/config.php';
require_once __DIR__.'/catalog-fixture.php';
define('IE22627_LIBRARY_ONLY',true);require_once __DIR__.'/../api/data.php';
$db=db();$db->exec(strip(file_get_contents(__DIR__.'/../database/schema.sql')));replaceData($db,seedData());
require_once __DIR__.'/../database/local-access.php';seedLocalAccess($db);
foreach([
    // Correcciones 2026-12-05 (pagador, verificación, pasarela e historial de inscripciones).
    'DROP TABLE payment_notifications','DROP TABLE course_registration_history',
    'ALTER TABLE payments DROP FOREIGN KEY fk_payment_payer_guardian','ALTER TABLE payments DROP INDEX fk_payment_payer_guardian','ALTER TABLE payments DROP INDEX uq_payment_reference',
    'ALTER TABLE payments MODIFY status ENUM(\'PENDIENTE\',\'CONFIRMADO\') NOT NULL DEFAULT \'PENDIENTE\'',
    'ALTER TABLE payments DROP COLUMN reference, DROP COLUMN payer_name, DROP COLUMN payer_relationship, DROP COLUMN payer_guardian_id, DROP COLUMN reported_channel, DROP COLUMN verification_method, DROP COLUMN verified_payer_name, DROP COLUMN verified_amount, DROP COLUMN verification_note, DROP COLUMN provider, DROP COLUMN provider_payment_id, DROP COLUMN failure_reason, DROP COLUMN failed_by, DROP COLUMN failed_at',
    'ALTER TABLE courses DROP FOREIGN KEY fk_offer_catalog','ALTER TABLE courses DROP COLUMN catalog_id','DROP TABLE course_catalog',
    'DROP TABLE enrollment_shift_choices','ALTER TABLE payment_events DROP COLUMN result',
    "ALTER TABLE payment_events MODIFY action ENUM('CREADO','REGISTRADO','MODIFICADO','CONFIRMADO','ANULADO') NOT NULL",
] as $downgrade)$db->exec($downgrade);
check(structure($db,$name)===structure($ref,$original),'La base con datos tiene exactamente la estructura de la entrega original');

// 3. Datos existentes que la migración debe conservar.
$student='upg-stu';
$db->exec("INSERT INTO students(id,code,document_type,document_number,first_name,last_name,birth_date) VALUES('upg-stu','UPG-001','Otro','FICTICIO-UPG','Persona ficticia','Actualización','2014-02-10')");
$db->exec("INSERT INTO guardians(id,name,phone) VALUES('upg-gua','Tutor ficticio','000-PRUEBA')");
$db->exec("INSERT INTO student_guardians(student_id,guardian_id,relationship,is_primary) VALUES('upg-stu','upg-gua','Tutor',1)");
$db->exec("INSERT INTO enrollments(id,number,student_id,year_id,grade_id,section_id,phase_id,guardian_id,enrollment_date,enrollment_type) VALUES('upg-enr','UPG-M-001','upg-stu','y-2026','g-1','s-1a','ph-1','upg-gua','2026-11-20','Ingreso')");
$db->exec("INSERT INTO payments(id,enrollment_id,amount,method,operation_code,status,registered_by,registered_at,confirmed_by,confirmed_at) VALUES('upg-pay','upg-enr',1.00,'Yape','UPG-OP-1','CONFIRMADO','test-admin',NOW(),'test-admin',NOW())");
$db->exec("INSERT INTO payment_events(payment_id,action,actor_id,detail) VALUES('upg-pay','CONFIRMADO','test-admin','Evento anterior a la actualización')");
$db->prepare("INSERT INTO local_users(id,username,display_name,password_hash,role,active) VALUES('upg-est','upgrade.estudiante','Estudiante ficticio',?,'estudiante',1)")->execute([password_hash('Actualizacion-Prueba-2026!',PASSWORD_DEFAULT)]);
$db->prepare('INSERT INTO student_accounts(user_id,student_id) VALUES(?,?)')->execute(['upg-est',$student]);
$db->exec("INSERT IGNORE INTO user_permissions(user_id,permission) VALUES('test-secretaria','payments.confirm')");
$db->exec("INSERT IGNORE INTO user_scopes(user_id,year_id,section_id) VALUES('test-docente','y-2026','s-1a')");
// Códigos duplicados entre secciones (válidos en el modelo anterior, único por sección) y uno único.
$db->exec("UPDATE courses SET code=NULL");
$db->exec("INSERT INTO courses(id,section_id,course_name,hours,sort_order,code) VALUES('upg-dup-a','s-1a','Curso duplicado',1,90,'DUP-UPG'),('upg-dup-b','s-1b','Curso duplicado',1,90,'dup-upg'),('upg-unico','s-1a','Curso único',1,91,'UNICO-UPG'),('upg-amb-1','s-1a','Área ambigua',1,92,NULL),('upg-amb-2','s-1a','Área ambigua',1,93,NULL)");
$staff=$db->query('SELECT id FROM staff ORDER BY id LIMIT 1')->fetchColumn();
$block=$db->prepare("INSERT INTO schedule_blocks(id,year_id,staff_id,section_id,area_name,weekday,start_time,end_time) VALUES(?,'y-2026',?,'s-1a',?,5,?,?)");
$block->execute(['upg-b-unico',$staff,'Curso único','11:00','11:45']);
$block->execute(['upg-b-ambiguo',$staff,'Área ambigua','12:00','12:45']);
$block->execute(['upg-b-sin',$staff,'Área inexistente','12:45','13:30']);
$accounts='SELECT id,username,display_name,password_hash,role,active FROM local_users ORDER BY id';
$tables=['accounts'=>$accounts,'permisos'=>'SELECT * FROM user_permissions ORDER BY user_id,permission','ámbitos'=>'SELECT * FROM user_scopes ORDER BY user_id,year_id,section_id','vínculos'=>'SELECT * FROM student_accounts ORDER BY user_id','pagos'=>'SELECT id,enrollment_id,amount,method,operation_code,status,registered_by,registered_at,confirmed_by,confirmed_at,created_at FROM payments ORDER BY id','eventos'=>'SELECT id,payment_id,action,actor_id,detail FROM payment_events ORDER BY id','matrículas'=>'SELECT * FROM enrollments ORDER BY id'];
$before=array_map(fn($sql)=>snapshot($db,$sql),$tables);

// 4. Migración real, dos veces, como proceso independiente.
for($run=1;$run<=2;$run++){
    $out=[];exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../database/migrate.php').' 2>&1',$out,$exit);
    check($exit===0,"migrate.php ejecución $run termina sin error".($exit?': '.implode(' ',$out):''));
}
foreach($tables as $label=>$sql)check($before[$label]!==[] && snapshot($db,$sql)===$before[$label],"Se conservan $label (".count($before[$label])." filas) tras dos migraciones");
check($db->query("SELECT role FROM local_users WHERE id='upg-est'")->fetchColumn()==='estudiante','El rol estudiante sigue admitido');
$upgPay=$db->query("SELECT reference,reported_channel,verification_method,verified_payer_name,payer_name FROM payments WHERE id='upg-pay'")->fetch(PDO::FETCH_ASSOC);
check(preg_match('/^MAT-2026-[A-Z0-9]{8}$/',(string)$upgPay['reference'])===1&&$upgPay['reported_channel']==='Secretaria'&&$upgPay['verification_method']==='Manual'&&$upgPay['verified_payer_name']===null&&$upgPay['payer_name']===null,'Pagos anteriores: reciben referencia única y verificación manual, sin inventar pagador');
check((int)$db->query('SELECT COUNT(*) FROM payments WHERE reference IS NULL')->fetchColumn()===0,'Todos los pagos existentes tienen referencia tras la migración');

// 5. H07: vínculo solo inequívoco.
$link=fn(string $id)=>$db->query("SELECT course_id FROM schedule_blocks WHERE id='$id'")->fetchColumn();
check($link('upg-b-unico')==='upg-unico','Bloque con una sola coincidencia queda vinculado');
check($link('upg-b-ambiguo')===null,'Bloque con dos candidatos conserva course_id NULL');
check($link('upg-b-sin')===null,'Bloque sin candidatos conserva course_id NULL');
require_once __DIR__.'/../api/online_enrollment_report.php';
$report=scheduleLinkReport($db,'y-2026');$unlinked=array_column($report['unlinked'],null,'id');
check(count($unlinked['upg-b-ambiguo']['candidates']??[])===2 && str_contains($unlinked['upg-b-ambiguo']['reason'],'Varias'),'El reporte declara la ambigüedad con sus dos candidatos');
check(($unlinked['upg-b-sin']['reason']??'')==='Sin coincidencia activa','El reporte declara el bloque sin coincidencia');

// 6. RN10: unicidad global sin fusionar ni perder el código anterior.
$catalog=array_column(snapshot($db,"SELECT id,code,legacy_code FROM course_catalog WHERE id LIKE 'upg-%'"),null,'id');
check($catalog['upg-unico']['code']==='UNICO-UPG','Código único se adopta en el catálogo institucional');
check($catalog['upg-dup-a']['code']===null && $catalog['upg-dup-b']['code']===null,'Códigos duplicados no se adoptan arbitrariamente');
check($catalog['upg-dup-a']['legacy_code']==='DUP-UPG' && $catalog['upg-dup-b']['legacy_code']==='dup-upg','El código anterior duplicado se conserva en legacy_code');
$uncoded=array_column($report['uncoded'],null,'id');
check(isset($uncoded['upg-dup-a'],$uncoded['upg-dup-b']),'El reporte lista los cursos pendientes de código institucional');
check((int)$db->query("SELECT COUNT(*) FROM courses WHERE catalog_id IS NULL")->fetchColumn()===0,'Toda oferta queda enlazada a su curso de catálogo');
try{$db->exec("UPDATE course_catalog SET code='unico-upg' WHERE id='upg-dup-a'");$dup=false;}catch(PDOException){$dup=true;}
check($dup,'El catálogo rechaza un código repetido sin distinguir mayúsculas');

check($db->query("SELECT code FROM courses WHERE id='upg-dup-a'")->fetchColumn()===null,'El espejo courses.code no conserva el duplicado no adoptado');
// Administración guarda tras la migración: sin cambios se acepta; un código repetido se rechaza con 409 claro.
$data=fetchData($db);replaceData($db,$data);
check($db->query("SELECT legacy_code FROM course_catalog WHERE id='upg-dup-a'")->fetchColumn()==='DUP-UPG','Guardar sin cambios conserva el código anterior');
foreach($data['grades'] as &$g)foreach($g['sections'] as &$s)foreach($s['courses'] as &$c)if(in_array($c['id'],['upg-dup-a','upg-dup-b'],true))$c['code']=$c['id']==='upg-dup-a'?'NUEVO-UPG':'nuevo-upg';unset($g,$s,$c);
try{replaceData($db,$data);$status=200;}catch(DomainError $e){$status=$e->status;$msg=$e->getMessage();}
check($status===409 && str_contains($msg??'','se repite'),'Dos cursos con el mismo código en un guardado se rechazan con 409');
foreach($data['grades'] as &$g)foreach($g['sections'] as &$s)foreach($s['courses'] as &$c)if($c['id']==='upg-dup-b')$c['code']='OTRO-UPG';unset($g,$s,$c);
replaceData($db,$data);
check($db->query("SELECT COUNT(*) FROM course_catalog k JOIN courses c ON c.catalog_id=k.id WHERE c.id IN ('upg-dup-a','upg-dup-b') AND k.code=c.code AND k.code IS NOT NULL")->fetchColumn()==2,'Asignar códigos distintos regulariza los cursos pendientes');
echo "$checks comprobaciones de actualización correctas. Bases conservadas: $original, $name\n";
