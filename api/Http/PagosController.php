<?php
declare(strict_types=1);
namespace IE22627\Http;

// Controlador delgado de pagos de matrícula (Fase 3).
final class PagosController
{
    // Secretaría registra el método y el código de operación informados por el apoderado.
    public static function registrar(\PDO $db, array $v): array
    {
        return ErroresHttp::ejecutar(fn() => unidadDeTrabajoMysql($db)->ejecutar(fn() => componerRegistrarPago($db)->ejecutar($v)));
    }

    public static function confirmar(\PDO $db, array $v, string $actorId): array
    {
        return ErroresHttp::ejecutar(fn() => unidadDeTrabajoMysql($db)->ejecutar(fn() => componerConfirmarPago($db)->ejecutar($v, $actorId)));
    }

    public static function configurar(\PDO $db, array $v, string $actorId): array
    {
        return ErroresHttp::ejecutar(fn() => unidadDeTrabajoMysql($db)->ejecutar(fn() => componerConfigurarPagos($db)->ejecutar($v, $actorId)));
    }

    public static function configuracion(\PDO $db, string $anioId): array
    {
        $configuracion = componerRepositorioPagos($db)->configuracion($anioId);
        if ($configuracion !== null) {
            return $configuracion;
        }

        $anio = componerRepositorioAnioAcademico($db)->buscar($anioId);
        return [
            'year_id' => $anioId,
            'amount' => null,
            'qr_image' => null,
            'account_label' => '',
            'instructions' => '',
            'classes_start_date' => $anio['classes_start_date'] ?? null,
        ];
    }
}
