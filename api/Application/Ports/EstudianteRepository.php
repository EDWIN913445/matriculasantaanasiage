<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

interface EstudianteRepository
{
    // Devuelve el estudiante bloqueado para la transacción, o null si no existe.
    public function bloquear(string $id): ?array;
    // Ids de apoderados vinculados; el principal va primero.
    public function apoderadosVinculados(string $estudianteId): array;

    // Orden de bloqueo compartido con matrícula: años escolares antes que el estudiante.
    public function bloquearAnios(): void;
    public function guardarFicha(string $id, array $ficha, bool $nuevo): void;
    public function guardarDomicilio(string $id, array $domicilio): void;
    // Sustituye los vínculos con apoderados; conserva las filas de apoderados referenciadas por historial.
    public function reemplazarApoderados(string $id, array $apoderados): void;
    public function registrarPropietario(string $id, string $usuarioId): void;
    public function reactivar(string $id): void;
    // Ficha completa visible para el actor (modelo de lectura).
    public function detalle(string $id, string $anioContexto = ''): array;
}
