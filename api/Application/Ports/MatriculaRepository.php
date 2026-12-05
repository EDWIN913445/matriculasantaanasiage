<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

interface MatriculaRepository
{
    public function buscarActivaPorEstudianteYAnio(string $estudianteId, string $anioId): ?array;
    public function ultimaFechaDeSalida(string $estudianteId, string $anioId): ?string;
    public function insertar(array $matricula, string $motivoHistorial): array;

    // Lectura sin bloqueo y lectura con bloqueo de fila (FOR UPDATE en MySQL).
    public function buscar(string $id): ?array;
    public function bloquear(string $id): ?array;
    // Matrícula del estudiante indicado (o null si no le pertenece).
    public function buscarDeEstudiante(string $id, string $estudianteId): ?array;
    // Matrículas ACTIVAS del estudiante, opcionalmente filtradas por año.
    public function activasDelEstudiante(string $estudianteId, ?string $anioId = null): array;
    // Años distintos con matrícula ACTIVA del estudiante, en orden.
    public function aniosConMatriculaActiva(string $estudianteId): array;
    // Estado de la matrícula más reciente del estudiante en el año, o null.
    public function ultimoEstadoEnAnio(string $estudianteId, string $anioId): ?string;
    public function tieneMatriculaActiva(string $estudianteId): bool;
    public function tieneMatriculas(string $estudianteId): bool;
    // Cambia el estado y deja constancia en el historial.
    public function cambiarEstado(string $id, string $anterior, string $nuevo, string $motivo, string $fecha): void;
    public function registrarHistorial(string $id, ?string $anterior, string $nuevo, string $motivo, string $fecha): void;

    // Cambios de sección.
    public function ultimaFechaDeCambio(string $matriculaId): ?string;
    public function registrarCambioDeSeccion(array $cambio): string;
    public function actualizarSeccion(string $matriculaId, string $seccionId): void;
}
