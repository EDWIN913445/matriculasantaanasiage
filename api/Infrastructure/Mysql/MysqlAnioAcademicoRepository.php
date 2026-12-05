<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\AnioAcademicoRepository;

final class MysqlAnioAcademicoRepository implements AnioAcademicoRepository
{
    public function __construct(private readonly \PDO $db) {}

    public function bloquear(string $id): ?array
    {
        return one($this->db, 'SELECT y.*,ys.classes_start_date FROM school_years y LEFT JOIN school_year_settings ys ON ys.year_id=y.id WHERE y.id=? FOR UPDATE', [$id]) ?: null;
    }

    public function buscar(string $id): ?array
    {
        return one($this->db, 'SELECT y.*,ys.classes_start_date FROM school_years y LEFT JOIN school_year_settings ys ON ys.year_id=y.id WHERE y.id=?', [$id]) ?: null;
    }

    public function guardarInicioDeClases(string $id, ?string $fecha): void
    {
        run($this->db, 'INSERT INTO school_year_settings(year_id,classes_start_date) VALUES(?,?) ON DUPLICATE KEY UPDATE classes_start_date=VALUES(classes_start_date)', [$id, $fecha]);
    }
}