<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

interface UnidadDeTrabajo
{
    // Ejecuta la operación en una transacción atómica (commit o rollback completo).
    public function ejecutar(callable $operacion): mixed;
}
