<?php
declare(strict_types=1);
namespace IE22627\Domain\Inscripcion;

use IE22627\Domain\Horario\ReglasHorario;
use IE22627\Domain\Shared\ReglaNegocioError;

// Reglas de inscripción a cursos ofertados: grado, sección, turno y año de la matrícula,
// disponibilidad, sin duplicados ni cruces de horario.
final class ReglasInscripcion
{
    public const MAXIMO = 40;

    public static function seleccion(mixed $ids): array
    {
        if (!is_array($ids) || !count($ids) || count($ids) > self::MAXIMO) {
            throw new ReglaNegocioError('Seleccione entre 1 y ' . self::MAXIMO . ' cursos.');
        }
        $lista = [];
        foreach ($ids as $id) {
            if (!is_string($id) || $id === '' || strlen($id) > 64) {
                throw new ReglaNegocioError('Curso no válido.');
            }
            if (in_array($id, $lista, true)) {
                throw ReglaNegocioError::conflicto('Un curso está repetido en la selección.');
            }
            $lista[] = $id;
        }
        return $lista;
    }

    // $ofertas: cursos ofertados a la matrícula, indexados por id, con 'status', 'blocks' y 'available'.
    public static function exigirOfertados(array $seleccion, array $ofertas): void
    {
        foreach ($seleccion as $id) {
            $o = $ofertas[$id] ?? null;
            if (!$o) {
                throw ReglaNegocioError::conflicto('Un curso elegido no corresponde a su grado, sección, turno o año.');
            }
            if (!$o['available']) {
                throw ReglaNegocioError::conflicto('El curso ' . $o['course_name'] . ' no está disponible: ' . $o['reason'] . '.');
            }
        }
    }

    // Dos cursos elegidos no pueden tener bloques superpuestos en el mismo día.
    public static function exigirSinCruces(array $seleccion, array $ofertas): void
    {
        $bloques = [];
        foreach ($seleccion as $id) {
            foreach ($ofertas[$id]['blocks'] as $b) {
                foreach ($bloques as $otro) {
                    if ($otro['course_id'] !== $id && (int)$otro['weekday'] === (int)$b['weekday']
                        && ReglasHorario::seSuperponen($b['start_time'], $b['end_time'], $otro['start_time'], $otro['end_time'])) {
                        throw ReglaNegocioError::conflicto('Cruce de horario entre ' . $ofertas[$otro['course_id']]['course_name'] . ' y ' . $ofertas[$id]['course_name'] . '.');
                    }
                }
                $bloques[] = [...$b, 'course_id' => $id];
            }
        }
    }

    // Disponibilidad de una oferta: curso activo con bloques programados y docentes activos.
    public static function disponibilidad(array $curso, array $bloques): array
    {
        if (($curso['status'] ?? 'Activo') !== 'Activo') {
            return [false, 'curso inactivo'];
        }
        if (!$bloques) {
            return [false, 'sin horario programado'];
        }
        foreach ($bloques as $b) {
            if (($b['staff_status'] ?? 'Activo') !== 'Activo') {
                return [false, 'docente inactivo'];
            }
        }
        if (empty($curso['code'])) return [false, 'código de curso pendiente de regularización'];
        $minutes = (int)($curso['pedagogical_minutes'] ?? 45);
        $total = 0;
        foreach ($bloques as $b) {
            $duration = ReglasHorario::minutos($b['start_time'], $b['end_time']);
            if ($minutes < 1 || $duration < 1 || $duration % $minutes !== 0) {
                return [false, 'duración pedagógica inválida; requiere regularización'];
            }
            $total += $duration;
        }
        $required = (int)($curso['hours'] ?? 0) * $minutes;
        if ($required <= 0 || $total !== $required) {
            return [false, 'programación incompleta o excedida: ' . $total . '/' . $required . ' minutos'];
        }
        return [true, ''];
    }
}
