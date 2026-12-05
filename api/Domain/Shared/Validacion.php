<?php
declare(strict_types=1);
namespace IE22627\Domain\Shared;

// Validaciones elementales de valores del dominio. Mismos mensajes que la API anterior.
final class Validacion
{
    public static function requerido(array $v, string $clave, int $max = 180): string
    {
        $s = $v[$clave] ?? '';
        if (!is_string($s) || trim($s) === '' || mb_strlen($s) > $max) {
            throw new ReglaNegocioError("Revise el campo {$clave} (obligatorio, máximo {$max} caracteres).");
        }
        return trim($s);
    }

    public static function opcional(array $v, string $clave, int $max = 1000): string
    {
        $s = $v[$clave] ?? '';
        if (!is_string($s) || mb_strlen($s) > $max) {
            throw new ReglaNegocioError("Revise el campo {$clave}.");
        }
        return trim($s);
    }

    public static function opcion(string $valor, array $opciones): string
    {
        if (!in_array($valor, $opciones, true)) {
            throw new ReglaNegocioError('Estado u opción no válida.');
        }
        return $valor;
    }

    public static function fecha(string $s): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $s);
        if (!$d || $d->format('Y-m-d') !== $s) {
            throw new ReglaNegocioError('Fecha no válida.');
        }
        return $s;
    }

    // Hora HH:MM o HH:MM:00, normalizada a HH:MM:00.
    public static function hora(array $v, string $clave): string
    {
        $t = self::requerido($v, $clave, 8);
        if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::00)?$/D', $t)) {
            throw new ReglaNegocioError('Hora no válida. Use HH:MM.');
        }
        return substr($t, 0, 5) . ':00';
    }

    public static function rangoHorario(array $v): array
    {
        $inicio = self::hora($v, 'start_time');
        $fin = self::hora($v, 'end_time');
        if ($fin <= $inicio) {
            throw new ReglaNegocioError('La hora de fin debe ser posterior a la hora de inicio.');
        }
        return [$inicio, $fin];
    }
}
