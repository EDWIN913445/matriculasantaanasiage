<?php
declare(strict_types=1);
namespace IE22627\Domain\Shared;

// Reglas comunes sobre el año académico (RN01: año abierto).
final class Anio
{
    // Exige que el año exista y, si se indica, que esté abierto (Activo).
    public static function exigir(?array $anio, bool $abierto = true): array
    {
        if ($anio === null) {
            throw ReglaNegocioError::noEncontrado('Año escolar no encontrado.');
        }
        if ($abierto && $anio['status_name'] !== 'Activo') {
            throw ReglaNegocioError::conflicto('El año escolar está inactivo o cerrado.');
        }
        return $anio;
    }

    // Fecha de inicio de clases: la configurada o, en su defecto, el inicio del año.
    public static function inicioDeClases(array $anio): string
    {
        $inicio = $anio['classes_start_date'] ?? null;
        return is_string($inicio) && $inicio !== '' ? $inicio : (string)$anio['start_date'];
    }
}
