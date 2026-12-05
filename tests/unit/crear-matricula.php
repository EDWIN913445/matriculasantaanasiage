<?php
declare(strict_types=1);
// Pruebas unitarias del caso de uso CrearMatricula con repositorios en memoria.
// No usan PDO, HTTP ni base de datos.
require_once __DIR__.'/../../api/Autoload.php';
require_once __DIR__.'/../../api/Infrastructure/InMemory/RepositoriosMemoria.php';

use IE22627\Application\UseCases\CrearMatricula;
use IE22627\Domain\Shared\ReglaNegocioError;
use IE22627\Infrastructure\InMemory\AniosMemoria;
use IE22627\Infrastructure\InMemory\AsistenciaMemoria;
use IE22627\Infrastructure\InMemory\EstudiantesMemoria;
use IE22627\Infrastructure\InMemory\FasesMemoria;
use IE22627\Infrastructure\InMemory\MatriculasMemoria;
use IE22627\Infrastructure\InMemory\SeccionesMemoria;

$checks = 0;
function unitCheck(bool $ok, string $label): void
{
    global $checks;
    if (!$ok) {
        throw new RuntimeException('FALLO UNITARIO: '.$label);
    }
    $checks++;
    echo "UNIDAD OK $checks · $label\n";
}
function esperarError(callable $fn, string $tipo, string $fragmento): void
{
    try {
        $fn();
    } catch (ReglaNegocioError $e) {
        unitCheck($e->tipo === $tipo && str_contains($e->getMessage(), $fragmento),
            "Rechazo {$tipo}: {$fragmento}");
        return;
    }
    throw new RuntimeException('Se esperaba rechazo: '.$fragmento);
}

function escenario(array $sobrescribir = []): array
{
    $estudiantes = new EstudiantesMemoria(
        ['e1' => ['id' => 'e1', 'status' => 'Activo']],
        ['e1' => ['ap1', 'ap2']],
    );
    $anios = new AniosMemoria(['y1' => ['id' => 'y1', 'year_number' => 2027, 'status_name' => 'Activo', 'start_date' => '2027-03-01', 'end_date' => '2027-12-15']]);
    $secciones = new SeccionesMemoria(['s1' => ['id' => 's1', 'grade_id' => 'g1', 'capacity' => 2, 'section_status' => 'Activo', 'grade_status' => 'Activo']]);
    $fases = new FasesMemoria(['f1' => ['id' => 'f1', 'status_name' => 'Activo', 'from_date' => '2027-03-01', 'to_date' => '2027-12-15']]);
    $asistencia = new AsistenciaMemoria();
    $matriculas = new MatriculasMemoria();
    $estudiantes->estudiantes = $sobrescribir['estudiantes'] ?? $estudiantes->estudiantes;
    $estudiantes->apoderados = $sobrescribir['apoderados'] ?? $estudiantes->apoderados;
    $anios->anios = $sobrescribir['anios'] ?? $anios->anios;
    $secciones->secciones = $sobrescribir['secciones'] ?? $secciones->secciones;
    $secciones->ocupacion = $sobrescribir['ocupacion'] ?? [];
    $fases->fases = $sobrescribir['fases'] ?? $fases->fases;
    $asistencia->mesesCerrados = $sobrescribir['cerrados'] ?? [];
    $matriculas->salidas = $sobrescribir['salidas'] ?? [];
    return [
        'caso' => new CrearMatricula($anios, $estudiantes, $secciones, $fases, $matriculas, $asistencia),
        'matriculas' => $matriculas,
    ];
}

$entrada = ['year_id' => 'y1', 'student_id' => 'e1', 'grade_id' => 'g1', 'section_id' => 's1', 'phase_id' => 'f1',
    'enrollment_date' => '2027-03-10', 'enrollment_type' => 'Ingreso', 'guardian_id' => 'ap1'];

// Caso feliz: se crea ACTIVA, con apoderado y sin observaciones.
$e = escenario();
$fila = $e['caso']->ejecutar($entrada);
unitCheck(($fila['status'] ?? '') === 'Activo' && $fila['guardian_id'] === 'ap1', 'Matrícula válida queda ACTIVA con apoderado');

// RN02: la instantánea conserva el grado y la sección del momento; un cambio posterior no altera la fila.
unitCheck($fila['grade_id'] === 'g1' && $fila['section_id'] === 's1', 'RN02 conserva grado y sección al crear');

