<?php
declare(strict_types=1);
// Pruebas unitarias de los casos de uso migrados en la Fase 2 (Estudiantes, Cambio de sección,
// Traslados, Asistencia, Nóminas y Horarios) con repositorios en memoria. Sin PDO, HTTP ni base de datos.
require_once __DIR__.'/../../api/Autoload.php';
require_once __DIR__.'/../../api/Infrastructure/InMemory/RepositoriosMemoria.php';

use IE22627\Application\UseCases\CambiarSeccion;
use IE22627\Application\UseCases\EnviarNomina;
use IE22627\Application\UseCases\GenerarNomina;
use IE22627\Application\UseCases\GuardarAsistencia;
use IE22627\Application\UseCases\GuardarEstudiante;
use IE22627\Application\UseCases\ProgramarBloqueHorario;
use IE22627\Application\UseCases\RegistrarTraslado;
use IE22627\Domain\Asistencia\ReglasAsistencia;
use IE22627\Domain\Shared\ReglaNegocioError;
use IE22627\Infrastructure\InMemory\AniosMemoria;
use IE22627\Infrastructure\InMemory\AsistenciaMemoria;
use IE22627\Infrastructure\InMemory\AuditoriaMemoria;
use IE22627\Infrastructure\InMemory\AutorizacionMemoria;
use IE22627\Infrastructure\InMemory\EstudiantesMemoria;
use IE22627\Infrastructure\InMemory\HorarioMemoria;
use IE22627\Infrastructure\InMemory\InscripcionesMemoria;
use IE22627\Infrastructure\InMemory\TurnosMemoria;
use IE22627\Infrastructure\InMemory\MatriculasMemoria;
use IE22627\Infrastructure\InMemory\NominasMemoria;
use IE22627\Infrastructure\InMemory\SeccionesMemoria;
use IE22627\Infrastructure\InMemory\TrasladosMemoria;

$checks = 0;
function ok(bool $cond, string $label): void
{
    global $checks;
    if (!$cond) {
        throw new RuntimeException('FALLO UNITARIO: '.$label);
    }
    $checks++;
    echo "UNIDAD F2 OK $checks · $label\n";
}
function rechaza(callable $fn, string $tipo, string $fragmento): void
{
    try {
        $fn();
    } catch (ReglaNegocioError $e) {
        ok($e->tipo === $tipo && str_contains($e->getMessage(), $fragmento), "Rechazo {$tipo}: {$fragmento}");
        return;
    }
    throw new RuntimeException('Se esperaba rechazo: '.$fragmento);
}

const ANIO = ['id' => 'y1', 'year_number' => 2027, 'status_name' => 'Activo', 'start_date' => '2027-03-01', 'end_date' => '2027-12-15'];
function anios(array $extra = []): AniosMemoria { return new AniosMemoria(['y1' => [...ANIO, ...$extra]]); }
function secciones(array $ocupacion = []): SeccionesMemoria
{
    $base = ['grade_id' => 'g1', 'capacity' => 2, 'section_status' => 'Activo', 'grade_status' => 'Activo'];
    return new SeccionesMemoria(['s1' => ['id' => 's1', ...$base], 's2' => ['id' => 's2', ...$base], 's3' => ['id' => 's3', ...$base, 'grade_id' => 'g2']], $ocupacion);
}
function matriculaActiva(MatriculasMemoria $m, string $id = 'enr1', string $seccion = 's1'): void
{
    $m->filas[$id] = ['id' => $id, 'student_id' => 'e1', 'year_id' => 'y1', 'grade_id' => 'g1', 'section_id' => $seccion, 'status' => 'Activo', 'enrollment_date' => '2027-03-10'];
}

// ---------------------------------------------------------------- Estudiantes
$fichaBase = ['document_type' => 'DNI', 'document_number' => '12345678', 'code' => 'C-1', 'first_name' => 'Ana', 'last_name' => 'Prueba',
    'birth_date' => '2015-05-01', 'status' => 'Activo', 'sex' => 'F',
    'guardians' => [['name' => 'Tutor', 'relationship' => 'Madre', 'email' => 'tutor@example.invalid', 'is_primary' => true]]];
