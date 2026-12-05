<?php
// Carga de SIMULACIÓN para la I.E. Santa Ana, Chincha Alta (secundaria, gestión pública).
// Usa la API HTTP del sistema (las mismas validaciones que la interfaz) y es re-ejecutable.
// Todos los nombres, DNI y teléfonos son INVENTADOS; no corresponden a personas reales.
// Uso (CLI): php database/seed-simulacion.php http://127.0.0.1:8089/ie-22627 admin.test 'Clave'
// Nunca la ejecute contra la base de producción.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
[$_, $root, $user, $pass] = $argv + [null, 'http://127.0.0.1:8089/ie-22627', 'admin.test', ''];
if (!$pass) exit("Uso: php database/seed-simulacion.php <url-base> <usuario> <contraseña>\n");
const YEAR = 'y-2026';
$cookie = ''; $csrf = '';

function http(string $method, string $url, ?array $body = null): array {
    global $cookie, $csrf;
    $headers = ["Cookie: $cookie"];
    $opts = ['ignore_errors' => true, 'method' => $method, 'timeout' => 60];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        $headers[] = "X-CSRF-Token: $csrf";
        $opts['content'] = json_encode($body, JSON_UNESCAPED_UNICODE);
    }
    $opts['header'] = implode("\r\n", $headers);
    $raw = file_get_contents($url, false, stream_context_create(['http' => $opts]));
    foreach ($http_response_header ?? [] as $h) if (preg_match('/^Set-Cookie:\s*([^;]+)/i', $h, $m)) $cookie = $m[1];
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) throw new RuntimeException("$url: respuesta no JSON: " . substr((string)$raw, 0, 300));
    if (isset($data['error'])) throw new RuntimeException($data['error']);
    return $data;
}
function api(string $resource, array $q = [], ?array $body = null, string $method = 'POST'): array {
    global $root;
    return http($body === null ? 'GET' : $method, "$root/api/school.php?" . http_build_query(['resource' => $resource] + $q), $body);
}
function step(string $title): void { echo "\n== $title\n"; }

$s = api('session', [], ['username' => $user, 'password' => $pass]);
$csrf = $s['csrf'];
echo "Sesión: {$s['user']['display_name']}\n";

