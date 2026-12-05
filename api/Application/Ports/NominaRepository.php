<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

interface NominaRepository
{
    public function ultimaVersion(string $anioId, string $seccionId, string $tipo): int;
    public function matriculasActivasDeSeccion(string $anioId, string $seccionId): array;
    // Inserta la nómina y su instantánea de estudiantes; devuelve el id.
    public function insertar(array $nomina, array $estudiantes): string;
    public function bloquear(string $id): ?array;
    // Registro idempotente del envío (clave primaria) y cambio de estado a Enviada.
    public function registrarEnvio(string $id, string $usuarioId): void;
    public function detalle(string $id): array;
}