$escEst = function (array $estudiantes = [], ?MatriculasMemoria $m = null, ?AsistenciaMemoria $a = null) {
    $est = new EstudiantesMemoria($estudiantes);
    $m ??= new MatriculasMemoria();
    $n = 0;
    $caso = new GuardarEstudiante($est, $m, anios(), $a ?? new AsistenciaMemoria(), new AutorizacionMemoria(), function (string $p) use (&$n) { return $p.'-'.(++$n); }, fn() => '2027-04-01');
    return [$caso, $est, $m];
};
[$caso, $est] = $escEst();
$d = $caso->ejecutar($fichaBase, null);
ok($d['id'] === 'stu-1' && $d['status'] === 'Activo' && count($d['guardians']) === 1 && $est->propietarios['stu-1'] === 'usr-mem', 'Estudiantes: alta con apoderado principal y propietario');
rechaza(fn() => $escEst()[0]->ejecutar([...$fichaBase, 'document_number' => '123'], null), ReglaNegocioError::VALIDACION, 'DNI debe tener 8');
rechaza(fn() => $escEst()[0]->ejecutar([...$fichaBase, 'birth_date' => '2030-01-01'], null), ReglaNegocioError::VALIDACION, 'fuera de rango');
rechaza(fn() => $escEst()[0]->ejecutar([...$fichaBase, 'guardians' => []], null), ReglaNegocioError::VALIDACION, 'entre uno y diez');
rechaza(fn() => $escEst()[0]->ejecutar([...$fichaBase, 'guardians' => [['name' => 'A', 'relationship' => 'P'], ['name' => 'B', 'relationship' => 'M']]], null), ReglaNegocioError::VALIDACION, 'exactamente un representante principal');
rechaza(fn() => $escEst()[0]->ejecutar([...$fichaBase, 'guardians' => [['id' => 'gua-x', 'name' => 'A', 'relationship' => 'P', 'is_primary' => 1]]], null), ReglaNegocioError::VALIDACION, 'ajeno');
rechaza(fn() => $escEst()[0]->ejecutar([...$fichaBase, 'guardians' => [['name' => 'A', 'relationship' => 'P', 'is_primary' => 1, 'email' => 'malo']]], null), ReglaNegocioError::VALIDACION, 'Correo');
$existente = ['e1' => [...$fichaBase, 'id' => 'e1', 'version' => 3]];
rechaza(fn() => $escEst($existente)[0]->ejecutar([...$fichaBase, 'version' => 2], 'e1'), ReglaNegocioError::CONFLICTO, 'Otro usuario');
rechaza(fn() => $escEst()[0]->ejecutar($fichaBase, 'nadie'), ReglaNegocioError::NO_ENCONTRADO, 'Estudiante no encontrado');
// RN09: la baja aplica el estado a la matrícula activa y deja historial; la ficha conserva su estado global.
$m = new MatriculasMemoria();
matriculaActiva($m);
[$caso, $est, $m] = $escEst($existente, $m);
$caso->ejecutar([...$fichaBase, 'version' => 3, 'status' => 'Retirado', 'status_date' => '2027-05-02', 'status_reason' => 'Cambio de domicilio'], 'e1');
ok($m->filas['enr1']['status'] === 'Retirado' && $m->historial[0]['nuevo'] === 'Retirado' && $est->estudiantes['e1']['status'] === 'Retirado', 'RN09: baja aplicada a la matrícula con historial, sin borrar datos');
$m = new MatriculasMemoria();
matriculaActiva($m);
$a = new AsistenciaMemoria(['y1|s1|2027-05-02']);
rechaza(fn() => $escEst($existente, $m, $a)[0]->ejecutar([...$fichaBase, 'version' => 3, 'status' => 'Retirado', 'status_date' => '2027-05-02', 'status_reason' => 'x'], 'e1'), ReglaNegocioError::CONFLICTO, 'asistencia cerrado');
$m = new MatriculasMemoria();
matriculaActiva($m);
rechaza(fn() => $escEst($existente, $m)[0]->ejecutar([...$fichaBase, 'version' => 3, 'status' => 'Fallecido', 'context_year' => 'y1', 'status_date' => '2027-03-01', 'status_reason' => 'x'], 'e1'), ReglaNegocioError::VALIDACION, 'no puede preceder');
$m = new MatriculasMemoria();
matriculaActiva($m);
$m->filas['enr1']['status'] = 'Retirado';
rechaza(fn() => $escEst($existente, $m)[0]->ejecutar([...$fichaBase, 'version' => 3, 'status' => 'Activo', 'context_year' => 'y1'], 'e1'), ReglaNegocioError::CONFLICTO, 'reingresar');

