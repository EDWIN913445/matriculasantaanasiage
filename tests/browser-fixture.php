<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
putenv('IE22627_ENV=test');
require_once __DIR__.'/../api/config.php';
$name='ie22627_ui_'.date('Ymd_His').'_'.bin2hex(random_bytes(2));
$host=getenv('IE22627_DB_HOST')?:'127.0.0.1';$port=getenv('IE22627_DB_PORT')?:'3306';
$root=new PDO("mysql:host=$host;port=$port;charset=utf8mb4",getenv('IE22627_DB_USER')?:'root',getenv('IE22627_DB_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$root->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");putenv('IE22627_DB_NAME='.$name);
require_once __DIR__.'/catalog-fixture.php';
define('IE22627_LIBRARY_ONLY',true);require_once __DIR__.'/../api/data.php';require_once __DIR__.'/../api/enrollments.php';require_once __DIR__.'/../database/local-access.php';
$db=db();$schema=preg_replace('/CREATE DATABASE IF NOT EXISTS ie_22627.*?;\s*USE ie_22627;/s','',file_get_contents(__DIR__.'/../database/schema.sql'));$db->exec($schema);replaceData($db,seedData());seedLocalAccess($db);
run($db,"INSERT INTO school_years SELECT 'qa-2027',2027,'2027-03-01','2027-12-20','2027-04-30',evaluation_type,0,180,shift_name,pedagogical_hours,'Inactivo' FROM school_years WHERE id='y-2026'");
run($db,"INSERT INTO phases(id,code,description,from_date,to_date,attendance,status_name) VALUES('qa-phase','QA','Fase ficticia 2027','2027-03-01','2027-12-20',1,'Activo')");
run($db,"INSERT INTO external_institutions(id,code,name,department) VALUES('qa-ie','QA-IE','Institución ficticia QA','Ica')");
run($db,"UPDATE sections SET capacity=120 WHERE id='s-4a'");
$students=[];
for($i=1;$i<=103;$i++){
    $code=sprintf('UI-%03d',$i);$s=saveStudent($db,['code'=>$code,'document_type'=>'Otro','document_number'=>'FICTICIO-'.$code,'first_name'=>'Persona ficticia','last_name'=>sprintf('Prueba %03d',$i),'birth_date'=>'2019-02-10','sex'=>'No especificado','status'=>'Activo','guardians'=>[['name'=>'Tutor ficticio '.$code,'relationship'=>'Tutor','email'=>'tutor@example.invalid','is_primary'=>true]]],null);$students[]=$s['id'];
    if($i>=3)transaction($db,fn()=>createEnrollment($db,['year_id'=>'y-2026','grade_id'=>'g-4','section_id'=>'s-4a','phase_id'=>'ph-1','student_id'=>$s['id'],'enrollment_date'=>'2026-03-09','enrollment_type'=>'Ingreso']));
}
echo json_encode(['database'=>$name,'students'=>$students],JSON_UNESCAPED_UNICODE);
