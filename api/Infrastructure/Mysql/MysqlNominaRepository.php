<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\NominaRepository;

final class MysqlNominaRepository implements NominaRepository
{
    public function __construct(private readonly \PDO $db) {}

    public function ultimaVersion(string $anioId, string $seccionId, string $tipo): int
    {
        return (int)(one($this->db, 'SELECT MAX(version) version FROM payrolls WHERE year_id=? AND section_id=? AND type=?', [$anioId, $seccionId, $tipo])['version'] ?? 0);
    }

    public function matriculasActivasDeSeccion(string $anioId, string $seccionId): array
    {
        return rows($this->db, "SELECT e.id,e.student_id,s.code,CONCAT(s.last_name,' ',s.first_name) name FROM enrollments e JOIN students s ON s.id=e.student_id WHERE e.year_id=? AND e.section_id=? AND e.status='Activo' ORDER BY s.last_name", [$anioId, $seccionId]);
    }

    public function insertar(array $n, array $estudiantes): string
    {
        run($this->db, 'INSERT INTO payrolls(id,number,year_id,grade_id,section_id,type,version,responsible,resolution,date) VALUES(?,?,?,?,?,?,?,?,?,?)', [$n['id'], $n['number'], $n['year_id'], $n['grade_id'], $n['section_id'], $n['type'], $n['version'], $n['responsible'], $n['resolution'], $n['date']]);
        foreach ($estudiantes as $s) {
            run($this->db, 'INSERT INTO payroll_students(payroll_id,enrollment_id,student_id,student_code,student_name) VALUES(?,?,?,?,?)', [$n['id'], $s['id'], $s['student_id'], $s['code'], $s['name']]);
        }
        return $n['id'];
    }

    public function bloquear(string $id): ?array
    {
        return one($this->db, 'SELECT * FROM payrolls WHERE id=? FOR UPDATE', [$id]) ?: null;
    }

    public function registrarEnvio(string $id, string $usuarioId): void
    {
        // La clave primaria garantiza la idempotencia incluso entre sesiones concurrentes.
        run($this->db, 'INSERT INTO payroll_deliveries(payroll_id,sent_by) VALUES(?,?) ON DUPLICATE KEY UPDATE payroll_id=VALUES(payroll_id)', [$id, $usuarioId]);
        run($this->db, "UPDATE payrolls SET status='Enviada' WHERE id=?", [$id]);
    }

    public function detalle(string $id): array
    {
        return payrollDetail($this->db, $id);
    }
}
