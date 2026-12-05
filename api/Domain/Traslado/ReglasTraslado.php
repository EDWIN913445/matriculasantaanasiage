<?php
declare(strict_types=1);
namespace IE22627\Domain\Traslado;

use IE22627\Domain\Shared\ReglaNegocioError;

// Reglas de traslados de ingreso y salida.
final class ReglasTraslado
{
    public const DOCUMENTOS = ['DNI', 'Ficha única de matrícula', 'Certificado de estudios', 'Otro'];

    public static function exigirMatriculaActiva(array $matricula): void
    {
        if ($matricula['status'] !== 'Activo') {
            throw ReglaNegocioError::conflicto('La matrícula no está activa.');
        }
    }

    public static function exigirFechaDeSalida(string $fecha, string $inicioMatricula, string $finAnio): void
    {
        if ($fecha < $inicioMatricula || $fecha > $finAnio) {
            throw new ReglaNegocioError('Fecha fuera de la matrícula.');
        }
    }

    public static function exigirPosteriorAlCambio(string $fecha, ?string $ultimoCambio): void
    {
        if ($ultimoCambio !== null && $fecha < $ultimoCambio) {
            throw new ReglaNegocioError('El traslado no puede preceder al último cambio de sección.');
        }
    }

    public static function exigirIngresoPermitido(string $estadoEstudiante): void
    {
        if ($estadoEstudiante === 'Fallecido') {
            throw new ReglaNegocioError('No se admite traslado de ingreso para un estudiante fallecido.');
        }
    }

    public static function documentos(mixed $documentos): array
    {
        if (!is_array($documentos) || !count($documentos)) {
            throw new ReglaNegocioError('Seleccione los documentos presentados.');
        }
        $lista = [];
        foreach (array_unique($documentos) as $d) {
            if (!is_string($d) || !in_array($d, self::DOCUMENTOS, true)) {
                throw new ReglaNegocioError('Estado u opción no válida.');
            }
            $lista[] = $d;
        }
        return $lista;
    }
}
