<?php
declare(strict_types=1);
namespace IE22627\Domain\Nomina;

use IE22627\Domain\Shared\ReglaNegocioError;

// Reglas de nóminas: versión confirmada, instantánea no vacía y envío de la versión consultada.
final class ReglasNomina
{
    public const TIPOS = ['Regular', 'Adicional'];

    // Regenerar exige confirmar la última versión existente.
    public static function exigirVersionConfirmada(int $ultima, mixed $esperada): void
    {
        if ($ultima > 0 && (int)($esperada ?? 0) !== $ultima) {
            throw ReglaNegocioError::conflicto('Ya existe una nómina. Revise el historial y confirme una nueva versión.');
        }
    }

    public static function exigirEstudiantes(array $estudiantes): void
    {
        if (!$estudiantes) {
            throw ReglaNegocioError::conflicto('La sección no tiene matrículas activas.');
        }
    }

    public static function exigirVersionEnviada(mixed $enviada, array $nomina): void
    {
        if ((int)($enviada ?? 0) !== (int)$nomina['version']) {
            throw ReglaNegocioError::conflicto('La versión no coincide con la nómina consultada.');
        }
    }

    public static function numero(int $anio, string $id): string
    {
        return 'N-' . $anio . '-' . strtoupper(substr($id, -10));
    }
}
