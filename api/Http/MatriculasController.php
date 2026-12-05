<?php
declare(strict_types=1);
namespace IE22627\Http;

use IE22627\Domain\Shared\ReglaNegocioError;

// Controlador delgado: valida la petición y delega en el caso de uso dentro de una transacción.
final class MatriculasController
{
    public static function crear(\PDO $db, array $v): array
    {
        return ErroresHttp::ejecutar(fn() => unidadDeTrabajoMysql($db)->ejecutar(fn() => componerCrearMatricula($db)->ejecutar($v)));
    }

    public static function cambiarSeccion(\PDO $db, array $v): array
    {
        return ErroresHttp::ejecutar(fn() => unidadDeTrabajoMysql($db)->ejecutar(fn() => componerCambiarSeccion($db)->ejecutar($v)));
    }

    public static function registrarTraslado(\PDO $db, array $v): array
    {
        return ErroresHttp::ejecutar(fn() => unidadDeTrabajoMysql($db)->ejecutar(fn() => componerRegistrarTraslado($db)->ejecutar($v)));
    }

    // Compatibilidad con el nombre usado por la versión anterior.
    public static function aErrorHttp(ReglaNegocioError $e): \DomainError
    {
        return ErroresHttp::traducir($e);
    }
}
