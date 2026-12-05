<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\InscripcionRepository;

final class MysqlInscripcionRepository implements InscripcionRepository
{
    public function __construct(private readonly \PDO $db) {}

    public function inscritasDeMatricula(string $matriculaId): array
    {
        return array_column(rows($this->db, 'SELECT course_id FROM course_registrations WHERE enrollment_id=? ORDER BY course_id', [$matriculaId]), 'course_id');
    }

    public function reemplazarInscripciones(string $matriculaId, array $cursoIds, ?string $actorId): void
    {
        run($this->db, 'DELETE FROM course_registrations WHERE enrollment_id=?', [$matriculaId]);
        foreach ($cursoIds as $id) {
            run($this->db, 'INSERT INTO course_registrations(enrollment_id,course_id,registered_by) VALUES(?,?,?)', [$matriculaId, $id, $actorId]);
        }
    }

    public function borrarDeMatricula(string $matriculaId): void
    {
        run($this->db, 'DELETE FROM course_registrations WHERE enrollment_id=?', [$matriculaId]);
    }

    public function archivarYRetirar(string $matriculaId, string $motivo, ?string $actorId): int
    {
        $n = (int)one($this->db, 'SELECT COUNT(*) n FROM course_registrations WHERE enrollment_id=?', [$matriculaId])['n'];
        if ($n === 0) {
            return 0;
        }
        run($this->db, 'INSERT INTO course_registration_history(enrollment_id,course_id,course_name,section_id,registered_by,registered_at,removed_by,reason) SELECT r.enrollment_id,r.course_id,c.course_name,c.section_id,r.registered_by,r.registered_at,?,? FROM course_registrations r JOIN courses c ON c.id=r.course_id WHERE r.enrollment_id=?', [$actorId, mb_substr($motivo, 0, 300), $matriculaId]);
        run($this->db, 'DELETE FROM course_registrations WHERE enrollment_id=?', [$matriculaId]);
        return $n;
    }
}