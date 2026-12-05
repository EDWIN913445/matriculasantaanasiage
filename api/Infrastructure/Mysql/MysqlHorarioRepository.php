<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\HorarioRepository;

final class MysqlHorarioRepository implements HorarioRepository
{
    public function __construct(private readonly \PDO $db) {}

    public function bloquear(string $id): ?array
    {
        return one($this->db, 'SELECT * FROM schedule_blocks WHERE id=? FOR UPDATE', [$id]) ?: null;
    }

    public function eliminar(string $id): void
    {
        run($this->db, 'DELETE FROM schedule_blocks WHERE id=?', [$id]);
    }

    public function docenteActivo(string $docenteId): bool
    {
        return (bool)one($this->db, "SELECT id FROM staff WHERE id=? AND role_name='Docente' AND status_name='Activo'", [$docenteId]);
    }

    public function areaDeSeccion(string $seccionId, string $area): bool
    {
        return (bool)one($this->db, 'SELECT id FROM courses WHERE section_id=? AND course_name=? UNION SELECT a.id FROM assignments a JOIN assignment_areas aa ON aa.assignment_id=a.id JOIN sections s ON s.grade_name=a.grade_name AND s.section_name=a.section_name WHERE s.id=? AND aa.area_name=?', [$seccionId, $area, $seccionId, $area]);
    }

    public function turnoDeSeccion(string $anioId, string $seccionId): ?array
    {
        return one($this->db, 'SELECT t.* FROM section_shifts s JOIN school_shifts t ON t.id=s.shift_id WHERE s.year_id=? AND s.section_id=?', [$anioId, $seccionId]) ?: null;
    }

    public function planSemanal(string $anioId): ?array
    {
        if (!one($this->db, 'SELECT year_id FROM school_week_config WHERE year_id=?', [$anioId])) {
            return null;
        }
        return yearPlan($this->db, $anioId);
    }

    public function existeCruce(string $anioId, int $dia, string $excluirId, string $inicio, string $fin, string $docenteId, string $seccionId): bool
    {
        return (bool)one($this->db, 'SELECT id FROM schedule_blocks WHERE year_id=? AND weekday=? AND id<>? AND start_time<? AND end_time>? AND (staff_id=? OR section_id=?)', [$anioId, $dia, $excluirId, $fin, $inicio, $docenteId, $seccionId]);
    }

    public function guardar(?string $id, array $b): array
    {
        $valores = [$b['year_id'], $b['staff_id'], $b['section_id'], $b['area_name'], $b['course_id'] ?? null, $b['weekday'], $b['start_time'], $b['end_time']];
        if ($id) {
            run($this->db, 'UPDATE schedule_blocks SET year_id=?,staff_id=?,section_id=?,area_name=?,course_id=?,weekday=?,start_time=?,end_time=? WHERE id=?', [...$valores, $id]);
        } else {
            $id = uid('block');
            run($this->db, 'INSERT INTO schedule_blocks(year_id,staff_id,section_id,area_name,course_id,weekday,start_time,end_time,id) VALUES(?,?,?,?,?,?,?,?,?)', [...$valores, $id]);
        }
        return one($this->db, 'SELECT * FROM schedule_blocks WHERE id=?', [$id]);
    }

    public function curso(string $cursoId): ?array
    {
        return one($this->db, 'SELECT * FROM courses WHERE id=? FOR UPDATE', [$cursoId]) ?: null;
    }

    public function cursoPorNombre(string $seccionId, string $nombre): ?array
    {
        $candidates = rows($this->db, "SELECT * FROM courses WHERE section_id=? AND course_name=? AND status='Activo' FOR UPDATE", [$seccionId, $nombre]);
        return count($candidates) === 1 ? $candidates[0] : null;
    }

    public function minutosProgramados(string $anioId, string $cursoId, string $excluirId): int
    {
        return (int)(one($this->db, 'SELECT COALESCE(SUM(TIME_TO_SEC(TIMEDIFF(end_time,start_time))),0) DIV 60 m FROM schedule_blocks WHERE year_id=? AND course_id=? AND id<>?', [$anioId, $cursoId, $excluirId])['m'] ?? 0);
    }

    public function minutosPorHoraPedagogica(string $anioId): int
    {
        // Valor configurado en el plan semanal; 45 es el valor por defecto del esquema existente.
        return (int)(one($this->db, 'SELECT pedagogical_minutes FROM school_week_config WHERE year_id=?', [$anioId])['pedagogical_minutes'] ?? 45);
    }

    public function existeCruceDeAmbiente(string $anioId, int $dia, string $excluirId, string $inicio, string $fin, string $seccionId): bool
    {
        return (bool)one($this->db, 'SELECT b.id FROM schedule_blocks b JOIN section_rooms mine ON mine.section_id=? JOIN section_rooms other ON other.section_id=b.section_id AND other.room_id=mine.room_id WHERE b.year_id=? AND b.weekday=? AND b.id<>? AND b.section_id<>? AND b.start_time<? AND b.end_time>? LIMIT 1', [$seccionId, $anioId, $dia, $excluirId, $seccionId, $fin, $inicio]);
    }
}