// ------------------------------------------------------------------ Catálogo institucional
// Currículo Nacional (secundaria): 30 horas pedagógicas semanales por sección, 6 diarias de 45 min.
$CURSOS = [ // código => [nombre, horas]
    'MAT' => ['Matemática', 5], 'COM' => ['Comunicación', 5], 'CYT' => ['Ciencia y Tecnología', 4],
    'CCSS' => ['Ciencias Sociales', 3], 'DPCC' => ['Desarrollo Personal, Ciudadanía y Cívica', 2],
    'ING' => ['Inglés como lengua extranjera', 2], 'AYC' => ['Arte y Cultura', 2], 'EDF' => ['Educación Física', 2],
    'EPT' => ['Educación para el Trabajo', 2], 'REL' => ['Educación Religiosa', 1], 'TUT' => ['Tutoría y Orientación Educativa', 2],
];
// Docentes por área (los tres primeros ya existían: se conservan sus id).
$DOCENTES = [
    'MAT' => [['st-1', 'Rosa', 'Medina Campos', '70481236'], ['st-5', 'Víctor Hugo', 'Ramos Tasayco', '41852369'], ['st-6', 'Gladys', 'Pérez Cabrera', '40236985'], ['st-7', 'Óscar', 'Huamán Lévano', '43698712']],
    'COM' => [['st-2', 'Mario', 'Quispe León', '71845029'], ['st-8', 'Teresa', 'Ávalos Napa', '41125896'], ['st-9', 'Julio César', 'Hernández Saravia', '42587413'], ['st-10', 'Milagros', 'Yataco Rojas', '45236987']],
    'CYT' => [['st-3', 'Elena', 'Paredes Soto', 'CE503841'], ['st-11', 'Ricardo', 'Munayco Torres', '40569874'], ['st-12', 'Pilar', 'Guillén Sotelo', '44125873']],
    'CCSS' => [['st-13', 'Carlos', 'Salazar Ríos', '41258796'], ['st-14', 'Norma', 'Chacaliaza Pachas', '42369851']],
    'DPCC' => [['st-15', 'Lucía', 'Torres Ramos', '43215698']],
    'ING' => [['st-16', 'Karina', 'Cartagena Mendoza', '46325874']],
    'AYC' => [['st-17', 'Walter', 'Tipiani Ávalos', '40987456']],
    'EDF' => [['st-18', 'Héctor', 'Lévano Martínez', '41456985'], ['st-19', 'Rocío', 'Napa Huamán', '45698123']],
    'EPT' => [['st-20', 'Fernando', 'Pérez Yataco', '42147856']],
    'REL' => [['st-21', 'María del Carmen', 'Saravia Quispe', '40852147']],
];
$OTROS = [ // personal directivo y administrativo
    ['st-4', 'Jorge', 'Valdivia Núñez', '73094594', 'Director'],
    ['st-22', 'Ana María', 'Rojas Cartagena', '41023658', 'Administrativo'],
    ['st-23', 'Liliana', 'Sotelo Munayco', '44789632', 'Administrativo'],
    ['st-24', 'Pedro Pablo', 'Quispe Hernández', '42036587', 'Auxiliar'],
    ['st-25', 'Juana', 'Ramos Pachas', '43965214', 'Auxiliar'],
];
// Secciones: cada grado ofrece turno mañana y tarde (permite simular la elección de turno).
$SECCIONES = [ // id => [grado, nombre, turno, aula, aforo]
    's-1a' => ['g-1', 'A', 'Mañana', 'AULA-101', 30], 's-1c' => ['g-1', 'C', 'Mañana', 'AULA-103', 30],
    's-2a' => ['g-2', 'A', 'Mañana', 'AULA-201', 30], 's-3a' => ['g-3', 'A', 'Mañana', 'AULA-301', 30],
    's-4a' => ['g-4', 'A', 'Mañana', 'SUM', 120],      's-5a' => ['g-5', 'A', 'Mañana', 'AULA-501', 30],
    's-1b' => ['g-1', 'B', 'Tarde', 'AULA-102', 30],   's-2b' => ['g-2', 'B', 'Tarde', 'AULA-202', 30],
    's-3b' => ['g-3', 'B', 'Tarde', 'AULA-302', 30],   's-4b' => ['g-4', 'B', 'Tarde', 'AULA-402', 30],
    's-5b' => ['g-5', 'B', 'Tarde', 'AULA-502', 30],
];
$GRADOS = ['g-1' => '1.º grado', 'g-2' => '2.º grado', 'g-3' => '3.º grado', 'g-4' => '4.º grado', 'g-5' => '5.º grado'];
// Cursos que ya existían por sección: se conservan sus id y se vinculan al catálogo común.
$CURSOS_EXISTENTES = ['s-1a' => ['COM' => 'c-1', 'MAT' => 'c-2', 'CCSS' => 'c-3'], 's-1b' => ['COM' => 'c-4', 'MAT' => 'c-5'], 's-2a' => ['COM' => 'c-6', 'CYT' => 'c-7']];

// Docente por (sección, área): reparto equilibrado; tutoría a cargo del docente de MAT o COM.
$secIds = array_keys($SECCIONES);
$docenteDe = [];
foreach ($CURSOS as $code => $_c) {
    if ($code === 'TUT') continue;
    $pool = $DOCENTES[$code];
    foreach ($secIds as $i => $sid) $docenteDe[$sid][$code] = $pool[intdiv($i * count($pool), count($secIds))][0];
}
foreach ($secIds as $i => $sid) $docenteDe[$sid]['TUT'] = $docenteDe[$sid][$i % 2 ? 'COM' : 'MAT'];
$nombre = [];
foreach ($DOCENTES as $list) foreach ($list as [$id, $fn, $ln]) $nombre[$id] = "$fn $ln";