// ---------------------------------------------------------------- Cambio de sección
$escCambio = function (array $ocupacion = [], array $cerrados = [], array $asistencias = [], ?AutorizacionMemoria $auth = null) {
    $m = new MatriculasMemoria();
    matriculaActiva($m);
    $a = new AsistenciaMemoria($cerrados);
    $a->asistencias = $asistencias;
    return [new CambiarSeccion($m, anios(), secciones($ocupacion), $a, $auth ?? new AutorizacionMemoria(), new TurnosMemoria(), new InscripcionesMemoria()), $m];
};
$cambio = ['enrollment_id' => 'enr1', 'section_id' => 's2', 'date' => '2027-06-01', 'resolution' => 'RD-01'];
[$caso, $m] = $escCambio();
$r = $caso->ejecutar($cambio);
ok($m->filas['enr1']['section_id'] === 's2' && isset($m->cambios[$r['id']]) && $m->historial[0]['motivo'] === 'Cambio de sección: RD-01', 'Cambio de sección: registra cambio, actualiza sección e historial');
// Coherencia sección–turno–cursos: los cursos anteriores pasan al historial y la confirmación de turno
// se traslada al turno de la sección nueva; sin turno en la sección nueva, la confirmación se elimina.
$turnosCambio = new TurnosMemoria([['id' => 't-tarde', 'name' => 'Tarde', 'start_time' => '13:00:00', 'end_time' => '18:00:00']], ['s2' => 't-tarde']);
$turnosCambio->elecciones['enr1'] = ['s1', 't-manana'];
$inscCambio = new InscripcionesMemoria();
$inscCambio->inscripciones['enr1'] = ['c-s1-mat', 'c-s1-com'];
$mCambio = new MatriculasMemoria();
matriculaActiva($mCambio);
$rCambio = (new CambiarSeccion($mCambio, anios(), secciones([]), new AsistenciaMemoria([]), new AutorizacionMemoria(), $turnosCambio, $inscCambio))->ejecutar($cambio);
ok($rCambio['courses_removed'] === 2 && $inscCambio->inscritasDeMatricula('enr1') === [] && count($inscCambio->historial) === 2 && $inscCambio->historial[0]['reason'] === 'Cambio de sección: RD-01', 'Cambio de sección: cursos de la sección anterior pasan al historial y se retiran');
ok($turnosCambio->eleccionConfirmada('enr1', 's2', 't-tarde') && $rCambio['shift']['id'] === 't-tarde', 'Cambio de sección: la confirmación de turno pasa al turno de la sección nueva');
$turnosSin = new TurnosMemoria([], []);
$turnosSin->elecciones['enr1'] = ['s1', 't-manana'];
$mSin = new MatriculasMemoria();
matriculaActiva($mSin);
$rSin = (new CambiarSeccion($mSin, anios(), secciones([]), new AsistenciaMemoria([]), new AutorizacionMemoria(), $turnosSin, new InscripcionesMemoria()))->ejecutar($cambio);
ok($rSin['shift'] === null && !isset($turnosSin->elecciones['enr1']), 'Cambio de sección: sin turno en la sección nueva se elimina la confirmación anterior');
rechaza(fn() => $escCambio()[0]->ejecutar([...$cambio, 'section_id' => 's1']), ReglaNegocioError::CONFLICTO, 'distinta');
rechaza(fn() => $escCambio()[0]->ejecutar([...$cambio, 'section_id' => 's3']), ReglaNegocioError::VALIDACION, 'no pertenece al grado');
rechaza(fn() => $escCambio(['y1|s2' => 2])[0]->ejecutar($cambio), ReglaNegocioError::CONFLICTO, 'vacantes');
rechaza(fn() => $escCambio()[0]->ejecutar([...$cambio, 'date' => '2027-03-01']), ReglaNegocioError::VALIDACION, 'posterior al último cambio');
rechaza(fn() => $escCambio([], ['y1|s2|2027-06-01'])[0]->ejecutar($cambio), ReglaNegocioError::CONFLICTO, 'asistencia cerrado');
rechaza(fn() => $escCambio([], [], [['student_id' => 'e1', 'year_id' => 'y1', 'date' => '2027-06-03']])[0]->ejecutar($cambio), ReglaNegocioError::CONFLICTO, 'Hay asistencias');
rechaza(fn() => $escCambio([], [], [], new AutorizacionMemoria('doc', false, ['y1|s1']))[0]->ejecutar($cambio), ReglaNegocioError::PROHIBIDO, 'No tiene acceso');
rechaza(fn() => $escCambio()[0]->ejecutar([...$cambio, 'enrollment_id' => 'zz']), ReglaNegocioError::NO_ENCONTRADO, 'Matrícula no encontrada');

