<?php
declare(strict_types=1);
namespace IE22627\Http;

// Controlador delgado del módulo Horarios.
final class HorarioController
{
    public static function guardar(\PDO $db, array $v, string $id = ''): array
    {
        return ErroresHttp::ejecutar(fn() => unidadDeTrabajoMysql($db)->ejecutar(fn() => componerProgramarBloqueHorario($db)->ejecutar($v, $id)));
    }
}