step('Catálogo: grados, secciones, cursos, personal y asignaciones');
$data = http('GET', "$root/api/data.php");
foreach ($data['institutions'] as &$ie) if ($ie['district'] === 'CHINCHA' || $ie['district'] === 'Chincha Alta' && $ie['code'] === '0275529') {
    $ie['level'] = 'Secundaria'; $ie['management'] = 'Pública de gestión directa'; $ie['district'] = 'Chincha Alta'; $ie['address'] = 'Chincha Alta, Ica';
}
unset($ie);
$grades = [];
foreach ($GRADOS as $gid => $gname) {
    $sections = [];
    foreach ($SECCIONES as $sid => [$g, $sname, $turno, $aula, $aforo]) {
        if ($g !== $gid) continue;
        $courses = [];
        foreach ($CURSOS as $code => [$cname, $hours]) {
            // Un único curso de catálogo por área: se reutilizan los que ya existían (c-1, c-2, c-3, c-7)
            // y los demás se crean con la oferta de 1.º A (la primera que procesa el servidor).
            $catalog = ['COM' => 'c-1', 'MAT' => 'c-2', 'CCSS' => 'c-3', 'CYT' => 'c-7'][$code] ?? 'crs-s-1a-' . strtolower($code);
            $id = $CURSOS_EXISTENTES[$sid][$code] ?? "crs-$sid-" . strtolower($code);
            $courses[] = ['id' => $id, 'code' => $code, 'name' => $cname, 'hours' => $hours, 'status' => 'Activo'] + ($id === $catalog ? [] : ['catalogId' => $catalog]);
        }
        $sections[] = ['id' => $sid, 'level' => 'Secundaria', 'grade' => $gname, 'name' => $sname, 'classroom' => $aula === 'SUM' ? 'Salón de usos múltiples' : 'Aula ' . substr($aula, 5),
            'shift' => $turno, 'phase' => 'Regular', 'capacity' => $aforo, 'leader' => $nombre[$docenteDe[$sid]['TUT']], 'courses' => $courses];
    }
    usort($sections, fn($a, $b) => strcmp($a['name'], $b['name']));
    $grades[] = ['id' => $gid, 'level' => 'Secundaria', 'name' => $gname, 'sections' => $sections];
}
$data['grades'] = $grades;
$data['vacancies'] = [];
foreach ($GRADOS as $gid => $gname) $data['vacancies'][] = ['id' => 'v-' . substr($gid, 2), 'grade' => $gname, 'regular' => $gid === 'g-4' ? 130 : 60, 'special' => 2];
$staff = [];
foreach ($DOCENTES as $code => $list) foreach ($list as [$id, $fn, $ln, $doc]) {
    $mail = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', explode(' ', $fn)[0] . '.' . explode(' ', $ln)[0]));
    $staff[] = ['id' => $id, 'documentType' => str_starts_with($doc, 'CE') ? 'CE' : 'DNI', 'document' => $doc, 'firstName' => $fn, 'lastName' => $ln,
        'email' => "$mail@santaana.example", 'phone' => '9' . substr($doc, -2) . ' ' . substr($doc, 2, 3) . ' ' . substr($doc, 5, 3), 'role' => 'Docente', 'status' => 'Activo'];
}
foreach ($OTROS as [$id, $fn, $ln, $doc, $role]) {
    $mail = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', explode(' ', $fn)[0] . '.' . explode(' ', $ln)[0]));
    $staff[] = ['id' => $id, 'documentType' => 'DNI', 'document' => $doc, 'firstName' => $fn, 'lastName' => $ln, 'email' => "$mail@santaana.example",
        'phone' => '9' . substr($doc, -2) . ' ' . substr($doc, 2, 3) . ' ' . substr($doc, 5, 3), 'role' => $role, 'status' => 'Activo'];
}
$data['staff'] = $staff;
// Asignación docente–sección con sus áreas (tutoría no es área curricular).
$asig = [];
foreach ($docenteDe as $sid => $byArea) foreach ($byArea as $code => $tid) if ($code !== 'TUT') $asig["$tid|$sid"][] = $CURSOS[$code][0];
$data['assignments'] = [];
$n = 0;
foreach ($asig as $key => $areas) {
    [$tid, $sid] = explode('|', $key);
    $id = ['st-1|s-1a' => 'as-1', 'st-2|s-1b' => 'as-2'][$key] ?? 'as-' . (100 + ++$n);
    $data['assignments'][] = ['id' => $id, 'staffId' => $tid, 'grade' => $GRADOS[$SECCIONES[$sid][0]], 'section' => $SECCIONES[$sid][1], 'areas' => $areas];
}
$saved = http('PUT', "$root/api/data.php", $data);
$courseCount = array_sum(array_map(fn($g) => array_sum(array_map(fn($s) => count($s['courses']), $g['sections'])), $saved['data']['grades']));
echo count($saved['data']['grades']) . " grados, " . count($SECCIONES) . " secciones, $courseCount cursos, " . count($saved['data']['staff']) . " personas, " . count($saved['data']['assignments']) . " asignaciones\n";