// ---------------------------------------------------------------- Traslados
$escTras = function (string $estado = 'Activo', ?AutorizacionMemoria $auth = null, string $estadoMatricula = 'Activo') {
    $m = new MatriculasMemoria();
    matriculaActiva($m);
    $m->filas['enr1']['status'] = $estadoMatricula;
    $est = new EstudiantesMemoria(['e1' => ['id' => 'e1', 'status' => $estado, 'version' => 1]]);
    $t = new TrasladosMemoria(['inst1']);
    return [new RegistrarTraslado($t, $est, $m, anios(), new AsistenciaMemoria(), $auth ?? new AutorizacionMemoria()), $m, $est, $t];
};
$salida = ['student_id' => 'e1', 'institution_id' => 'inst1', 'type' => 'Salida', 'enrollment_id' => 'enr1', 'date' => '2027-07-01', 'resolution' => 'RD-2', 'documents' => ['DNI', 'DNI']];
[$caso, $m, , $t] = $escTras();
$r = $caso->ejecutar($salida);
ok($m->filas['enr1']['status'] === 'Trasladado' && $t->traslados[$r['id']]['status'] === 'Aplicado' && $t->traslados[$r['id']]['documents'] === ['DNI'], 'Traslado de salida: matrícula Trasladado, documentos sin duplicar');
[$caso, , $est, $t] = $escTras('Retirado');
$r = $caso->ejecutar([...$salida, 'type' => 'Ingreso']);
ok($est->estudiantes['e1']['status'] === 'Activo' && $t->traslados[$r['id']]['status'] === 'Registrado', 'Traslado de ingreso reactiva la ficha');
rechaza(fn() => $escTras('Fallecido')[0]->ejecutar([...$salida, 'type' => 'Ingreso']), ReglaNegocioError::VALIDACION, 'fallecido');
rechaza(fn() => $escTras('Activo', new AutorizacionMemoria('sec', false, null, ['e1']))[0]->ejecutar([...$salida, 'type' => 'Ingreso']), ReglaNegocioError::PROHIBIDO, 'Administración');
rechaza(fn() => $escTras('Activo', null, 'Retirado')[0]->ejecutar($salida), ReglaNegocioError::CONFLICTO, 'no está activa');
rechaza(fn() => $escTras()[0]->ejecutar([...$salida, 'date' => '2028-01-01']), ReglaNegocioError::VALIDACION, 'Fecha fuera');
rechaza(fn() => $escTras()[0]->ejecutar([...$salida, 'documents' => []]), ReglaNegocioError::VALIDACION, 'documentos');
rechaza(fn() => $escTras()[0]->ejecutar([...$salida, 'institution_id' => 'otra']), ReglaNegocioError::NO_ENCONTRADO, 'Institución');

