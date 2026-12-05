<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

interface SeccionRepository
{
    // Sección bloqueada con su cupo disponible en el año, o null si no existe.
    public function bloquearConCupo(string $anioId, string $seccionId): ?array;
}