step('Vacantes 2026 por grado');
$items = [];
foreach ($GRADOS as $gid => $_g) $items[] = ['grade_id' => $gid, 'regular' => $gid === 'g-4' ? 130 : 60, 'special' => 2];
api('vacancies', [], ['year_id' => YEAR, 'items' => $items]);
echo "OK\n";

step('Turnos y plan semanal (lunes a viernes, hora pedagógica de 45 min)');
$shifts = api('shifts', ['year_id' => YEAR]);
$turno = [];
foreach ($shifts as $t) $turno[mb_strtoupper($t['name'])] = $t['id'];
foreach (['MAÑANA' => ['08:00', '13:00'], 'TARDE' => ['13:00', '18:00']] as $name => [$a, $b]) {
    if (!isset($turno[$name])) $turno[$name] = api('shifts', [], ['year_id' => YEAR, 'name' => $name, 'start_time' => $a, 'end_time' => $b, 'status' => 'Activo'])['id'];
}
// Seis horas pedagógicas por día con recreo de 30 minutos tras la tercera.
$FRANJAS = [
    'MAÑANA' => [['08:00', '08:45'], ['08:45', '09:30'], ['09:30', '10:15'], ['10:45', '11:30'], ['11:30', '12:15'], ['12:15', '13:00']],
    'TARDE' => [['13:00', '13:45'], ['13:45', '14:30'], ['14:30', '15:15'], ['15:45', '16:30'], ['16:30', '17:15'], ['17:15', '18:00']],
];
$RECREO = ['MAÑANA' => ['10:15', '10:45'], 'TARDE' => ['15:15', '15:45']];
$slots = [];
foreach ([1, 2, 3, 4, 5] as $d) foreach ($FRANJAS as $name => $list) {
    foreach ($list as [$a, $b]) $slots[] = ['weekday' => $d, 'shift_id' => $turno[$name], 'kind' => 'Clase', 'start_time' => $a, 'end_time' => $b];
    $slots[] = ['weekday' => $d, 'shift_id' => $turno[$name], 'kind' => 'Recreo', 'start_time' => $RECREO[$name][0], 'end_time' => $RECREO[$name][1]];
}
api('year-plan', [], ['year_id' => YEAR, 'work_days' => [1, 2, 3, 4, 5], 'pedagogical_minutes' => 45, 'slots' => $slots]);
echo count($slots) . " franjas\n";

