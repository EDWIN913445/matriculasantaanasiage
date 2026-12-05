<?php
declare(strict_types=1);
require_once __DIR__.'/students.php';

// Compatibilidad: las rutas y las cargas de prueba llaman a esta función. La lógica vive en el caso de uso CrearMatricula.
// No abre transacción propia: el llamador (controlador o continuidad) controla la atomicidad.
function createEnrollment(PDO $db,array $v): array {
    try {
        return componerCrearMatricula($db)->ejecutar($v);
    } catch (\IE22627\Domain\Shared\ReglaNegocioError $e) {
        throw \IE22627\Http\MatriculasController::aErrorHttp($e);
    }
}
function listEnrollments(PDO $db,array $q): array {
    $w=[function_exists('scopeSql')?scopeSql($db,'e.year_id','e.section_id'):'1=1'];$a=[];foreach(['year'=>'year_id','grade'=>'grade_id','section'=>'section_id','status'=>'status','student_id'=>'student_id'] as $key=>$column)if(!empty($q[$key])){$w[]="e.{$column}=?";$a[]=$q[$key];}
    if(!empty($q['search'])){$w[]="(CONCAT(s.last_name,' ',s.first_name) LIKE ? OR s.document_number LIKE ? OR s.code LIKE ?)";for($i=0;$i<3;$i++)$a[]='%'.$q['search'].'%';}
    return page($db,'FROM enrollments e JOIN students s ON s.id=e.student_id JOIN grades g ON g.id=e.grade_id JOIN sections sec ON sec.id=e.section_id JOIN school_years y ON y.id=e.year_id WHERE '.implode(' AND ',$w),((function_exists('currentActor')&&(currentActor($db)['role']??'')==='consulta')?"e.id,e.number,e.student_id,e.year_id,e.grade_id,e.section_id,e.enrollment_date,e.status,":"e.*,")."s.code,CONCAT(s.last_name,' ',s.first_name) student_name,g.grade_name,sec.section_name,y.year_number",$a,'s.last_name,s.first_name,e.id',$q);
}
function continuityCandidates(PDO $db,array $q): array {
    $source=required($q,'source',64);$target=required($q,'target',64);
    // RN01 completa: año de destino abierto y posterior; estudiante ACTIVO; sin otra matrícula ACTIVA en el destino (sin importar el ámbito de quien consulta).
    $src=one($db,'SELECT year_number FROM school_years WHERE id=?',[$source]);$tgt=one($db,'SELECT year_number,status_name FROM school_years WHERE id=?',[$target]);
    if(!$src||!$tgt)fail('Año escolar no encontrado.',404);if((int)$src['year_number']>=(int)$tgt['year_number'])fail('El año de destino debe ser posterior al de origen.');
    $closed=$tgt['status_name']!=='Activo'?"WHEN 1=1 THEN 'Año de destino no activo' ":'';
    return page($db,"FROM students s WHERE EXISTS(SELECT 1 FROM enrollments e WHERE e.student_id=s.id AND e.year_id=? AND ".(function_exists('scopeSql')?scopeSql($db,'e.year_id','e.section_id'):'1=1').")","s.id,s.code,s.first_name,s.last_name,s.status,CASE ".$closed."WHEN EXISTS(SELECT 1 FROM enrollments t WHERE t.student_id=s.id AND t.year_id=".$db->quote($target)." AND t.status='Activo') THEN 'Ya matriculado' WHEN s.status<>'Activo' THEN CONCAT('Estudiante ',s.status) WHEN NOT EXISTS(SELECT 1 FROM enrollments o WHERE o.student_id=s.id AND o.year_id=".$db->quote($source)." AND o.status='Activo' AND ".(function_exists('scopeSql')?scopeSql($db,'o.year_id','o.section_id'):'1=1').") THEN 'Sin matrícula activa de origen' ELSE 'Elegible' END eligibility",[$source],'s.last_name,s.id',$q);
}
function continuity(PDO $db,array $v): array {
    return transaction($db,function()use($db,$v){
        $source=one($db,'SELECT * FROM school_years WHERE id=?',[required($v,'source',64)]);$target=lockYear($db,required($v,'year_id',64));
        if(!$source||(int)$source['year_number']>=(int)$target['year_number'])fail('El año de destino debe ser posterior al de origen.');
        $ids=$v['student_ids']??[];if(!is_array($ids)||!count($ids)||count($ids)>100)fail('Seleccione entre 1 y 100 estudiantes.');
        $results=[];foreach(array_unique($ids) as $id){
            run($db,'SAVEPOINT student_item');
            try {
                if(function_exists('assertStudentScope'))assertStudentScope($db,(string)$id);
                if(!is_string($id)||!one($db,"SELECT id FROM enrollments e WHERE student_id=? AND year_id=? AND status='Activo' AND ".(function_exists('scopeSql')?scopeSql($db,'e.year_id','e.section_id'):'1=1'),[$id,$source['id']]))fail('No tiene matrícula activa autorizada en el año de origen.');
                $e=createEnrollment($db,[...$v,'student_id'=>$id,'enrollment_type'=>'Continuidad']);$results[]=['student_id'=>$id,'ok'=>true,'message'=>$e['number']];
            } catch(DomainError $e){run($db,'ROLLBACK TO SAVEPOINT student_item');$results[]=['student_id'=>$id,'ok'=>false,'message'=>$e->getMessage()];}
            catch(PDOException $e){run($db,'ROLLBACK TO SAVEPOINT student_item');if($e->getCode()!=='23000')throw $e;$results[]=['student_id'=>$id,'ok'=>false,'message'=>'Matrícula duplicada o referencia no válida.'];}
        }return ['results'=>$results];
    });
}
// Compatibilidad: la lógica vive en el caso de uso CambiarSeccion.
function changeSection(PDO $db,array $v): array {
    return \IE22627\Http\MatriculasController::cambiarSeccion($db,$v);
}
// Compatibilidad: la lógica vive en el caso de uso RegistrarTraslado.
function createTransfer(PDO $db,array $v): array {
    return \IE22627\Http\MatriculasController::registrarTraslado($db,$v);
}
// Compatibilidad: la lógica vive en el caso de uso GenerarNomina.
function createPayroll(PDO $db,array $v): array {
    return \IE22627\Http\NominasController::generar($db,$v);
}
function payrollDetail(PDO $db,string $id): array {
    $p=one($db,'SELECT p.*,g.grade_name,s.section_name,y.year_number FROM payrolls p JOIN grades g ON g.id=p.grade_id JOIN sections s ON s.id=p.section_id JOIN school_years y ON y.id=p.year_id WHERE p.id=?',[$id]);if(!$p)fail('Nómina no encontrada.',404);$p['students']=rows($db,'SELECT student_code,student_name FROM payroll_students WHERE payroll_id=? ORDER BY student_name',[$id]);$p['delivery']=one($db,'SELECT d.sent_at,u.display_name sender_name FROM payroll_deliveries d JOIN local_users u ON u.id=d.sent_by WHERE d.payroll_id=?',[$id])?:null;return $p;
}