// RN01: estudiante fallecido, retirado o trasladado no se matricula.
esperarError(fn() => escenario(['estudiantes' => ['e1' => ['id' => 'e1', 'status' => 'Fallecido']]])['caso']->ejecutar($entrada), ReglaNegocioError::CONFLICTO, 'fallecido');
esperarError(fn() => escenario(['estudiantes' => ['e1' => ['id' => 'e1', 'status' => 'Retirado']]])['caso']->ejecutar($entrada), ReglaNegocioError::CONFLICTO, 'no está activo');
esperarError(fn() => escenario(['estudiantes' => ['e1' => ['id' => 'e1', 'status' => 'Trasladado']]])['caso']->ejecutar($entrada), ReglaNegocioError::CONFLICTO, 'no está activo');

// RN01: no puede haber dos matrículas ACTIVAS del mismo estudiante en el mismo año.
$dup = escenario();
$dup['caso']->ejecutar($entrada);
esperarError(fn() => $dup['caso']->ejecutar($entrada), ReglaNegocioError::CONFLICTO, 'ya tiene matrícula activa');

// RN03: sin apoderado vinculado o con apoderado ajeno, se rechaza.
esperarError(fn() => escenario(['apoderados' => ['e1' => []]])['caso']->ejecutar($entrada), ReglaNegocioError::VALIDACION, 'representante');
esperarError(fn() => escenario()['caso']->ejecutar([...$entrada, 'guardian_id' => 'ajeno']), ReglaNegocioError::VALIDACION, 'representante');

// Año cerrado o inexistente.
esperarError(fn() => escenario(['anios' => ['y1' => ['id' => 'y1', 'year_number' => 2027, 'status_name' => 'Cerrado', 'start_date' => '2027-03-01', 'end_date' => '2027-12-15']]])['caso']->ejecutar($entrada), ReglaNegocioError::CONFLICTO, 'inactivo o cerrado');
esperarError(fn() => escenario(['anios' => []])['caso']->ejecutar($entrada), ReglaNegocioError::NO_ENCONTRADO, 'Año escolar no encontrado');

// Sección llena, sección de otro grado y sección inactiva.
esperarError(fn() => escenario(['ocupacion' => ['y1|s1' => 2]])['caso']->ejecutar($entrada), ReglaNegocioError::CONFLICTO, 'no tiene vacantes');
esperarError(fn() => escenario()['caso']->ejecutar([...$entrada, 'grade_id' => 'g2']), ReglaNegocioError::VALIDACION, 'no pertenece al grado');
esperarError(fn() => escenario(['secciones' => ['s1' => ['id' => 's1', 'grade_id' => 'g1', 'capacity' => 2, 'section_status' => 'Cerrado', 'grade_status' => 'Activo']]])['caso']->ejecutar($entrada), ReglaNegocioError::CONFLICTO, 'inactivo o cerrado');

// Fase inactiva y fecha fuera del año o de la fase.
esperarError(fn() => escenario(['fases' => ['f1' => ['id' => 'f1', 'status_name' => 'Inactivo', 'from_date' => '2027-03-01', 'to_date' => '2027-12-15']]])['caso']->ejecutar($entrada), ReglaNegocioError::VALIDACION, 'fase activa');
esperarError(fn() => escenario()['caso']->ejecutar([...$entrada, 'enrollment_date' => '2027-02-01']), ReglaNegocioError::VALIDACION, 'dentro del año escolar');

// Reingreso debe ser posterior a la última salida.
esperarError(fn() => escenario(['salidas' => ['e1|y1' => '2027-03-10']])['caso']->ejecutar($entrada), ReglaNegocioError::CONFLICTO, 'reingreso');

// Mes de asistencia cerrado.
esperarError(fn() => escenario(['cerrados' => ['y1|s1|2027-03-10']])['caso']->ejecutar($entrada), ReglaNegocioError::CONFLICTO, 'asistencia cerrado');

// Tipo de matrícula no válido y fecha no válida.
esperarError(fn() => escenario()['caso']->ejecutar([...$entrada, 'enrollment_type' => 'Otro']), ReglaNegocioError::VALIDACION, 'no válida');
esperarError(fn() => escenario()['caso']->ejecutar([...$entrada, 'enrollment_date' => '2027-02-30']), ReglaNegocioError::VALIDACION, 'Fecha no válida');

echo "UNIDAD OK · {$checks} comprobaciones unitarias de CrearMatricula\n";
