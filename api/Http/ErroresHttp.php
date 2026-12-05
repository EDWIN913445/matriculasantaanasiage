<?php
declare(strict_types=1);
namespace IE22627\Http;

use IE22627\Domain\Shared\ReglaNegocioError;

// Traducción única de errores de dominio a los códigos HTTP que la API ya usaba.
final class ErroresHttp
{
    public static function traducir(ReglaNegocioError $e): \DomainError
    {
        $estado = match ($e->tipo) {
            ReglaNegocioError::NO_ENCONTRADO => 404,
            ReglaNegocioError::CONFLICTO => 409,
            ReglaNegocioError::PROHIBIDO => 403,
            default => 422,
        };
        return new \DomainError($e->getMessage(), $estado);
    }

    // Ejecuta una operación del caso de uso y convierte sus errores de dominio.
    public static function ejecutar(callable $operacion): mixed
    {
        try {
            return $operacion();
        } catch (ReglaNegocioError $e) {
            throw self::traducir($e);
        }
    }
}
