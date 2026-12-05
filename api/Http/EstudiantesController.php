<?php
declare(strict_types=1);
namespace IE22627\Http;

// Controlador delgado del módulo Estudiantes.
final class EstudiantesController
{
    public static function guardar(\PDO $db, array $v, ?string $id): array
    {
        return ErroresHttp::ejecutar(fn() => unidadDeTrabajoMysql($db)->ejecutar(fn() => componerGuardarEstudiante($db)->ejecutar($v, $id)));
    }
}
