<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

// Puerto de turnos (Fase 5): turnos con secciones del grado y reubicación por turno.
interface TurnoRepository
{
    // Turnos activos del año que tienen alguna sección del grado: [id, name, start_time, end_time].
    public function turnosDelGrado(string $anioId, string $gradoId): array;
    public function turnoDeSeccion(string $anioId, string $seccionId): ?array;
    // Secciones del grado vinculadas al turno, bloqueadas, con vacantes y estados.
    public function seccionesDelGradoEnTurno(string $anioId, string $gradoId, string $turnoId): array;
    public function cambioPorTurno(string $matriculaId): ?array;
    public function hayCambiosManuales(string $matriculaId): bool;
    public function guardarCambioPorTurno(?string $cambioId, array $cambio): void;
    public function confirmarEleccion(string $matriculaId, string $seccionId, string $turnoId, ?string $actorId): void;
    public function eleccionConfirmada(string $matriculaId, string $seccionId, string $turnoId): bool;
    public function eliminarCambio(string $cambioId): void;
    public function eliminarEleccion(string $matriculaId): void;
}