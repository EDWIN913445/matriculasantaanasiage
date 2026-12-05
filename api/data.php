<?php
declare(strict_types=1);

require_once __DIR__ . '/domain.php';

header('Cache-Control: no-store');
header('Access-Control-Allow-Methods: GET, PUT, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function requireDataShape(array $data): void
{
    foreach (['institutions', 'schoolYears', 'phases', 'periods', 'grades', 'vacancies', 'staff', 'assignments'] as $key) {
        if (!isset($data[$key]) || !is_array($data[$key])) {
            jsonResponse(['error' => "Falta la colección requerida: {$key}."], 422);
        }
    }
}

// Código global sin distinguir mayúsculas. NULL solo se conserva para regularizar legado.
function courseCode(mixed $v): ?string
{
    $v=trim((string)$v);
    if($v==='')return null;
    if(!preg_match('/^[A-Za-z0-9._-]{1,20}$/',$v))fail('El código de curso admite hasta 20 letras, números, punto, guion o guion bajo.');
    return $v;
}

function replaceData(PDO $pdo, array $data, bool $schoolYearOnly = false): void
{
    requireDataShape($data);
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $pdo->beginTransaction();
    try {
        lockRequestActor($pdo);
        // Upsert parents first; remove only absent rows after all writes.
        // Foreign keys reject removing a catalog entry that has school history.
        $pdo->query('SELECT id FROM school_years ORDER BY id FOR UPDATE')->fetchAll();
        if($schoolYearOnly){
            $submitted=$data;
            unset($submitted['schoolYears'],$submitted['school_year_admin']);
            $current=fetchData($pdo);
            unset($current['schoolYears']);
            if($submitted!==$current)fail('La solicitud solo puede modificar la configuración de años escolares.',403);
        }
        foreach ($data['grades'] as $g) foreach (($g['sections'] ?? []) as $section) {
            $capacity = (int)$section['capacity'];
            if ($capacity < 1) throw new DomainError('El aforo debe ser positivo.');
            $room=one($pdo,'SELECT r.capacity FROM section_rooms sr JOIN rooms r ON r.id=sr.room_id WHERE sr.section_id=?',[$section['id']]);
            if($room&&$capacity>(int)$room['capacity'])throw new DomainError('El aforo supera la capacidad del ambiente vinculado.',409);
            $used = one($pdo, "SELECT MAX(n) n FROM (SELECT COUNT(*) n FROM enrollments WHERE section_id=? AND status='Activo' GROUP BY year_id) counts", [$section['id']]);
            if ($capacity < (int)($used['n'] ?? 0)) throw new DomainError('El aforo no puede ser menor que las matrículas activas.',409);
        }
        $stmt = $pdo->prepare('INSERT INTO institutions (id,code,name,level,management,address,district,phone,email) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE code=VALUES(code),name=VALUES(name),level=VALUES(level),management=VALUES(management),address=VALUES(address),district=VALUES(district),phone=VALUES(phone),email=VALUES(email)');
        foreach ($data['institutions'] as $x) $stmt->execute([$x['id'],$x['code'],$x['name'],$x['level'],$x['management'],$x['address'],$x['district'],$x['phone'],$x['email']]);

        $stmt = $pdo->prepare('INSERT INTO school_years (id,year_number,start_date,end_date,payroll_close,evaluation_type,people,work_days,shift_name,pedagogical_hours,status_name) VALUES (?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE year_number=VALUES(year_number),start_date=VALUES(start_date),end_date=VALUES(end_date),payroll_close=VALUES(payroll_close),evaluation_type=VALUES(evaluation_type),people=VALUES(people),work_days=VALUES(work_days),shift_name=VALUES(shift_name),pedagogical_hours=VALUES(pedagogical_hours),status_name=VALUES(status_name)');
        // Los años se cargan en orden cronológico: un año cerrado anterior no debe llegar después de un activo posterior.
        $schoolYears = $data['schoolYears'];
        usort($schoolYears, fn($a, $b) => (int)$a['year'] <=> (int)$b['year']);
        foreach ($schoolYears as $x) {
            schoolPeriodMonths(['start_date'=>$x['start'],'end_date'=>$x['end']]);
            if(filter_var($x['year'],FILTER_VALIDATE_INT)===false||(int)$x['year']<1900||(int)$x['year']>2200||(int)substr($x['start'],0,4)!==(int)$x['year'])fail('El año escolar debe coincidir con el año de inicio del periodo.');
            $close=dateValue($x['payrollClose']);if($close<$x['start']||$close>$x['end'])fail('El cierre de nómina debe estar dentro del periodo.');
            choice($x['status'],['Activo','Inactivo','Cerrado']);
            $old=one($pdo,'SELECT * FROM school_years WHERE id=?',[$x['id']]);
            if(!$old){
                $active=one($pdo,"SELECT year_number FROM school_years WHERE status_name='Activo' ORDER BY year_number DESC LIMIT 1 FOR UPDATE");
                if($active)fail("No es posible aperturar un nuevo año escolar porque el año {$active['year_number']} aún se encuentra activo. Ciérrelo antes de continuar.",422);
            }
            if($old&&($old['start_date']!==$x['start']||$old['end_date']!==$x['end']||(int)$old['year_number']!==(int)$x['year'])){
                if(one($pdo,'SELECT m.id FROM attendance_months m LEFT JOIN attendance_records ar ON ar.month_id=m.id WHERE m.year_id=? AND (m.closed_at IS NOT NULL OR ar.id IS NOT NULL) LIMIT 1',[$x['id']]))fail('Las fechas del año afectan asistencia registrada o cerrada. Conserve el periodo.',409);
                if(one($pdo,'SELECT id FROM enrollments WHERE year_id=? AND (enrollment_date<? OR enrollment_date>?)',[$x['id'],$x['start'],$x['end']])||one($pdo,'SELECT id FROM special_dates WHERE year_id=? AND (date<? OR date>?)',[$x['id'],$x['start'],$x['end']]))fail('El periodo dejaría matrículas o fechas especiales fuera de sus límites.',409);
            }
            $stmt->execute([$x['id'],$x['year'],$x['start'],$x['end'],$x['payrollClose'],$x['evaluationType'],$x['people'],$x['workDays'],$x['shift'],$x['pedagogicalHours'],$x['status']]);
        }

        $stmt = $pdo->prepare('INSERT INTO phases (id,code,description,from_date,to_date,attendance,status_name) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE code=VALUES(code),description=VALUES(description),from_date=VALUES(from_date),to_date=VALUES(to_date),attendance=VALUES(attendance),status_name=VALUES(status_name)');
        foreach ($data['phases'] as $x) $stmt->execute([$x['id'],$x['code'],$x['description'],$x['from'],$x['to'],$x['attendance'] ? 1 : 0,$x['status']]);

        $stmt = $pdo->prepare('INSERT INTO evaluation_periods (id,description,start_date,end_date,sort_order) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE description=VALUES(description),start_date=VALUES(start_date),end_date=VALUES(end_date),sort_order=VALUES(sort_order)');
        foreach ($data['periods'] as $i => $x) $stmt->execute([$x['id'],$x['description'],$x['start'],$x['end'],$i]);

        $gradeStmt = $pdo->prepare('INSERT INTO grades (id,level_name,grade_name,sort_order) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE level_name=VALUES(level_name),grade_name=VALUES(grade_name),sort_order=VALUES(sort_order)');
        $sectionStmt = $pdo->prepare('INSERT INTO sections (id,grade_id,level_name,grade_name,section_name,classroom,shift_name,phase_name,capacity,leader_name,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE grade_id=VALUES(grade_id),level_name=VALUES(level_name),grade_name=VALUES(grade_name),section_name=VALUES(section_name),classroom=VALUES(classroom),shift_name=VALUES(shift_name),phase_name=VALUES(phase_name),capacity=VALUES(capacity),leader_name=VALUES(leader_name),sort_order=VALUES(sort_order)');
        // courses conserva la oferta por sección; course_catalog identifica el curso institucional.
        $catalogChanges=[];$batchCodes=[];
        foreach ($data['grades'] as $gi => $g) {
            $gradeStmt->execute([$g['id'],$g['level'],$g['name'],$gi]);
            foreach (($g['sections'] ?? []) as $si => $s) {
                $sectionStmt->execute([$s['id'],$g['id'],$s['level'],$s['grade'],$s['name'],$s['classroom'],$s['shift'],$s['phase'],$s['capacity'],$s['leader'],$si]);
                foreach (($s['courses'] ?? []) as $ci => $c) {
                    $old=one($pdo,'SELECT * FROM courses WHERE id=?',[$c['id']]);
                    $catalogId=$c['catalogId']??($old['catalog_id']??null);
                    $catalog=$catalogId?one($pdo,'SELECT * FROM course_catalog WHERE id=? FOR UPDATE',[$catalogId]):null;
                    if($catalogId&&!$catalog)fail('Curso de catálogo no encontrado.',422);
                    $code=array_key_exists('code',$c)?courseCode($c['code']):($catalog['code']??null);
                    $status=array_key_exists('status',$c)?choice((string)$c['status'],['Activo','Inactivo']):($catalog['status']??'Activo');
                    if(!$code && (!$old || !empty($catalog['code'])))fail('El código único del curso es obligatorio; regularice el catálogo.',422);
                    if(!$catalogId)$catalogId=$c['id'];
                    if($code && one($pdo,'SELECT id FROM course_catalog WHERE code=? AND id<>?',[$code,$catalogId]))fail('El código de curso ya existe en el catálogo institucional.',409);
                    // RN10 dentro del mismo guardado: dos cursos de catálogo distintos no pueden tomar el mismo código.
                    if($code){$key=mb_strtolower($code);if(isset($batchCodes[$key])&&$batchCodes[$key]!==$catalogId)fail('El código de curso '.$code.' se repite en cursos distintos.',409);$batchCodes[$key]=$catalogId;}
                    $values=[$code,$c['name'],$status];
                    // Un cliente puede editar una sola oferta de un curso compartido. Las copias sin cambios no sobrescriben esa edición.
                    $changed=!$catalog || $values!==[$catalog['code'],$catalog['course_name'],$catalog['status']];
                    if($changed){
                        if(isset($catalogChanges[$catalogId]) && $catalogChanges[$catalogId]!==$values)fail('Cambios contradictorios del mismo curso de catálogo.',409);
                        $catalogChanges[$catalogId]=$values;
                    }
                    if(!$catalog)run($pdo,'INSERT INTO course_catalog(id,code,course_name,status) VALUES(?,?,?,?)',[$catalogId,...$values]);
                    $hours=filter_var($c['hours']??null,FILTER_VALIDATE_INT);
                    if(!$hours||$hours<1||$hours>40)fail('Las horas pedagógicas deben ser enteras entre 1 y 40.',422);
                    if($old && $old['section_id']!==$s['id'] && one($pdo,'SELECT id FROM schedule_blocks WHERE course_id=? LIMIT 1',[$c['id']]))fail('Una oferta con horario no puede cambiar de sección.',409);
                    run($pdo,'INSERT INTO courses(id,section_id,course_name,hours,sort_order,code,status,catalog_id) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE course_name=VALUES(course_name),hours=VALUES(hours),sort_order=VALUES(sort_order),catalog_id=VALUES(catalog_id),section_id=VALUES(section_id)',[$c['id'],$s['id'],$c['name'],$hours,$ci,$code,$status,$catalogId]);
                }
            }
        }
        foreach($catalogChanges as $catalogId=>$values)run($pdo,'UPDATE course_catalog SET code=?,course_name=?,status=? WHERE id=?',[...$values,$catalogId]);
        // Mantener los campos antiguos como espejo para clientes y consultas existentes.
        run($pdo,'UPDATE courses c JOIN course_catalog k ON k.id=c.catalog_id SET c.code=k.code,c.course_name=k.course_name,c.status=k.status');

        $stmt = $pdo->prepare('INSERT INTO vacancies (id,grade_name,regular_count,special_count) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE grade_name=VALUES(grade_name),regular_count=VALUES(regular_count),special_count=VALUES(special_count)');
        foreach ($data['vacancies'] as $x) $stmt->execute([$x['id'],$x['grade'],$x['regular'],$x['special']]);

        $stmt = $pdo->prepare('INSERT INTO staff (id,document_type,document_number,first_name,last_name,email,phone,role_name,status_name) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE document_type=VALUES(document_type),document_number=VALUES(document_number),first_name=VALUES(first_name),last_name=VALUES(last_name),email=VALUES(email),phone=VALUES(phone),role_name=VALUES(role_name),status_name=VALUES(status_name)');
        foreach ($data['staff'] as $x) $stmt->execute([$x['id'],$x['documentType'],$x['document'],$x['firstName'],$x['lastName'],$x['email'],$x['phone'],$x['role'],$x['status']]);

        $assignmentStmt = $pdo->prepare('INSERT INTO assignments (id,staff_id,grade_name,section_name) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE staff_id=VALUES(staff_id),grade_name=VALUES(grade_name),section_name=VALUES(section_name)');
        $areaStmt = $pdo->prepare('INSERT INTO assignment_areas (assignment_id,area_name,sort_order) VALUES (?,?,?) ON DUPLICATE KEY UPDATE assignment_id=VALUES(assignment_id),area_name=VALUES(area_name),sort_order=VALUES(sort_order)');
        foreach ($data['assignments'] as $x) {
            $assignmentStmt->execute([$x['id'],$x['staffId'],$x['grade'],$x['section']]);
            foreach (($x['areas'] ?? []) as $i => $area) $areaStmt->execute([$x['id'],$area,$i]);
        }

        $collections = [
            'assignments'=>array_column($data['assignments'],'id'),
            'courses'=>array_merge([], ...array_map(fn($g)=>array_merge([], ...array_map(fn($s)=>array_column($s['courses']??[],'id'),$g['sections']??[])),$data['grades'])),
            'sections'=>array_merge([], ...array_map(fn($g)=>array_column($g['sections']??[],'id'),$data['grades'])),
            'grades'=>array_column($data['grades'],'id'), 'vacancies'=>array_column($data['vacancies'],'id'),
            'staff'=>array_column($data['staff'],'id'), 'evaluation_periods'=>array_column($data['periods'],'id'),
            'phases'=>array_column($data['phases'],'id'), 'school_years'=>array_column($data['schoolYears'],'id'),
            'institutions'=>array_column($data['institutions'],'id')
        ];
        foreach ($data['assignments'] as $assignment) {
            $areas=$assignment['areas']??[];
            run($pdo,'DELETE FROM assignment_areas WHERE assignment_id=?'.($areas?' AND area_name NOT IN ('.implode(',',array_fill(0,count($areas),'?')).')':''),[$assignment['id'],...$areas]);
        }
        foreach ($collections as $table=>$ids) {
            if (in_array($table,['sections','grades'],true)) {
                $kind=$table==='sections'?'section':'grade';
                run($pdo,"DELETE FROM {$kind}_settings".($ids?" WHERE {$kind}_id NOT IN (".implode(',',array_fill(0,count($ids),'?')).')':''),$ids);
            }
            run($pdo,"DELETE FROM {$table}".($ids?' WHERE id NOT IN ('.implode(',',array_fill(0,count($ids),'?')).')':''),$ids);
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function fetchData(PDO $pdo): array
{
    $institutions = $pdo->query('SELECT id,code,name,level,management,address,district,phone,email FROM institutions ORDER BY name')->fetchAll();

    $schoolYears = array_map(fn($x) => [
        'id'=>$x['id'],'year'=>(int)$x['year_number'],'start'=>$x['start_date'],'end'=>$x['end_date'],'payrollClose'=>$x['payroll_close'],
        'evaluationType'=>$x['evaluation_type'],'people'=>(int)$x['people'],'workDays'=>(int)$x['work_days'],'shift'=>$x['shift_name'],
        'pedagogicalHours'=>(int)$x['pedagogical_hours'],'status'=>$x['status_name'],
    ], $pdo->query('SELECT * FROM school_years ORDER BY year_number DESC')->fetchAll());

    $phases = array_map(fn($x) => [
        'id'=>$x['id'],'code'=>$x['code'],'description'=>$x['description'],'from'=>$x['from_date'],'to'=>$x['to_date'],
        'attendance'=>(bool)$x['attendance'],'status'=>$x['status_name'],
    ], $pdo->query('SELECT * FROM phases ORDER BY from_date')->fetchAll());

    $periods = array_map(fn($x) => ['id'=>$x['id'],'description'=>$x['description'],'start'=>$x['start_date'],'end'=>$x['end_date']],
        $pdo->query('SELECT * FROM evaluation_periods ORDER BY sort_order,start_date')->fetchAll());

    $grades = [];
    $gradeIndex = [];
    foreach ($pdo->query('SELECT * FROM grades ORDER BY sort_order,grade_name')->fetchAll() as $row) {
        $gradeIndex[$row['id']] = count($grades);
        $grades[] = ['id'=>$row['id'],'level'=>$row['level_name'],'name'=>$row['grade_name'],'sections'=>[]];
    }
    $sectionIndex = [];
    foreach ($pdo->query('SELECT * FROM sections ORDER BY sort_order,section_name')->fetchAll() as $row) {
        if (!isset($gradeIndex[$row['grade_id']])) continue;
        $gi = $gradeIndex[$row['grade_id']];
        $si = count($grades[$gi]['sections']);
        $sectionIndex[$row['id']] = [$gi,$si];
        $grades[$gi]['sections'][] = [
            'id'=>$row['id'],'level'=>$row['level_name'],'grade'=>$row['grade_name'],'name'=>$row['section_name'],
            'classroom'=>$row['classroom'],'shift'=>$row['shift_name'],'phase'=>$row['phase_name'],'capacity'=>(int)$row['capacity'],
            'leader'=>$row['leader_name'],'courses'=>[],
        ];
    }
    foreach ($pdo->query('SELECT * FROM courses ORDER BY sort_order,course_name')->fetchAll() as $row) {
        if (!isset($sectionIndex[$row['section_id']])) continue;
        [$gi,$si] = $sectionIndex[$row['section_id']];
        $grades[$gi]['sections'][$si]['courses'][] = ['id'=>$row['id'],'name'=>$row['course_name'],'hours'=>(int)$row['hours'],'catalogId'=>$row['catalog_id']??null,'code'=>$row['code']??'','status'=>$row['status']??'Activo'];
    }

    $vacancies = array_map(fn($x) => ['id'=>$x['id'],'grade'=>$x['grade_name'],'regular'=>(int)$x['regular_count'],'special'=>(int)$x['special_count']],
        $pdo->query('SELECT * FROM vacancies ORDER BY grade_name')->fetchAll());

    $staff = array_map(fn($x) => [
        'id'=>$x['id'],'documentType'=>$x['document_type'],'document'=>$x['document_number'],'firstName'=>$x['first_name'],
        'lastName'=>$x['last_name'],'email'=>$x['email'],'phone'=>$x['phone'],'role'=>$x['role_name'],'status'=>$x['status_name'],
    ], $pdo->query('SELECT * FROM staff ORDER BY last_name,first_name')->fetchAll());

    $assignments = [];
    $assignmentIndex = [];
    foreach ($pdo->query('SELECT * FROM assignments ORDER BY grade_name,section_name')->fetchAll() as $row) {
        $assignmentIndex[$row['id']] = count($assignments);
        $assignments[] = ['id'=>$row['id'],'staffId'=>$row['staff_id'],'grade'=>$row['grade_name'],'section'=>$row['section_name'],'areas'=>[]];
    }
    foreach ($pdo->query('SELECT * FROM assignment_areas ORDER BY sort_order,area_name')->fetchAll() as $row) {
        if (isset($assignmentIndex[$row['assignment_id']])) $assignments[$assignmentIndex[$row['assignment_id']]]['areas'][] = $row['area_name'];
    }

    return compact('institutions','schoolYears','phases','periods','grades','vacancies','staff','assignments');
}

if (defined('IE22627_LIBRARY_ONLY')) return;

require_once __DIR__.'/security.php';
try {
    startLocalSession();
    $pdo = db();
    $method = $_SERVER['REQUEST_METHOD'];
    session_write_close();
    // El portal del estudiante no recibe los datos institucionales completos (personal, secciones, etc.).
    requireRole($pdo,array_values(array_diff(array_keys(ROLE_PERMISSIONS),['estudiante'])),$method!=='GET');
    if($method!=='GET')requirePermission($pdo,'admin',true);
    $requestData=$_GET;
    if($method==='PUT'||!empty($_SERVER['CONTENT_LENGTH']))$requestData=array_merge($requestData,requestJson());
    $schoolYearOnly=$method==='PUT'&&($_GET['school_year_admin']??'')==='1';
    if(!$schoolYearOnly)assertSchoolYearWritable($pdo,$method,'data','',$requestData);

    if ($method === 'GET') {
        jsonResponse(restrictedData($pdo,fetchData($pdo)));
    }

    if ($method === 'PUT') {
        replaceData($pdo, $requestData, $schoolYearOnly);
        auditEvent($pdo,'administration.saved');
        jsonResponse(['ok' => true, 'data' => fetchData($pdo)]);
    }

    if ($method === 'POST') fail('Restauración de ejemplos deshabilitada.',403);

    jsonResponse(['error' => 'Método no permitido.'], 405);
} catch (DomainError $error) {
    jsonResponse(['error'=>$error->getMessage()],$error->status);
} catch (PDOException $error) {
    error_log($error->__toString());
    jsonResponse(['error'=>'No se pudo guardar. Hay referencias escolares que deben conservarse o datos duplicados.'],409);
} catch (Throwable $error) {
    error_log($error->__toString());
    jsonResponse(['error' => 'No se pudo guardar el registro.'], 500);
}
