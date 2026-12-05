<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(getenv('IE22627_ENV')!=='test'||!preg_match('/^ie22627_(test|ui)_/',getenv('IE22627_DB_NAME')?:''))exit("Solo bases de pruebas aisladas.\n");
require_once __DIR__.'/../api/attendance.php';
$db=db();
transaction($db,function()use($db){
    foreach([['demo-ie-1','DEMO-001','Escuela ficticia Horizonte','Ica'],['demo-ie-2','DEMO-002','Escuela ficticia Brisa','Lima'],['demo-ie-3','DEMO-003','Escuela ficticia Senderos','Arequipa'],['demo-ie-4','DEMO-004','Escuela ficticia Semillas','Ica']] as $i)run($db,'INSERT IGNORE INTO external_institutions(id,code,name,department) VALUES(?,?,?,?)',$i);
});
foreach(['Alba','Nube','Sol','Luna','Río','Cielo'] as $i=>$name){
    $code='DEMO-E'.($i+1);if(one($db,'SELECT id FROM students WHERE code=?',[$code]))continue;
    $s=saveStudent($db,['code'=>$code,'document_type'=>'Otro','document_number'=>'FICTICIO-'.($i+1),'first_name'=>$name,'last_name'=>'Ejemplo '.($i+1),'birth_date'=>'2019-04-12','sex'=>'No especificado','status'=>'Activo','address'=>['department'=>'Ica','district'=>'Distrito ficticio','address'=>'Calle de ejemplo s/n'],'guardians'=>[['name'=>'Representante ficticio '.($i+1),'relationship'=>'Tutor','is_primary'=>true]]],null);
    // Only add demo enrollments when the original demo catalogs are present and active.
    if($i<4&&one($db,"SELECT id FROM school_years WHERE id='y-2026' AND status_name='Activo'")&&one($db,"SELECT id FROM sections WHERE id='s-1a'")&&one($db,"SELECT id FROM phases WHERE id='ph-1' AND status_name='Activo'"))transaction($db,fn()=>createEnrollment($db,['student_id'=>$s['id'],'year_id'=>'y-2026','grade_id'=>'g-1','section_id'=>'s-1a','phase_id'=>'ph-1','enrollment_date'=>'2026-03-09','enrollment_type'=>'Ingreso']));
}
// Seed one attendance cell once, without overwriting edits or closed months.
if(!one($db,"SELECT id FROM attendance_months WHERE year_id='y-2026' AND section_id='s-1a' AND month=3")){
    $s=one($db,"SELECT s.id FROM students s JOIN enrollments e ON e.student_id=s.id WHERE s.code='DEMO-E1' AND e.year_id='y-2026' AND e.section_id='s-1a'");
    if($s)saveAttendance($db,['year_id'=>'y-2026','section_id'=>'s-1a','month'=>3,'version'=>0,'changes'=>[['student_id'=>$s['id'],'date'=>'2026-03-09','state'=>'A']]]);
}
echo "Datos ficticios incorporados; los registros existentes se conservaron.\n";
