<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\TurnoRepository;

final class MysqlTurnoRepository implements TurnoRepository
{
    public function __construct(private readonly \PDO $db) {}

    public function turnosDelGrado(string $anioId, string $gradoId): array
    {
        return rows($this->db, "SELECT DISTINCT t.id,t.name,t.start_time,t.end_time FROM school_shifts t JOIN section_shifts ss ON ss.shift_id=t.id AND ss.year_id=t.year_id JOIN sections s ON s.id=ss.section_id WHERE t.year_id=? AND s.grade_id=? AND t.status='Activo' ORDER BY t.start_time,t.name", [$anioId, $gradoId]);
    }

    public function turnoDeSeccion(string $anioId, string $seccionId): ?array
    {
        return one($this->db, 'SELECT t.id,t.name,t.start_time,t.end_time FROM section_shifts s JOIN school_shifts t ON t.id=s.shift_id WHERE s.year_id=? AND s.section_id=?', [$anioId, $seccionId]) ?: null;
    }

    public function seccionesDelGradoEnTurno(string $anioId, string $gradoId, string $turnoId): array
    {
        $secciones = rows($this->db, "SELECT s.*,COALESCE(st.status_name,'Activo') section_status,COALESCE(gs.status_name,'Activo') grade_status FROM sections s JOIN section_shifts ss ON ss.section_id=s.id AND ss.year_id=? AND ss.shift_id=? LEFT JOIN section_settings st ON st.section_id=s.id LEFT JOIN grade_settings gs ON gs.grade_id=s.grade_id WHERE s.grade_id=? ORDER BY s.section_name,s.id FOR UPDATE", [$anioId, $turnoId, $gradoId]);
        foreach ($secciones as &$s) {
            $n = (int)one($this->db, "SELECT COUNT(*) n FROM enrollments WHERE year_id=? AND section_id=? AND status='Activo'", [$anioId, $s['id']])['n'];
            $s['available'] = max(0, (int)$s['capacity'] - $n);
        }
        unset($s);
        return $secciones;
    }

    public function cambioPorTurno(string $matriculaId): ?array
    {
        return one($this->db, "SELECT * FROM section_changes WHERE enrollment_id=? AND origin='Turno' ORDER BY date,id LIMIT 1 FOR UPDATE", [$matriculaId]) ?: null;
    }

    public function hayCambiosManuales(string $matriculaId): bool
    {
        return (bool)one($this->db, "SELECT id FROM section_changes WHERE enrollment_id=? AND origin='Manual' LIMIT 1", [$matriculaId]);
    }

    public function guardarCambioPorTurno(?string $cambioId, array $c): void
    {
        if ($cambioId) {
            run($this->db, 'UPDATE section_changes SET new_section_id=?,resolution=?,observations=? WHERE id=?', [$c['new_section_id'], $c['resolution'], $c['observations'], $cambioId]);
            return;
        }
        run($this->db, "INSERT INTO section_changes(id,enrollment_id,previous_section_id,new_section_id,date,resolution,observations,origin) VALUES(?,?,?,?,?,?,?,'Turno')", [uid('chg'), $c['enrollment_id'], $c['previous_section_id'], $c['new_section_id'], $c['date'], $c['resolution'], $c['observations']]);
    }

    public function confirmarEleccion(string $matriculaId, string $seccionId, string $turnoId, ?string $actorId): void
    {
        run($this->db, 'INSERT INTO enrollment_shift_choices(enrollment_id,section_id,shift_id,actor_id) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE section_id=VALUES(section_id),shift_id=VALUES(shift_id),actor_id=VALUES(actor_id),chosen_at=CURRENT_TIMESTAMP', [$matriculaId,$seccionId,$turnoId,$actorId]);
    }

    public function eleccionConfirmada(string $matriculaId, string $seccionId, string $turnoId): bool
    {
        return (bool)one($this->db, 'SELECT enrollment_id FROM enrollment_shift_choices WHERE enrollment_id=? AND section_id=? AND shift_id=?', [$matriculaId,$seccionId,$turnoId]);
    }

    public function eliminarEleccion(string $matriculaId): void
    {
        run($this->db, 'DELETE FROM enrollment_shift_choices WHERE enrollment_id=?', [$matriculaId]);
    }

    public function eliminarCambio(string $cambioId): void
    {
        run($this->db, "DELETE FROM section_changes WHERE id=? AND origin='Turno'", [$cambioId]);
    }
}