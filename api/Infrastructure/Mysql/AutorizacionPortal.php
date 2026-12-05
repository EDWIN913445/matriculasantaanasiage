<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\AutorizacionPort;

// Autorización del portal del estudiante: la pertenencia de la matrícula ya se verificó
// contra student_accounts antes de invocar el caso de uso; no aplica ámbitos de personal.
final class AutorizacionPortal implements AutorizacionPort
{
    public function __construct(private readonly \PDO $db) {}

    public function actorId(): ?string { return currentActor($this->db)['id'] ?? null; }
    public function esAdministrador(): bool { return false; }
    public function asegurarAmbito(string $anioId, string $seccionId): void {}
    public function asegurarAmbitoEstudiante(string $estudianteId): void {}
    public function tieneMatriculasFueraDeAmbito(string $estudianteId): bool { return true; }
}