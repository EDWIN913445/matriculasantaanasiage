<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

interface AsistenciaRepository
{
    // true si la fecha cae en un mes de asistencia cerrado de la sección.
    public function fechaEnMesCerrado(string $anioId, string $seccionId, string $fecha): bool;
    // true si el estudiante tiene asistencia registrada en el año desde la fecha indicada.
    public function hayRegistrosDesde(string $estudianteId, string $anioId, string $fecha): bool;

    // Hoja mensual calculada (modelo de lectura): mes, días, estudiantes con días bloqueados, registros.
    public function hoja(array $consulta): array;
    public function crearMes(string $anioId, string $seccionId, int $mes): string;
    public function mesDeRegistro(string $estudianteId, string $fecha): ?string;
    public function guardarRegistro(string $mesId, string $estudianteId, string $fecha, string $estado): void;
    // Lectura y escritura por lote (una consulta y pocos INSERT para una hoja completa).
    /** @return array<string,string> clave 'estudiante|fecha' => id del mes donde ya existe el registro */
    public function mesesDeRegistros(array $estudianteIds, string $desde, string $hasta): array;
    /** @param list<array{0:string,1:string,2:string}> $filas [estudiante, fecha, estado] */
    public function guardarRegistros(string $mesId, array $filas): void;
    public function borrarRegistro(string $mesId, string $estudianteId, string $fecha): void;
    public function incrementarVersion(string $mesId): void;
    public function cerrarMes(string $mesId): void;
}
