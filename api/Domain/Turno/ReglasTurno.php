<?php
declare(strict_types=1);
namespace IE22627\Domain\Turno;

use IE22627\Domain\Shared\ReglaNegocioError;

// Reglas de elección de turno: la matrícula nace con una sección provisional; al elegir turno
// se asigna una sección del mismo grado con ese turno y vacante. Solo antes del inicio de clases.
final class ReglasTurno
{
    public static function exigirAntesDeClases(string $hoy, string $inicioClases): void
    {
        if ($hoy >= $inicioClases) {
            throw ReglaNegocioError::conflicto('Las clases ya iniciaron (' . $inicioClases . '). Solicite el cambio de sección a Secretaría.');
        }
    }

    // Una reubicación manual registrada por Secretaría tiene prioridad sobre la elección de turno.
    public static function exigirSinCambiosManuales(bool $hayManuales): void
    {
        if ($hayManuales) {
            throw ReglaNegocioError::conflicto('La matrícula tiene cambios de sección registrados por Secretaría. Solicite allí el cambio de turno.');
        }
    }

    // Después de un cambio manual solo se confirma el turno de la sección vigente.
    public static function exigirTurnoDeSeccionVigente(?array $turnoSeccion, string $turnoId): void
    {
        if (!$turnoSeccion) {
            throw ReglaNegocioError::conflicto('La sección actual no tiene turno asignado. Administración debe asignarlo antes de inscribir cursos.');
        }
        if ($turnoSeccion['id'] !== $turnoId) {
            throw ReglaNegocioError::conflicto('Después de un cambio de sección registrado por Secretaría solo se confirma el turno de la sección actual. Para otro turno registre un nuevo cambio de sección.');
        }
    }

    // Elige la sección destino: la actual si ya tiene el turno; luego la sección provisional de la
    // matrícula si pertenece al turno y tiene vacante; si no, la primera con vacante por nombre.
    // $candidatas: secciones del grado con el turno, con 'id', 'section_name', 'available', estados.
    public static function seccionDestino(array $candidatas, string $seccionActual, ?string $provisional = null): array
    {
        $activas = array_values(array_filter($candidatas, fn($s) => $s['section_status'] === 'Activo' && $s['grade_status'] === 'Activo'));
        if (!$activas) {
            throw ReglaNegocioError::conflicto('No hay secciones activas de su grado en el turno elegido.');
        }
        foreach ($activas as $s) {
            if ($s['id'] === $seccionActual) {
                return $s;
            }
        }
        foreach ($activas as $s) {
            if ($s['id'] === $provisional && (int)$s['available'] > 0) {
                return $s;
            }
        }
        usort($activas, fn($a, $b) => [$a['section_name'], $a['id']] <=> [$b['section_name'], $b['id']]);
        foreach ($activas as $s) {
            if ((int)$s['available'] > 0) {
                return $s;
            }
        }
        throw ReglaNegocioError::conflicto('No hay vacantes en el turno elegido.');
    }
}
