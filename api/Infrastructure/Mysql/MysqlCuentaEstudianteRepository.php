<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\CuentaEstudianteRepository;

final class MysqlCuentaEstudianteRepository implements CuentaEstudianteRepository
{
    public function __construct(private readonly \PDO $db) {}

    public function estudianteDeUsuario(string $usuarioId): ?string
    {
        return one($this->db, 'SELECT student_id FROM student_accounts WHERE user_id=?', [$usuarioId])['student_id'] ?? null;
    }

    public function matriculaVigente(string $estudianteId): ?array
    {
        return one($this->db, "SELECT e.* FROM enrollments e JOIN school_years y ON y.id=e.year_id WHERE e.student_id=? ORDER BY e.status='Activo' DESC,y.status_name='Activo' DESC,y.year_number DESC,e.enrollment_date DESC,e.id DESC LIMIT 1", [$estudianteId]) ?: null;
    }

    public function resumenMatricula(string $matriculaId): ?array
    {
        return one($this->db, "SELECT e.id,e.number,e.student_id,e.year_id,e.grade_id,e.section_id,e.enrollment_date,e.status,s.code student_code,CONCAT(s.last_name,' ',s.first_name) student_name,g.grade_name,sec.section_name,y.year_number,y.start_date,y.end_date,y.status_name year_status,ys.classes_start_date FROM enrollments e JOIN students s ON s.id=e.student_id JOIN grades g ON g.id=e.grade_id JOIN sections sec ON sec.id=e.section_id JOIN school_years y ON y.id=e.year_id LEFT JOIN school_year_settings ys ON ys.year_id=y.id WHERE e.id=?", [$matriculaId]) ?: null;
    }
}