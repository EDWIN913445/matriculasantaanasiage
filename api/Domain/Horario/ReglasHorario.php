<?php
declare(strict_types=1);
namespace IE22627\Domain\Horario;

use IE22627\Domain\Shared\ReglaNegocioError;

// Reglas de programación de bloques (RN08): superposición, turno, días laborables y recreos.
final class ReglasHorario
{
    // Dos intervalos se superponen si inicioA < finB y finA > inicioB.
    public static function seSuperponen(string $inicioA, string $finA, string $inicioB, string $finB): bool
    {
        return $inicioA < $finB && $finA > $inicioB;
    }

    public static function dia(mixed $dia): int
    {
        $d = filter_var($dia, FILTER_VALIDATE_INT);
        if (!$d || $d < 1 || $d > 7) {
            throw new ReglaNegocioError('Día de semana no válido.');
        }
        return $d;
    }

    public static function exigirDentroDelTurno(?array $turno, string $inicio, string $fin): array
    {
        if ($turno === null) {
            throw ReglaNegocioError::conflicto('Vincule primero un turno del catálogo a la sección para este año.');
        }
        if ($inicio < $turno['start_time'] || $fin > $turno['end_time']) {
            throw ReglaNegocioError::conflicto('El bloque debe estar dentro del rango del turno (' . $turno['start_time'] . '–' . $turno['end_time'] . ').');
        }
        return $turno;
    }

    // El bloque debe estar en un día laborable y cubrir franjas de clase consecutivas, sin recreos.
    public static function exigirFranjasDeClase(array $franjas, array $diasLaborables, int $dia, string $turnoId, string $inicio, string $fin): void
    {
        if (!in_array($dia, $diasLaborables, true)) {
            throw ReglaNegocioError::conflicto('El bloque está fuera de los días laborables.');
        }
        usort($franjas, fn($a, $b) => $a['start_time'] <=> $b['start_time']);
        $posicion = $inicio;
        foreach ($franjas as $s) {
            if ((int)$s['weekday'] !== $dia || $s['shift_id'] !== $turnoId || $s['kind'] !== 'Clase') {
                continue;
            }
            if ($s['start_time'] <= $posicion && $s['end_time'] > $posicion) {
                $posicion = $s['end_time'];
            }
        }
        if ($posicion < $fin) {
            throw ReglaNegocioError::conflicto('El bloque debe cubrir franjas de clase consecutivas sin recreos.');
        }
    }

    public static function exigirSinCruce(bool $hayCruce): void
    {
        if ($hayCruce) {
            throw ReglaNegocioError::conflicto('Cruce de horario: el docente o la sección ya tiene un bloque superpuesto.');
        }
    }

    // Fase 6: el bloque se programa sobre un curso de la sección, activo. El historial de cursos
    // inactivos se conserva, pero no admite programación nueva.
    public static function exigirCursoProgramable(?array $curso, string $seccionId): array
    {
        if (!$curso || $curso['section_id'] !== $seccionId) {
            throw new ReglaNegocioError('Seleccione un curso existente de la sección.');
        }
        if (($curso['status'] ?? 'Activo') !== 'Activo') {
            throw ReglaNegocioError::conflicto('El curso está inactivo: se conserva su historial, pero no admite nueva programación.');
        }
        if (empty($curso['code'])) {
            throw ReglaNegocioError::conflicto('Regularice el código único del curso antes de programarlo.');
        }
        return $curso;
    }

    // La suma semanal de bloques del curso no puede exceder sus horas pedagógicas.
    public static function exigirHorasPedagogicas(int $minutosProgramados, int $minutosBloque, int $horasCurso, int $minutosPorHora): void
    {
        if ($minutosPorHora < 1 || $minutosBloque < 1 || $minutosBloque % $minutosPorHora !== 0) {
            throw ReglaNegocioError::conflicto('La duración debe ser un múltiplo de los minutos de la hora pedagógica configurada.');
        }
        $limite = max(0, $horasCurso) * $minutosPorHora;
        if ($minutosProgramados + $minutosBloque > $limite) {
            throw ReglaNegocioError::conflicto('El curso excede sus ' . $horasCurso . ' horas pedagógicas semanales (' . $minutosPorHora . ' min cada una).');
        }
    }

    public static function exigirSinCruceDeAmbiente(bool $hayCruce): void
    {
        if ($hayCruce) {
            throw ReglaNegocioError::conflicto('Cruce de ambiente: el aula de la sección ya está ocupada por otra sección en ese horario.');
        }
    }

    // Minutos entre dos horas HH:MM:SS.
    public static function minutos(string $inicio, string $fin): int
    {
        return intdiv(strtotime('1970-01-01 ' . $fin . ' UTC') - strtotime('1970-01-01 ' . $inicio . ' UTC'), 60);
    }
}