step('Ambientes y vínculo sección–ambiente–turno');
$rooms = api('rooms', ['page' => 1, 'size' => 100]);
$roomByCode = [];
foreach (($rooms['items'] ?? $rooms) as $r) $roomByCode[$r['code']] = $r['id'];
$AMBIENTES = [];
foreach ($SECCIONES as $sid => [, , , $aula, $aforo]) $AMBIENTES[$aula] = $aula === 'SUM' ? ['Salón de usos múltiples', 'Auditorio', 150, 'Pabellón central', 180] : ['Aula ' . substr($aula, 5), 'Aula', 35, 'Pabellón ' . substr($aula, 5, 1), 48];
$AMBIENTES += ['LAB-CYT' => ['Laboratorio de Ciencias', 'Laboratorio', 35, 'Pabellón C', 72], 'AIP' => ['Aula de Innovación Pedagógica', 'Laboratorio', 35, 'Pabellón C', 64], 'BIB' => ['Biblioteca escolar', 'Biblioteca', 40, 'Pabellón central', 90], 'LOSA' => ['Losa deportiva', 'Losa deportiva', 120, 'Patio principal', 600]];
foreach ($AMBIENTES as $code => [$name, $type, $cap, $loc, $m2]) {
    $body = ['code' => $code, 'name' => $name, 'type' => $type, 'site_id' => 'ie-1', 'capacity' => $cap, 'status' => 'Activo', 'location' => $loc, 'surface_m2' => $m2, 'physical_condition' => 'Bueno'];
    $roomByCode[$code] = isset($roomByCode[$code]) ? api('rooms', ['id' => $roomByCode[$code]], $body, 'PATCH')['id'] : api('rooms', [], $body)['id'];
}
foreach ($SECCIONES as $sid => [, , $t, $aula]) api('section-catalogs', [], ['year_id' => YEAR, 'section_id' => $sid, 'room_id' => $roomByCode[$aula], 'shift_id' => $turno[mb_strtoupper($t)]]);
echo count($AMBIENTES) . " ambientes; " . count($SECCIONES) . " secciones vinculadas\n";

step('Horario semanal sin cruces (docente, sección y ambiente)');
// Se llena franja por franja (6 por día, lunes a viernes) cada turno por separado: en cada franja cada
// sección toma un área cuyo docente esté libre, priorizando a los docentes con más horas pendientes
// (los que ya no tienen holgura van primero). Un área tiene como máximo 2 horas por día. Después se unen
// las horas consecutivas de la misma área (sin cruzar el recreo) en un solo bloque.
mt_srand(2026);
$existing = api('schedule', ['year_id' => YEAR]);
$scheduled = [];
foreach ($existing as $b) $scheduled[$b['section_id']] = true;
$solution = [];
foreach (['MAÑANA', 'TARDE'] as $shift) {
    $group = array_values(array_filter($secIds, fn($sid) => mb_strtoupper($SECCIONES[$sid][2]) === $shift));
    $grid = null;
    for ($attempt = 0; $attempt < 5000 && !$grid; $attempt++) {
        $rem = []; $load = [];
        foreach ($group as $sid) foreach ($CURSOS as $code => [, $h]) { $rem[$sid][$code] = $h; $tid = $docenteDe[$sid][$code]; $load[$tid] = ($load[$tid] ?? 0) + $h; }
        $g = []; $ok = true; $left = 30;
        for ($d = 1; $d <= 5 && $ok; $d++) for ($p = 0; $p < 6 && $ok; $p++, $left--) {
            $used = []; $order = $group; shuffle($order);
            // Las secciones con un docente sin holgura eligen primero.
            usort($order, function ($a, $b) use ($rem, $load, $left, $docenteDe) {
                $f = fn($s) => max(array_map(fn($c) => $rem[$s][$c] > 0 ? $load[$docenteDe[$s][$c]] / $left : 0, array_keys($rem[$s])));
                return $f($b) <=> $f($a);
            });
            foreach ($order as $sid) {
                $best = null; $bestScore = -1;
                foreach ($rem[$sid] as $code => $r) {
                    if ($r <= 0) continue;
                    $tid = $docenteDe[$sid][$code];
                    if (isset($used[$tid])) continue;
                    $today = 0; for ($k = 0; $k < $p; $k++) if (($g[$sid][$d][$k] ?? '') === $code) $today++;
                    if ($today >= 2) continue;
                    $prev = $p > 0 && $p !== 3 && ($g[$sid][$d][$p - 1] ?? '') === $code;
                    $score = $load[$tid] / $left * 10 + $r + ($prev ? 3 : 0) + mt_rand(0, 100) / 100;
                    if ($score > $bestScore) { $bestScore = $score; $best = $code; }
                }
                if ($best === null) { $ok = false; break; }
                $g[$sid][$d][$p] = $best; $rem[$sid][$best]--; $tid = $docenteDe[$sid][$best]; $used[$tid] = true; $load[$tid]--;
            }
            if ($ok) foreach ($load as $l) if ($l > $left - 1) { $ok = false; break; }
        }
        if ($ok) $grid = $g;
    }
    if (!$grid) throw new RuntimeException("No se encontró un horario sin cruces para el turno $shift.");
    foreach ($grid as $sid => $days) foreach ($days as $d => $cells) {
        $p = 0;
        while ($p < 6) {
            $code = $cells[$p]; $end = $p;
            while ($end + 1 < 6 && $end + 1 !== 3 && $cells[$end + 1] === $code) $end++;
            $solution[] = [$sid, $code, $docenteDe[$sid][$code], $d, $FRANJAS[$shift][$p][0], $FRANJAS[$shift][$end][1]];
            $p = $end + 1;
        }
    }
    echo "Turno $shift: horario encontrado en " . $attempt . " intento(s)\n";
}
$posted = 0; $skipped = 0;
foreach ($solution as [$sid, $code, $tid, $d, $a, $b]) {
    if (isset($scheduled[$sid])) { $skipped++; continue; }
    $courseId = $CURSOS_EXISTENTES[$sid][$code] ?? "crs-$sid-" . strtolower($code);
    api('schedule', [], ['year_id' => YEAR, 'staff_id' => $tid, 'section_id' => $sid, 'grade_id' => $SECCIONES[$sid][0], 'course_id' => $courseId, 'weekday' => $d, 'start_time' => $a, 'end_time' => $b]);
    $posted++;
}
echo "$posted bloques registrados" . ($skipped ? " ($skipped omitidos: la sección ya tenía horario)" : '') . "\n";