// ---------------------------------------------------------------- Asistencia
$dias = [['date' => '2027-04-01', 'blocked' => false], ['date' => '2027-04-02', 'blocked' => false], ['date' => '2027-04-03', 'blocked' => true]];
$intervalos = [['id' => 'enr1', 'student_id' => 'e1', 'code' => 'C1', 'student_name' => 'Prueba Ana', 'section_id' => 's1', 'enrollment_date' => '2027-03-10', 'changes' => [], 'history' => [['effective_date' => '2027-04-02', 'new_status' => 'Retirado']]]];
$hojaEst = ReglasAsistencia::estudiantesDeHoja($intervalos, $dias, 's1');
ok(!isset($hojaEst['e1']['locked']['2027-04-01']) && $hojaEst['e1']['locked']['2027-04-02'] === 'RE', 'Asistencia: días posteriores a la salida bloqueados (RE)');
ok(ReglasAsistencia::estudiantesDeHoja($intervalos, $dias, 's2') === [], 'Asistencia: estudiante de otra sección no aparece');
$escAsis = function () use ($dias) {
    $a = new AsistenciaMemoria();
    $a->dias = $dias;
    $a->estudiantesHoja = ['e1' => ['id' => 'e1', 'locked' => ['2027-04-03' => 'NA']]];
    return [new GuardarAsistencia($a, anios(), secciones()), $a];
};
$base = ['year_id' => 'y1', 'section_id' => 's1', 'month' => 4, 'version' => 0];
[$caso, $a] = $escAsis();
$h = $caso->ejecutar([...$base, 'changes' => [['student_id' => 'e1', 'date' => '2027-04-01', 'state' => 'A']]]);
ok($h['filled'] === 1 && $h['month']['version'] === 1, 'Asistencia: guarda celda y aumenta la versión');
rechaza(fn() => $caso->ejecutar([...$base, 'version' => 0, 'changes' => []]), ReglaNegocioError::CONFLICTO, 'otra sesión');
rechaza(fn() => $caso->ejecutar([...$base, 'version' => 1, 'changes' => []], true), ReglaNegocioError::CONFLICTO, 'Complete todos');
// En memoria no hay rollback: el intento fallido dejó la versión en 2 (en MySQL la transacción la revierte).
$h = $caso->ejecutar([...$base, 'version' => 2, 'changes' => [['student_id' => 'e1', 'date' => '2027-04-02', 'state' => 'F']]], true);
ok($h['month']['closed_at'] !== null, 'Asistencia: cierra el mes completo');
rechaza(fn() => $caso->ejecutar([...$base, 'version' => 2, 'changes' => []]), ReglaNegocioError::CONFLICTO, 'solo lectura');
rechaza(fn() => $escAsis()[0]->ejecutar([...$base, 'changes' => [['student_id' => 'e1', 'date' => '2027-04-03', 'state' => 'A']]]), ReglaNegocioError::CONFLICTO, 'no lectivos');
rechaza(fn() => $escAsis()[0]->ejecutar([...$base, 'changes' => [['student_id' => 'e1', 'date' => '2027-04-01', 'state' => 'X']]]), ReglaNegocioError::VALIDACION, 'no válida');
rechaza(fn() => $escAsis()[0]->ejecutar([...$base, 'changes' => [['student_id' => 'otro', 'date' => '2027-04-01', 'state' => 'A']]]), ReglaNegocioError::VALIDACION, 'no pertenece');
[$caso, $a] = $escAsis();
$a->registros['e1|2027-04-01'] = ['mes' => 'otro-mes', 'estado' => 'A'];
rechaza(fn() => $caso->ejecutar([...$base, 'changes' => [['student_id' => 'e1', 'date' => '2027-04-01', 'state' => 'A']]]), ReglaNegocioError::CONFLICTO, 'otra sección');

// ---------------------------------------------------------------- Nóminas
$activas = ['y1|s1' => [['id' => 'enr1', 'student_id' => 'e1', 'code' => 'C1', 'name' => 'Prueba Ana']]];
$nominas = new NominasMemoria($activas);
$gen = new GenerarNomina($nominas, anios(), secciones(), fn(string $p) => $p.'-abcdefghij');
$entradaNom = ['year_id' => 'y1', 'section_id' => 's1', 'grade_id' => 'g1', 'type' => 'Regular', 'responsible' => 'Dirección', 'resolution' => 'RD-3', 'date' => '2027-04-10'];
$n = $gen->ejecutar($entradaNom);
ok($n['version'] === 1 && $n['number'] === 'N-2027-ABCDEFGHIJ' && count($n['students']) === 1, 'Nóminas: genera V1 con instantánea y número');
rechaza(fn() => $gen->ejecutar($entradaNom), ReglaNegocioError::CONFLICTO, 'confirme una nueva versión');
rechaza(fn() => (new GenerarNomina(new NominasMemoria(), anios(), secciones(), fn($p) => 'x'))->ejecutar($entradaNom), ReglaNegocioError::CONFLICTO, 'no tiene matrículas activas');
rechaza(fn() => $gen->ejecutar([...$entradaNom, 'type' => 'Otra', 'expected_version' => 1]), ReglaNegocioError::VALIDACION, 'no válida');
$aud = new AuditoriaMemoria();
$env = new EnviarNomina($nominas, new AutorizacionMemoria(), $aud);
$id = array_key_first($nominas->nominas);
$env->ejecutar(['payroll_id' => $id, 'version' => 1], 'usr-1');
$env->ejecutar(['payroll_id' => $id, 'version' => 1], 'usr-2');
ok($nominas->nominas[$id]['status'] === 'Enviada' && $nominas->envios[$id] === 'usr-1' && count($aud->eventos) === 2, 'Nóminas: envío idempotente y auditado');
rechaza(fn() => $env->ejecutar(['payroll_id' => $id, 'version' => 2], 'usr-1'), ReglaNegocioError::CONFLICTO, 'versión no coincide');
rechaza(fn() => $env->ejecutar(['payroll_id' => 'zz', 'version' => 1], 'usr-1'), ReglaNegocioError::NO_ENCONTRADO, 'Nómina no encontrada');

