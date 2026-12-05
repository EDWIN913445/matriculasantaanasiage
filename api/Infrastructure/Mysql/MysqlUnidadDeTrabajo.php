<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\UnidadDeTrabajo;

final class MysqlUnidadDeTrabajo implements UnidadDeTrabajo
{
    public function __construct(private readonly \PDO $db) {}

    public function ejecutar(callable $operacion): mixed
    {
        return transaction($this->db, $operacion);
    }
}
