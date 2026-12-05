<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\AutorizacionPort;

// Adaptador de autorización sobre la sesión PHP y los ámbitos user_scopes.
// En CLI (cargas de prueba, scripts) no hay sesión: se comporta como la versión anterior,
// que solo aplicaba los controles cuando las funciones de seguridad estaban cargadas.
final class MysqlAutorizacion implements AutorizacionPort
{
    public function __construct(private readonly \PDO $db) {}

    public function actorId(): ?string
    {
        return function_exists('currentActor') ? (currentActor($this->db)['id'] ?? null) : null;
    }

    public function esAdministrador(): bool
    {
        return !function_exists('currentActor') || (currentActor($this->db)['role'] ?? '') === 'administrador';
    }

    public function asegurarAmbito(string $anioId, string $seccionId): void
    {
        if (function_exists('assertScope')) {
            assertScope($this->db, $anioId, $seccionId);
        }
    }

    public function asegurarAmbitoEstudiante(string $estudianteId): void
    {
        if (function_exists('assertStudentScope')) {
            assertStudentScope($this->db, $estudianteId);
        }
    }

    public function tieneMatriculasFueraDeAmbito(string $estudianteId): bool
    {
        if (!function_exists('scopeSql')) {
            return false;
        }
        return (bool)one($this->db, 'SELECT id FROM enrollments e WHERE student_id=? AND NOT '.scopeSql($this->db, 'e.year_id', 'e.section_id'), [$estudianteId]);
    }
}
