<?php
declare(strict_types=1);
namespace IE22627\Domain\Shared;

// Error de regla de negocio o de validación. No conoce HTTP: la capa Http traduce el tipo a un código.
final class ReglaNegocioError extends \RuntimeException
{
    public const VALIDACION = 'validacion';
    public const NO_ENCONTRADO = 'no_encontrado';
    public const CONFLICTO = 'conflicto';
    public const PROHIBIDO = 'prohibido';

    public function __construct(string $mensaje, public readonly string $tipo = self::VALIDACION)
    {
        parent::__construct($mensaje);
    }

    public static function noEncontrado(string $mensaje): self { return new self($mensaje, self::NO_ENCONTRADO); }
    public static function conflicto(string $mensaje): self { return new self($mensaje, self::CONFLICTO); }
    public static function prohibido(string $mensaje): self { return new self($mensaje, self::PROHIBIDO); }
}
