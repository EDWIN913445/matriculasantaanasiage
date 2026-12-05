<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\SeccionRepository;

final class MysqlSeccionRepository implements SeccionRepository
{
    public function __construct(private readonly \PDO $db) {}

    public function bloquearConCupo(string $anioId, string $seccionId): ?array
    {
        $s = one($this->db, "SELECT s.*,COALESCE(ss.status_name,'Activo') section_status,COALESCE(gs.status_name,'Activo') grade_status FROM sections s LEFT JOIN section_settings ss ON ss.section_id=s.id LEFT JOIN grade_settings gs ON gs.grade_id=s.grade_id WHERE s.id=? FOR UPDATE", [$seccionId]);
        if (!$s) {
            return null;
        }
        $n = (int)one($this->db, "SELECT COUNT(*) n FROM enrollments WHERE year_id=? AND section_id=? AND status='Activo'", [$anioId, $seccionId])['n'];
        $s['available'] = max(0, (int)$s['capacity'] - $n);
        return $s;
    }
}
