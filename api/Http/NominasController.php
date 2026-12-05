<?php
declare(strict_types=1);
namespace IE22627\Http;

// Controlador delgado del módulo Nóminas.
final class NominasController
{
    public static function generar(\PDO $db, array $v): array
    {
        return ErroresHttp::ejecutar(fn() => unidadDeTrabajoMysql($db)->ejecutar(fn() => componerGenerarNomina($db)->ejecutar($v)));
    }

    public static function enviar(\PDO $db, array $v, string $actorId): array
    {
        return ErroresHttp::ejecutar(fn() => unidadDeTrabajoMysql($db)->ejecutar(fn() => componerEnviarNomina($db)->ejecutar($v, $actorId)));
    }
}