step('Calendario 2026: feriados y vacaciones de medio año');
$FERIADOS = [
    ['2026-04-02', 'Jueves Santo'], ['2026-04-03', 'Viernes Santo'], ['2026-05-01', 'Día del Trabajo'],
    ['2026-06-29', 'San Pedro y San Pablo'], ['2026-07-06', 'Día del Maestro'], ['2026-07-23', 'Día de la Fuerza Aérea del Perú'],
    ['2026-07-27', 'Vacaciones de medio año'], ['2026-07-28', 'Fiestas Patrias'], ['2026-07-29', 'Fiestas Patrias'], ['2026-07-30', 'Vacaciones de medio año'], ['2026-07-31', 'Vacaciones de medio año'],
    ['2026-08-03', 'Vacaciones de medio año'], ['2026-08-04', 'Vacaciones de medio año'], ['2026-08-05', 'Vacaciones de medio año'], ['2026-08-06', 'Batalla de Junín'], ['2026-08-07', 'Vacaciones de medio año'],
    ['2026-10-08', 'Combate de Angamos'], ['2026-12-08', 'Inmaculada Concepción'],
];
$current = [];
foreach (api('special-dates', ['year_id' => YEAR]) as $x) $current[$x['date']] = true;
$added = 0;
foreach ($FERIADOS as [$date, $desc]) {
    if (isset($current[$date])) continue;
    try { api('special-dates', [], ['year_id' => YEAR, 'date' => $date, 'description' => $desc, 'type' => 'Día no lectivo', 'teaching' => false, 'status' => 'Activo']); $added++; }
    catch (RuntimeException $e) { echo "  $date: {$e->getMessage()}\n"; }
}
foreach ([['2026-03-09', 'Inicio del año escolar 2026', 'Actividad institucional'], ['2026-08-30', 'Santa Rosa de Lima (domingo)', 'Efeméride'], ['2026-10-29', 'Aniversario institucional (actividad cívica)', 'Actividad institucional'], ['2026-12-18', 'Clausura del año escolar', 'Actividad institucional']] as [$date, $desc, $type]) {
    if (isset($current[$date])) continue;
    try { api('special-dates', [], ['year_id' => YEAR, 'date' => $date, 'description' => $desc, 'type' => $type, 'teaching' => true, 'status' => 'Activo']); $added++; }
    catch (RuntimeException $e) { echo "  $date: {$e->getMessage()}\n"; }
}
echo "$added fechas especiales\n";

