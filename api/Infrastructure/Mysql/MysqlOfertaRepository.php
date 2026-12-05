<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\OfertaRepository;

final class MysqlOfertaRepository implements OfertaRepository
{
    public function __construct(private readonly \PDO $db) {}

    public function cursosConBloques(string $anioId, string $seccionId): array
    {
        $cursos = rows($this->db, 'SELECT id,course_name,code,hours,status FROM courses WHERE section_id=? ORDER BY sort_order,course_name,id', [$seccionId]);
        $bloques = rows($this->db, "SELECT b.id,b.course_id,b.weekday,b.start_time,b.end_time,CONCAT(t.last_name,' ',t.first_name) staff_name,t.status_name staff_status FROM schedule_blocks b JOIN staff t ON t.id=b.staff_id WHERE b.year_id=? AND b.section_id=? AND b.course_id IS NOT NULL ORDER BY b.weekday,b.start_time,b.id", [$anioId, $seccionId]);
        $porCurso = [];
        foreach ($bloques as $b) {
            $porCurso[$b['course_id']][] = $b;
        }
        $minutes = (int)(one($this->db, 'SELECT pedagogical_minutes FROM school_week_config WHERE year_id=?', [$anioId])['pedagogical_minutes'] ?? 45);
        foreach ($cursos as &$c) {
            $c['pedagogical_minutes'] = $minutes;
            $c['blocks'] = $porCurso[$c['id']] ?? [];
        }
        unset($c);
        return $cursos;
    }
}