// ---------------------------------------------------------------- Horarios
$turno = ['id' => 't1', 'start_time' => '07:30:00', 'end_time' => '13:00:00'];
$plan = ['work_days' => [1, 2, 3, 4, 5], 'slots' => [
    ['weekday' => 1, 'shift_id' => 't1', 'kind' => 'Clase', 'start_time' => '08:00:00', 'end_time' => '08:45:00'],
    ['weekday' => 1, 'shift_id' => 't1', 'kind' => 'Clase', 'start_time' => '08:45:00', 'end_time' => '09:30:00'],
    ['weekday' => 1, 'shift_id' => 't1', 'kind' => 'Recreo', 'start_time' => '09:30:00', 'end_time' => '10:00:00'],
]];
$escHor = function (?array $p = null, ?array $t = null) use ($turno) {
    $h = new HorarioMemoria(['doc1', 'doc2'], ['s1|Matemática', 's2|Matemática'], $t === [] ? [] : ['y1|s1' => $t ?? $turno, 'y1|s2' => $t ?? $turno], $p, ['c1'=>['id'=>'c1','section_id'=>'s1','code'=>'TEST', 'course_name'=>'Matemática','hours'=>6], 'c2'=>['id'=>'c2','section_id'=>'s2','code'=>'TEST', 'course_name'=>'Matemática','hours'=>6]]);
    return [new ProgramarBloqueHorario($h, anios(), secciones()), $h];
};
$bloque = ['year_id' => 'y1', 'staff_id' => 'doc1', 'section_id' => 's1', 'grade_id' => 'g1', 'area_name' => 'Matemática', 'course_id' => 'c1', 'weekday' => 1, 'start_time' => '08:00', 'end_time' => '09:30'];
[$caso, $h] = $escHor($plan);
$b = $caso->ejecutar($bloque);
ok($b['start_time'] === '08:00:00' && count($h->bloques) === 1, 'Horarios: bloque en franjas de clase consecutivas');
rechaza(fn() => $caso->ejecutar([...$bloque, 'section_id' => 's2', 'course_id'=>'c2']), ReglaNegocioError::CONFLICTO, 'Cruce de horario');
rechaza(fn() => $caso->ejecutar([...$bloque, 'staff_id' => 'doc2']), ReglaNegocioError::CONFLICTO, 'Cruce de horario');
$caso->ejecutar(['year_id' => 'y1', 'action' => 'delete'], $b['id']);
ok($h->bloques === [], 'Horarios: retira un bloque');
rechaza(fn() => $escHor($plan)[0]->ejecutar([...$bloque, 'end_time' => '10:00']), ReglaNegocioError::CONFLICTO, 'sin recreos');
rechaza(fn() => $escHor($plan)[0]->ejecutar([...$bloque, 'weekday' => 6]), ReglaNegocioError::CONFLICTO, 'días laborables');
rechaza(fn() => $escHor()[0]->ejecutar([...$bloque, 'start_time' => '07:00']), ReglaNegocioError::CONFLICTO, 'rango del turno');
rechaza(fn() => $escHor(null, [])[0]->ejecutar($bloque), ReglaNegocioError::CONFLICTO, 'Vincule primero un turno');
rechaza(fn() => $escHor()[0]->ejecutar([...$bloque, 'staff_id' => 'inactivo']), ReglaNegocioError::VALIDACION, 'docente activo');
rechaza(fn() => $escHor()[0]->ejecutar([...$bloque, 'course_id' => 'inexistente']), ReglaNegocioError::VALIDACION, 'curso existente');
rechaza(fn() => $escHor()[0]->ejecutar([...$bloque, 'weekday' => 9]), ReglaNegocioError::VALIDACION, 'Día de semana');
rechaza(fn() => $escHor()[0]->ejecutar($bloque, 'zz'), ReglaNegocioError::NO_ENCONTRADO, 'Bloque no encontrado');

echo "UNIDAD F2 OK · {$checks} comprobaciones unitarias de módulos migrados\n";
