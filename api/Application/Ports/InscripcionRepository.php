<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

// Puerto de inscripciones a cursos (Fase 5).
interface InscripcionRepository
{
    public function inscritasDeMatricula(string $matriculaId): array;
    // Sustituye toda la selección de la matrícula en una sola operación.
    public function reemplazarInscripciones(string $matriculaId, array $cursoIds, ?string $actorId): void;
    public function borrarDeMatricula(string $matriculaId): void;
    // Mueve las inscripciones vigentes al historial (con motivo y actor) y las retira. Devuelve cuántas.
    public function archivarYRetirar(string $matriculaId, string $motivo, ?string $actorId): int;
}