step('Estudiantes y matrículas en las secciones nuevas o vacías');
$NOMBRES_F = ['Valentina', 'Sofía Alejandra', 'Ariana', 'Daniela', 'Nicole', 'Kiara', 'Antonella', 'Brianna', 'Ximena', 'Fernanda', 'Lucero', 'Abigail', 'Allison', 'Danna', 'Milagros', 'Yamileth'];
$NOMBRES_M = ['Santiago', 'Sebastián', 'Leonardo', 'Matías', 'Gael', 'Alessandro', 'Jhordan', 'Piero', 'Fabricio', 'Dylan', 'Bryan', 'Jesús Alberto', 'Renzo', 'Anthony', 'Jean Pierre', 'Luis Ángel'];
$APELLIDOS = ['Huamán', 'Quispe', 'Pachas', 'Tasayco', 'Hernández', 'Saravia', 'Cartagena', 'Yataco', 'Munayco', 'Ramos', 'Napa', 'Lévano', 'Ávalos', 'Tipiani', 'Sotelo', 'Torres', 'Guillén', 'Chacaliaza', 'Rojas', 'Cabrera', 'Matta', 'Uribe', 'Magallanes', 'Bendezú', 'Calderón', 'Anyosa'];
$PADRES_F = ['Rosa', 'María Elena', 'Patricia', 'Carmen', 'Gloria', 'Silvia', 'Juana', 'Luz Marina', 'Maritza', 'Nancy'];
$PADRES_M = ['Carlos', 'José Luis', 'Miguel', 'Jorge', 'Raúl', 'Víctor', 'César', 'Juan Carlos', 'Wilber', 'Edwin'];
$POR_SECCION = 6;
$newStudents = 0; $newEnrollments = 0; $seq = 0;
mt_srand(5);
$birthBase = ['g-1' => 2014, 'g-2' => 2013, 'g-3' => 2012, 'g-4' => 2011, 'g-5' => 2010];
foreach ($SECCIONES as $sid => [$gid, $sname]) {
    $count = (int)(api('enrollments', ['year' => YEAR, 'year_id' => YEAR, 'section' => $sid, 'page' => 1])['total'] ?? 0);
    for ($i = $count; $i < $POR_SECCION; $i++) {
        $seq++;
        $code = sprintf('SA26-%s%s-%02d', substr($gid, 2), $sname, $i + 1);
        $female = ($seq % 2) === 0;
        $first = $female ? $NOMBRES_F[mt_rand(0, count($NOMBRES_F) - 1)] : $NOMBRES_M[mt_rand(0, count($NOMBRES_M) - 1)];
        $ap1 = $APELLIDOS[mt_rand(0, count($APELLIDOS) - 1)]; $ap2 = $APELLIDOS[mt_rand(0, count($APELLIDOS) - 1)];
        $mother = $PADRES_F[mt_rand(0, count($PADRES_F) - 1)] . ' ' . $ap2 . ' ' . $APELLIDOS[mt_rand(0, count($APELLIDOS) - 1)];
        $father = $PADRES_M[mt_rand(0, count($PADRES_M) - 1)] . ' ' . $ap1 . ' ' . $APELLIDOS[mt_rand(0, count($APELLIDOS) - 1)];
        $found = api('students', ['search' => $code, 'all_years' => 1])['items'] ?? [];
        $student = null;
        foreach ($found as $f) if ($f['code'] === $code) $student = $f;
        if (!$student) {
            $student = api('students', [], [
                'code' => $code, 'document_type' => 'DNI', 'document_number' => sprintf('79%06d', 100000 + $seq * 37), 'first_name' => $first, 'last_name' => "$ap1 $ap2",
                'birth_date' => sprintf('%d-%02d-%02d', $birthBase[$gid], mt_rand(1, 12), mt_rand(1, 28)), 'sex' => $female ? 'F' : 'M', 'status' => 'Activo',
                'address' => ['department' => 'Ica', 'district' => ['Chincha Alta', 'Pueblo Nuevo', 'Sunampe', 'Grocio Prado', 'Alto Larán'][mt_rand(0, 4)], 'address' => ['Calle Lima', 'Av. Benavides', 'Jr. Ayacucho', 'Calle Grau', 'Av. Mariscal Castilla'][mt_rand(0, 4)] . ' ' . mt_rand(100, 999)],
                'guardians' => [
                    ['name' => $mother, 'relationship' => 'Madre', 'document' => sprintf('4%07d', mt_rand(1000000, 9999999)), 'phone' => sprintf('9%02d %03d %03d', mt_rand(10, 99), mt_rand(0, 999), mt_rand(0, 999)), 'is_primary' => true],
                    ['name' => $father, 'relationship' => 'Padre', 'document' => sprintf('4%07d', mt_rand(1000000, 9999999)), 'phone' => sprintf('9%02d %03d %03d', mt_rand(10, 99), mt_rand(0, 999), mt_rand(0, 999)), 'is_primary' => false],
                ],
            ]);
            $newStudents++;
        }
        try {
            api('enrollments', [], ['year_id' => YEAR, 'student_id' => $student['id'], 'grade_id' => $gid, 'section_id' => $sid, 'phase_id' => 'ph-1', 'enrollment_date' => '2026-03-09', 'enrollment_type' => 'Ingreso']);
            $newEnrollments++;
        } catch (RuntimeException $e) { echo "  $code: {$e->getMessage()}\n"; }
    }
}
echo "$newStudents estudiantes nuevos; $newEnrollments matrículas\n";

