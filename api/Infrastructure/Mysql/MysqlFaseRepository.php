<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\FaseRepository;

final class MysqlFaseRepository implements FaseRepository
{
    public function __construct(private readonly \PDO $db) {}

    public function bloquear(string $id): ?array
    {
        return one($this->db, 'SELECT * FROM phases WHERE id=? FOR UPDATE', [$id]) ?: null;
    }
}
