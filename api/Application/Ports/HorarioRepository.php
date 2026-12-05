<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

interface HorarioRepository
{
    public function bloquear(string $id): ?array;
    public function eliminar(string $id): void;
    public function docenteActivo(string $docenteId): bool;
    // Área o curso asociado a la sección por nombre (compatibilidad con area_name).
    public function areaDeSeccion(string $seccionId, string $area): bool;
    // Turno del catálogo vinculado a la sección en el año, o null.
    public function turnoDeSeccion(string $anioId, string $seccionId): ?array;
    // Plan semanal (días laborables y franjas) si el año lo tiene configurado, o null.
    public function planSemanal(string $anioId): ?array;
    // true si existe otro bloque superpuesto del mismo docente o sección en el día.
    public function existeCruce(string $anioId, int $dia, string $excluirId, string $inicio, string $fin, string $docenteId, string $seccionId): bool;
    public function guardar(?string $id, array $bloque): array;

    // Fase 6: curso del bloque, horas pedagógicas y ambiente.
    public function curso(string $cursoId): ?array;
    public function cursoPorNombre(string $seccionId, string $nombre): ?array;
    public function minutosProgramados(string $anioId, string $cursoId, string $excluirId): int;
    public function minutosPorHoraPedagogica(string $anioId): int;
    // true si el ambiente de la sección está ocupado por otra sección en ese horario.
    public function existeCruceDeAmbiente(string $anioId, int $dia, string $excluirId, string $inicio, string $fin, string $seccionId): bool;
}