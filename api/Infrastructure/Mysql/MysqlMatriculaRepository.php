<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\MatriculaRepository;

// Adaptador PDO/MySQL. La restricción uq_active_enrollment (UNIQUE sobre active_student, year_id)
// garantiza una sola matrícula ACTIVA por estudiante y año aun ante solicitudes concurrentes.
final class MysqlMatriculaRepository implements MatriculaRepository
{
    public function __construct(private readonly \PDO $db) {}

    public function buscarActivaPorEstudianteYAnio(string $estudianteId, string $anioId): ?array
    {
        return one($this->db, "SELECT * FROM enrollments WHERE student_id=? AND year_id=? AND status='Activo'", [$estudianteId, $anioId]) ?: null;
    }

    public function ultimaFechaDeSalida(string $estudianteId, string $anioId): ?string
    {
        $fila = one($this->db, "SELECT MAX(h.effective_date) date FROM enrollment_status_history h JOIN enrollments e ON e.id=h.enrollment_id WHERE e.student_id=? AND e.year_id=? AND h.new_status<>'Activo'", [$estudianteId, $anioId]);
        return $fila['date'] ?? null;
    }

    public function insertar(array $m, string $motivoHistorial): array
    {
        $id = uid('enr');
        $numero = 'M-'.$m['year_number'].'-'.strtoupper(substr($id, -12));
        run($this->db, 'INSERT INTO enrollments(id,number,student_id,year_id,grade_id,section_id,phase_id,guardian_id,enrollment_date,enrollment_type,observations,exemptions) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)', [$id, $numero, $m['student_id'], $m['year_id'], $m['grade_id'], $m['section_id'], $m['phase_id'], $m['guardian_id'], $m['enrollment_date'], $m['enrollment_type'], $m['observations'], $m['exemptions']]);
        enrollmentHistory($this->db, $id, null, 'Activo', $motivoHistorial, $m['enrollment_date']);
        return one($this->db, 'SELECT * FROM enrollments WHERE id=?', [$id]);
    }

    public function buscar(string $id): ?array
    {
        return one($this->db, 'SELECT * FROM enrollments WHERE id=?', [$id]) ?: null;
    }

    public function bloquear(string $id): ?array
    {
        return one($this->db, 'SELECT * FROM enrollments WHERE id=? FOR UPDATE', [$id]) ?: null;
    }

    public function buscarDeEstudiante(string $id, string $estudianteId): ?array
    {
        return one($this->db, 'SELECT * FROM enrollments WHERE id=? AND student_id=?', [$id, $estudianteId]) ?: null;
    }

    public function activasDelEstudiante(string $estudianteId, ?string $anioId = null): array
    {
        return rows($this->db, "SELECT * FROM enrollments WHERE student_id=? AND status='Activo'".($anioId ? ' AND year_id=?' : ''), $anioId ? [$estudianteId, $anioId] : [$estudianteId]);
    }

    public function aniosConMatriculaActiva(string $estudianteId): array
    {
        return array_column(rows($this->db, "SELECT DISTINCT year_id FROM enrollments WHERE student_id=? AND status='Activo' ORDER BY year_id", [$estudianteId]), 'year_id');
    }

    public function ultimoEstadoEnAnio(string $estudianteId, string $anioId): ?string
    {
        return one($this->db, 'SELECT status FROM enrollments WHERE student_id=? AND year_id=? ORDER BY enrollment_date DESC,id DESC LIMIT 1', [$estudianteId, $anioId])['status'] ?? null;
    }

    public function tieneMatriculaActiva(string $estudianteId): bool
    {
        return (bool)one($this->db, "SELECT id FROM enrollments WHERE student_id=? AND status='Activo'", [$estudianteId]);
    }

    public function tieneMatriculas(string $estudianteId): bool
    {
        return (bool)one($this->db, 'SELECT id FROM enrollments WHERE student_id=? LIMIT 1', [$estudianteId]);
    }

    public function cambiarEstado(string $id, string $anterior, string $nuevo, string $motivo, string $fecha): void
    {
        run($this->db, 'UPDATE enrollments SET status=? WHERE id=?', [$nuevo, $id]);
        enrollmentHistory($this->db, $id, $anterior, $nuevo, $motivo, $fecha);
    }

    public function registrarHistorial(string $id, ?string $anterior, string $nuevo, string $motivo, string $fecha): void
    {
        enrollmentHistory($this->db, $id, $anterior, $nuevo, $motivo, $fecha);
    }

    public function ultimaFechaDeCambio(string $matriculaId): ?string
    {
        return one($this->db, 'SELECT MAX(date) date FROM section_changes WHERE enrollment_id=?', [$matriculaId])['date'] ?? null;
    }

    public function registrarCambioDeSeccion(array $c): string
    {
        $id = uid('chg');
        run($this->db, 'INSERT INTO section_changes(id,enrollment_id,previous_section_id,new_section_id,date,resolution,observations) VALUES(?,?,?,?,?,?,?)', [$id, $c['enrollment_id'], $c['previous_section_id'], $c['new_section_id'], $c['date'], $c['resolution'], $c['observations']]);
        return $id;
    }

    public function actualizarSeccion(string $matriculaId, string $seccionId): void
    {
        run($this->db, 'UPDATE enrollments SET section_id=? WHERE id=?', [$seccionId, $matriculaId]);
    }
}
