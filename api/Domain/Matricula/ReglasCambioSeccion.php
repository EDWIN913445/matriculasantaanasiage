<?php
declare(strict_types=1);
namespace IE22627\Domain\Matricula;

use IE22627\Domain\Shared\ReglaNegocioError;

// Reglas del cambio de sección (historial protegido, RN02 y conservación de asistencia).
final class ReglasCambioSeccion
{
    public static function exigirActiva(array $matricula): void
    {
        if ($matricula['status'] !== 'Activo') {
            throw ReglaNegocioError::conflicto('La matrícula ya no está activa.');
        }
    }

    public static function exigirDistinta(string $actual, string $destino): void
    {
        if ($actual === $destino) {
            throw ReglaNegocioError::conflicto('Seleccione una sección distinta.');
        }
    }

    // La fecha debe estar dentro de la matrícula y ser posterior al último cambio.
    public static function exigirFecha(string $fecha, string $inicioMatricula, string $finAnio, ?string $ultimoCambio): void
    {
        if ($fecha < $inicioMatricula || $fecha > $finAnio || ($ultimoCambio !== null && $fecha <= $ultimoCambio)) {
            throw new ReglaNegocioError('La fecha debe ser posterior al último cambio y estar dentro de la matrícula.');
        }
    }

    public static function exigirSinMesCerrado(bool $cerrado): void
    {
        if ($cerrado) {
            throw ReglaNegocioError::conflicto('La fecha afecta un mes de asistencia cerrado. Use una fecha posterior.');
        }
    }

    public static function exigirSinAsistenciaPosterior(bool $hayRegistros): void
    {
        if ($hayRegistros) {
            throw ReglaNegocioError::conflicto('Hay asistencias desde la fecha indicada. Límpielas antes de cambiar la sección.');
        }
    }
}
