<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

// Puerto de oferta de cursos (Fases 5 y 6): cursos de la sección con sus bloques del año.
interface OfertaRepository
{
    // Lista de cursos [id, course_name, code, hours, status, blocks[]] de la sección en el año.
    // Cada bloque: weekday, start_time, end_time, staff_name, staff_status.
    public function cursosConBloques(string $anioId, string $seccionId): array;
}