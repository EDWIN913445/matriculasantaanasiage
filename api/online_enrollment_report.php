<?php
declare(strict_types=1);
// Reporte de solo lectura de la Fase 6, sin dependencias de sesión: lo usan la API y la CLI.
// Fase 6: bloques sin curso vinculado y cobertura de horas pedagógicas por curso.
// Fase 7 (RF04): inscripciones activas por curso (oferta).
// Auditoría (H07/RN10): cursos pendientes de código institucional único.
function scheduleLinkReport(PDO $db,string $year): array {
    $minutes=(int)(one($db,'SELECT pedagogical_minutes FROM school_week_config WHERE year_id=?',[$year])['pedagogical_minutes']??45);
    $unlinked=rows($db,"SELECT b.id,b.section_id,b.area_name,b.weekday,b.start_time,b.end_time,g.grade_name,s.section_name,CONCAT(t.last_name,' ',t.first_name) staff_name FROM schedule_blocks b JOIN sections s ON s.id=b.section_id JOIN grades g ON g.id=s.grade_id JOIN staff t ON t.id=b.staff_id WHERE b.year_id=? AND b.course_id IS NULL ORDER BY g.sort_order,s.section_name,b.weekday,b.start_time",[$year]);
    foreach($unlinked as &$block){
        $block['candidates']=rows($db,"SELECT id,course_name,code,status FROM courses WHERE section_id=? AND course_name=? AND status='Activo' ORDER BY id",[$block['section_id'],$block['area_name']]);
        $block['reason']=count($block['candidates'])===0?'Sin coincidencia activa':(count($block['candidates'])===1?'Pendiente de revisión y vinculación':'Varias coincidencias; requiere elección administrativa');
    }unset($block);
    $coverage=rows($db,"SELECT c.id,c.course_name,c.code,c.hours,c.status,g.grade_name,s.section_name,COALESCE(SUM(TIME_TO_SEC(TIMEDIFF(b.end_time,b.start_time))),0) DIV 60 programmed_minutes,COUNT(b.id) blocks,(SELECT COUNT(*) FROM course_registrations r JOIN enrollments e ON e.id=r.enrollment_id WHERE r.course_id=c.id AND e.year_id=? AND e.status='Activo') registrations FROM courses c JOIN sections s ON s.id=c.section_id JOIN grades g ON g.id=s.grade_id LEFT JOIN schedule_blocks b ON b.course_id=c.id AND b.year_id=? GROUP BY c.id,c.course_name,c.code,c.hours,c.status,g.grade_name,s.section_name,g.sort_order,s.section_name,c.sort_order ORDER BY g.sort_order,s.section_name,c.sort_order,c.course_name",[$year,$year]);
    foreach($coverage as &$c){$c['required_minutes']=(int)$c['hours']*$minutes;$c['programmed_minutes']=(int)$c['programmed_minutes'];$c['blocks']=(int)$c['blocks'];$c['registrations']=(int)$c['registrations'];}unset($c);
    // H07/RN10: cursos del catálogo sin código institucional; legacy_code conserva el código anterior duplicado.
    $uncoded=rows($db,"SELECT k.id,k.course_name,k.legacy_code,k.status,GROUP_CONCAT(DISTINCT CONCAT(g.grade_name,' ',s.section_name) ORDER BY g.sort_order,s.section_name SEPARATOR ', ') offers FROM course_catalog k JOIN courses c ON c.catalog_id=k.id JOIN sections s ON s.id=c.section_id JOIN grades g ON g.id=s.grade_id WHERE k.code IS NULL GROUP BY k.id,k.course_name,k.legacy_code,k.status ORDER BY k.legacy_code,k.course_name");
    return ['pedagogical_minutes'=>$minutes,'unlinked'=>$unlinked,'coverage'=>$coverage,'uncoded'=>$uncoded];
}
