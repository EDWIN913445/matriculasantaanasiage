<?php
declare(strict_types=1);
namespace IE22627\Domain\Matricula;

use IE22627\Domain\Shared\ReglaNegocioError;

// Reglas de negocio de la matrícula (LRPD §2.4). Funciones puras: sin PDO ni HTTP.
final class ReglasMatricula
{
    // RN01: el estudiante debe existir y estar ACTIVO; no puede haber otra matrícula ACTIVA en el mismo año.
    public static function rn01EstudianteActivo(string $estadoEstudiante): void
    {
        if ($estadoEstudiante === 'Fallecido') {
            throw new ReglaNegocioError('El estudiante figura como fallecido.', ReglaNegocioError::CONFLICTO);
        }
        if ($estadoEstudiante !== 'Activo') {
            throw new ReglaNegocioError('El estudiante no está activo.', ReglaNegocioError::CONFLICTO);
        }
    }

    public static function rn01SinMatriculaActivaEnElAnio(bool $existeActiva): void
    {
        if ($existeActiva) {
            throw new ReglaNegocioError('El estudiante ya tiene matrícula activa en este año.', ReglaNegocioError::CONFLICTO);
        }
    }

    // RN02: la matrícula conserva el grado y la sección del momento de su creación.
    // Se devuelve la instantánea que se guardará; ningún cambio posterior del estudiante la altera.
    public static function rn02Instantanea(string $gradoId, string $seccionId): array
    {
        return ['grade_id' => $gradoId, 'section_id' => $seccionId];
    }

    // RN03: el estudiante debe estar vinculado a un apoderado; se usa el indicado o el principal.
    public static function rn03ApoderadoVinculado(?string $apoderadoElegido, array $apoderadosVinculados): string
    {
        $elegido = $apoderadoElegido !== null && $apoderadoElegido !== ''
            ? $apoderadoElegido
            : ($apoderadosVinculados[0] ?? '');
        if ($elegido === '' || !in_array($elegido, $apoderadosVinculados, true)) {
            throw new ReglaNegocioError('Seleccione un representante del estudiante.');
        }
        return $elegido;
    }
}
