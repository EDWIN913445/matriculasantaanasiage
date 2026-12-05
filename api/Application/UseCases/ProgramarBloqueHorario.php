<?php
declare(strict_types=1);
namespace IE22627\Application\UseCases;

use IE22627\Application\Entrada;
use IE22627\Application\Ports\AnioAcademicoRepository;
use IE22627\Application\Ports\HorarioRepository;
use IE22627\Application\Ports\SeccionRepository;
use IE22627\Domain\Horario\ReglasHorario;
use IE22627\Domain\Matricula\ReglasSeccion;
use IE22627\Domain\Shared\Anio;
use IE22627\Domain\Shared\ReglaNegocioError;

// Caso de uso: programar, modificar o retirar un bloque horario (docente, sección, área, día y horas).
// Requiere transacción externa.
final class ProgramarBloqueHorario
{
    public function __construct(
        private readonly HorarioRepository $horario,
        private readonly AnioAcademicoRepository $anios,
        private readonly SeccionRepository $secciones,
    ) {}

    public function ejecutar(array $v, string $id = ''): array
    {
        $anioId = Entrada::requerido($v, 'year_id', 64);
        Anio::exigir($this->anios->bloquear($anioId));
        $anterior = $id ? $this->horario->bloquear($id) : null;
        if ($id && !$anterior) {
            throw ReglaNegocioError::noEncontrado('Bloque no encontrado.');
        }
        if ($anterior && $anterior['year_id'] !== $anioId) {
            throw new ReglaNegocioError('No se puede cambiar el año del bloque.');
        }
        if (($v['action'] ?? '') === 'delete') {
            $this->horario->eliminar($id);
            return ['ok' => true];
        }
        [$inicio, $fin] = Entrada::rangoHorario($v);
        $docente = Entrada::requerido($v, 'staff_id', 64);
        $seccionId = Entrada::requerido($v, 'section_id', 64);
        $cursoId = Entrada::opcional($v, 'course_id', 64);
        $dia = ReglasHorario::dia($v['weekday'] ?? null);
        if (!$this->horario->docenteActivo($docente)) {
            throw new ReglaNegocioError('Seleccione un docente activo.');
        }
        ReglasSeccion::exigirCompatible($this->secciones->bloquearConCupo($anioId, $seccionId), Entrada::requerido($v, 'grade_id', 64));
        // El legado se conserva; editarlo exige regularizar el curso con las mismas reglas.
        $curso = ReglasHorario::exigirCursoProgramable($cursoId ? $this->horario->curso($cursoId) : $this->horario->cursoPorNombre($seccionId, Entrada::requerido($v, 'area_name', 140)), $seccionId);
        $area = $curso['course_name'];
        $turno = ReglasHorario::exigirDentroDelTurno($this->horario->turnoDeSeccion($anioId, $seccionId), $inicio, $fin);
        $plan = $this->horario->planSemanal($anioId);
        if ($plan !== null) {
            ReglasHorario::exigirFranjasDeClase($plan['slots'], $plan['work_days'], $dia, $turno['id'], $inicio, $fin);
        }
        ReglasHorario::exigirSinCruce($this->horario->existeCruce($anioId, $dia, $id, $inicio, $fin, $docente, $seccionId));
        ReglasHorario::exigirSinCruceDeAmbiente($this->horario->existeCruceDeAmbiente($anioId, $dia, $id, $inicio, $fin, $seccionId));
        if ($curso) {
            ReglasHorario::exigirHorasPedagogicas(
                $this->horario->minutosProgramados($anioId, $curso['id'], $id),
                ReglasHorario::minutos($inicio, $fin),
                (int)$curso['hours'],
                $this->horario->minutosPorHoraPedagogica($anioId),
            );
        }
        return $this->horario->guardar($id ?: null, [
            'year_id' => $anioId, 'staff_id' => $docente, 'section_id' => $seccionId, 'area_name' => $area,
            'course_id' => $curso['id'] ?? null, 'weekday' => $dia, 'start_time' => $inicio, 'end_time' => $fin,
        ]);
    }
}
