<?php
declare(strict_types=1);
namespace IE22627\Application;

use IE22627\Domain\Shared\Validacion;

// Validación de entrada de los casos de uso. Delega en las validaciones del dominio
// para que dominio y aplicación compartan exactamente los mismos mensajes.
final class Entrada
{
    public static function requerido(array $v, string $clave, int $max = 180): string { return Validacion::requerido($v, $clave, $max); }
    public static function opcional(array $v, string $clave, int $max = 1000): string { return Validacion::opcional($v, $clave, $max); }
    public static function opcion(string $valor, array $opciones): string { return Validacion::opcion($valor, $opciones); }
    public static function fecha(string $s): string { return Validacion::fecha($s); }
    public static function rangoHorario(array $v): array { return Validacion::rangoHorario($v); }
}
