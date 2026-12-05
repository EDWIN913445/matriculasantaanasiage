<?php
declare(strict_types=1);
namespace IE22627\Domain\Matricula;

use IE22627\Domain\Shared\ReglaNegocioError;

// Reglas de sección y cupo compartidas por matrícula, cambio de sección, elección de turno y nómina.
final class ReglasSeccion
{
    // La sección debe existir, pertenecer al grado (si se indica) y estar activa junto con su grado.
    public static function exigirCompatible(?array $seccion, ?string $gradoId = null): array
    {
        if ($seccion === null) {
            throw ReglaNegocioError::noEncontrado('Sección no encontrada.');
        }
        if ($gradoId !== null && $seccion['grade_id'] !== $gradoId) {
            throw new ReglaNegocioError('La sección no pertenece al grado seleccionado.');
        }
        if ($seccion['section_status'] !== 'Activo' || $seccion['grade_status'] !== 'Activo') {
            throw ReglaNegocioError::conflicto('El grado o la sección está inactivo o cerrado.');
        }
        return $seccion;
    }

    public static function exigirCupo(array $seccion): void
    {
        if ((int)$seccion['available'] < 1) {
            throw ReglaNegocioError::conflicto('La sección no tiene vacantes.');
        }
    }
}
