<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\AsistenciaRepository;

final class MysqlAsistenciaRepository implements AsistenciaRepository
{
    public function __construct(private readonly \PDO $db) {}

    public function fechaEnMesCerrado(string $anioId, string $seccionId, string $fecha): bool
    {
        return (bool)one($this->db, 'SELECT m.id FROM attendance_months m JOIN school_years y ON y.id=m.year_id WHERE m.year_id=? AND m.section_id=? AND m.closed_at IS NOT NULL AND '.attendanceMonthEndSql().'>=? LIMIT 1', [$anioId, $seccionId, $fecha]);
    }

    public function hayRegistrosDesde(string $estudianteId, string $anioId, string $fecha): bool
    {
        return (bool)one($this->db, 'SELECT ar.id FROM attendance_records ar JOIN attendance_months am ON am.id=ar.month_id WHERE ar.student_id=? AND am.year_id=? AND ar.date>=? LIMIT 1', [$estudianteId, $anioId, $fecha]);
    }

    // El modelo de lectura de la hoja (consultas de calendario e intervalos) se conserva en attendance.php.
    public function hoja(array $consulta): array
    {
        return attendanceSheet($this->db, $consulta);
    }

    public function crearMes(string $anioId, string $seccionId, int $mes): string
    {
        $id = uid('am');
        run($this->db, 'INSERT INTO attendance_months(id,year_id,section_id,month) VALUES(?,?,?,?)', [$id, $anioId, $seccionId, $mes]);
        return $id;
    }

    public function mesDeRegistro(string $estudianteId, string $fecha): ?string
    {
        return one($this->db, 'SELECT month_id FROM attendance_records WHERE student_id=? AND date=?', [$estudianteId, $fecha])['month_id'] ?? null;
    }

    public function guardarRegistro(string $mesId, string $estudianteId, string $fecha, string $estado): void
    {
        run($this->db, 'INSERT INTO attendance_records(id,month_id,student_id,date,state) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE state=VALUES(state)', [uid('ar'), $mesId, $estudianteId, $fecha, $estado]);
    }

    public function mesesDeRegistros(array $estudianteIds, string $desde, string $hasta): array
    {
        if (!$estudianteIds) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($estudianteIds), '?'));
        $mapa = [];
        foreach (rows($this->db, "SELECT student_id,date,month_id FROM attendance_records WHERE student_id IN ($marcas) AND date BETWEEN ? AND ?", [...array_values($estudianteIds), $desde, $hasta]) as $r) {
            $mapa[$r['student_id'] . '|' . $r['date']] = $r['month_id'];
        }
        return $mapa;
    }

    public function guardarRegistros(string $mesId, array $filas): void
    {
        foreach (array_chunk($filas, 400) as $lote) {
            $args = [];
            foreach ($lote as [$sid, $fecha, $estado]) {
                array_push($args, uid('ar'), $mesId, $sid, $fecha, $estado);
            }
            run($this->db, 'INSERT INTO attendance_records(id,month_id,student_id,date,state) VALUES ' . implode(',', array_fill(0, count($lote), '(?,?,?,?,?)')) . ' ON DUPLICATE KEY UPDATE state=VALUES(state)', $args);
        }
    }

    public function borrarRegistro(string $mesId, string $estudianteId, string $fecha): void
    {
        run($this->db, 'DELETE FROM attendance_records WHERE student_id=? AND date=? AND month_id=?', [$estudianteId, $fecha, $mesId]);
    }

    public function incrementarVersion(string $mesId): void
    {
        run($this->db, 'UPDATE attendance_months SET version=version+1 WHERE id=?', [$mesId]);
    }

    public function cerrarMes(string $mesId): void
    {
        run($this->db, 'UPDATE attendance_months SET closed_at=NOW() WHERE id=?', [$mesId]);
    }
}
