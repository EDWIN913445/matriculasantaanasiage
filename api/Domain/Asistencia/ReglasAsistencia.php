<?php
declare(strict_types=1);
namespace IE22627\Domain\Asistencia;

use IE22627\Domain\Shared\ReglaNegocioError;
use IE22627\Domain\Shared\Validacion;

// Reglas de asistencia mensual: intervalos por matrícula, estados editables, versión y cierre.
final class ReglasAsistencia
{
    public const ESTADOS_EDITABLES = ['A', 'F', 'T', 'FJ', 'TJ'];
    private const ESTADO_SALIDA = ['Trasladado' => 'TR', 'Retirado' => 'RE', 'Fallecido' => 'FA'];

    // Combina los intervalos de matrícula de cada estudiante y bloquea los días que no corresponden
    // a la sección (SM), los posteriores a una salida (TR/RE/FA) y los no lectivos (NA).
    public static function estudiantesDeHoja(array $matriculas, array $dias, string $seccionId): array
    {
        $agrupadas = [];
        foreach ($matriculas as $e) {
            $agrupadas[$e['student_id']][] = $e;
        }
        $estudiantes = [];
        foreach ($agrupadas as $sid => $intervalos) {
            // Ordenar aquí hace la combinación independiente del orden de lectura.
            usort($intervalos, fn($a, $b) => [$a['enrollment_date'], $a['id']] <=> [$b['enrollment_date'], $b['id']]);
            $bloqueados = [];
            $tieneDia = false;
            foreach ($dias as $dia) {
                $fecha = $dia['date'];
                $elegida = null;
                foreach ($intervalos as $e) {
                    if ($e['enrollment_date'] <= $fecha) {
                        $elegida = $e;
                    }
                }
                if (!$elegida) {
                    $bloqueados[$fecha] = 'SM';
                    continue;
                }
                $seccionActual = $elegida['changes'][0]['previous_section_id'] ?? $elegida['section_id'];
                foreach ($elegida['changes'] as $c) {
                    if ($c['date'] <= $fecha) {
                        $seccionActual = $c['new_section_id'];
                    }
                }
                if ($seccionActual !== $seccionId) {
                    $bloqueados[$fecha] = 'SM';
                    continue;
                }
                $tieneDia = true;
                $estado = 'Activo';
                foreach ($elegida['history'] as $h) {
                    if ($h['effective_date'] <= $fecha) {
                        $estado = $h['new_status'];
                    }
                }
                if ($estado !== 'Activo') {
                    $bloqueados[$fecha] = self::ESTADO_SALIDA[$estado];
                } elseif ($dia['blocked']) {
                    $bloqueados[$fecha] = 'NA';
                }
            }
            if ($tieneDia) {
                $estudiantes[$sid] = ['id' => $sid, 'code' => $intervalos[0]['code'], 'name' => $intervalos[0]['student_name'], 'locked' => $bloqueados];
            }
        }
        return $estudiantes;
    }

    // Estado del mes según celdas esperadas y registradas.
    public static function estadoDelMes(bool $cerrado, int $registradas, int $esperadas): string
    {
        if ($cerrado) {
            return 'Cerrado';
        }
        if ($registradas === 0) {
            return 'Sin datos';
        }
        return $registradas < $esperadas ? 'Registro parcial' : 'Pendiente de cierre';
    }

    public static function exigirMesAbierto(?array $mes): void
    {
        if ($mes && $mes['closed_at']) {
            throw ReglaNegocioError::conflicto('El mes está cerrado y es de solo lectura.');
        }
    }

    // Control de concurrencia optimista por versión del mes.
    public static function exigirVersion(mixed $enviada, ?array $mes): void
    {
        if ((int)($enviada ?? 0) !== (int)($mes['version'] ?? 0)) {
            throw ReglaNegocioError::conflicto('La asistencia cambió en otra sesión. Recargue antes de guardar.');
        }
    }

    public static function cambios(mixed $cambios): array
    {
        if (!is_array($cambios) || count($cambios) > 10000) {
            throw new ReglaNegocioError('Cambios de asistencia no válidos.');
        }
        return $cambios;
    }

    // Valida una celda contra la hoja: pertenencia, día bloqueado y estado editable.
    // Devuelve [estudianteId, fecha, estado|null].
    public static function celda(mixed $c, array $estudiantesPorId, array $fechas): array
    {
        if (!is_array($c)) {
            throw new ReglaNegocioError('Celda no válida.');
        }
        $sid = Validacion::requerido($c, 'student_id', 64);
        $fecha = Validacion::fecha(Validacion::requerido($c, 'date'));
        if (!isset($estudiantesPorId[$sid]) || !in_array($fecha, $fechas, true)) {
            throw new ReglaNegocioError('La celda no pertenece a esta asistencia.');
        }
        if (isset($estudiantesPorId[$sid]['locked'][$fecha])) {
            throw ReglaNegocioError::conflicto('No se pueden modificar días no lectivos o estados especiales.');
        }
        $estado = $c['state'] ?? null;
        if ($estado !== null) {
            Validacion::opcion($estado, self::ESTADOS_EDITABLES);
        }
        return [$sid, $fecha, $estado];
    }

    public static function exigirMismaSeccion(?string $mesExistente, string $mesActual): void
    {
        if ($mesExistente !== null && $mesExistente !== $mesActual) {
            throw ReglaNegocioError::conflicto('Ya existe asistencia en otra sección para ese día.');
        }
    }

    public static function exigirCompletoParaCerrar(int $registradas, int $esperadas): void
    {
        if (!$esperadas || $registradas !== $esperadas) {
            throw ReglaNegocioError::conflicto('Complete todos los días lectivos antes de cerrar el mes.');
        }
    }
}
