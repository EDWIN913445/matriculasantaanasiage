<?php
declare(strict_types=1);
namespace IE22627\Http;

// Controlador delgado del módulo Asistencia.
final class AsistenciaController
{
    public static function guardar(\PDO $db, array $v, bool $cerrar = false): array
    {
        return ErroresHttp::ejecutar(fn() => unidadDeTrabajoMysql($db)->ejecutar(fn() => componerGuardarAsistencia($db)->ejecutar($v, $cerrar)));
    }
}
