<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

// Contrato de autorización por ámbito (año/sección) y pertenencia de recursos.
// Las implementaciones lanzan error de acceso (403) cuando el actor no está autorizado.
interface AutorizacionPort
{
    public function actorId(): ?string;
    public function esAdministrador(): bool;
    public function asegurarAmbito(string $anioId, string $seccionId): void;
    public function asegurarAmbitoEstudiante(string $estudianteId): void;
    // true si el estudiante tiene matrículas fuera del ámbito del actor (ficha compartida).
    public function tieneMatriculasFueraDeAmbito(string $estudianteId): bool;
}