step('Pagos de matrícula de los nuevos estudiantes (QR Yape/Plin)');
$reg = 0; $conf = 0; $fail = 0; $k = 0;
foreach (api('payments', ['year_id' => YEAR, 'search' => 'SA26-', 'registered' => 0, 'page' => 1, 'size' => 100])['items'] ?? [] as $p) {
    $k++;
    if ($k % 4 === 0) continue; // uno de cada cuatro queda sin pagar
    $detail = api('payments', ['enrollment_id' => $p['enrollment_id']]);
    $method = $k % 3 ? 'Yape' : 'Plin';
    $op = $method === 'Yape' ? sprintf('0%07d', 4600000 + $k * 113) : sprintf('PL-2026022%d-%04d', $k % 9, 1000 + $k * 7);
    try {
        $r = api('payments', [], ['enrollment_id' => $p['enrollment_id'], 'method' => $method, 'operation_code' => $op, 'payer_relationship' => 'Apoderado de la ficha', 'payer_guardian_id' => $detail['guardians'][0]['id']]);
        $reg++;
        if ($k % 7 === 1) { // uno de cada siete se marca fallido
            api('payment-confirm', [], ['enrollment_id' => $p['enrollment_id'], 'action' => 'fail', 'reason' => ['Código no encontrado en Yape', 'Importe no coincide', 'Operación revertida'][mt_rand(0, 2)]]);
            $fail++;
        } else if ($k % 3 !== 2) {
            api('payment-confirm', [], ['enrollment_id' => $p['enrollment_id'], 'action' => 'confirm', 'reviewed_operation_code' => $r['operation_code'], 'reviewed_method' => $r['method'], 'verified_payer_name' => $r['payer_name'], 'verified_amount' => $r['amount'], 'verification_note' => '']);
            $conf++;
        }
    } catch (RuntimeException $e) { echo "  {$p['student_code']}: {$e->getMessage()}\n"; }
}
echo "$reg operaciones registradas; $conf confirmadas; $fail marcadas fallido\n";
echo "\nSimulación cargada.\n";
