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
}