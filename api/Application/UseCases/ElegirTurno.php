<?php
declare(strict_types=1);
namespace IE22627\Application\UseCases;

use IE22627\Application\Entrada;
use IE22627\Application\Ports\AnioAcademicoRepository;
use IE22627\Application\Ports\AsistenciaRepository;
use IE22627\Application\Ports\AutorizacionPort;
use IE22627\Application\Ports\InscripcionRepository;
use IE22627\Application\Ports\MatriculaRepository;
use IE22627\Application\Ports\PagoRepository;
use IE22627\Application\Ports\TurnoRepository;
use IE22627\Domain\Matricula\ReglasCambioSeccion;
use IE22627\Domain\Pago\ReglasPago;
use IE22627\Domain\Shared\Anio;
use IE22627\Domain\Shared\ReglaNegocioError;
use IE22627\Domain\Turno\ReglasTurno;

// Caso de uso (Fase 5): elegir o cambiar el turno antes del inicio de clases. Reubica la matrícula
// en una sección del mismo grado con ese turno y vacante, con las reglas del cambio de sección.
// La reubicación queda como un único cambio de sección de origen 'Turno' con fecha de matrícula,
// de modo que la hoja de asistencia la interpreta igual que un cambio manual. La selección de
// cursos se reinicia. Requiere transacción externa.
final class ElegirTurno
{
    /** @var callable():string */
    private $hoy;

    public function __construct(
        private readonly MatriculaRepository $matriculas,
        private readonly AnioAcademicoRepository $anios,
        private readonly PagoRepository $pagos,
        private readonly TurnoRepository $turnos,
        private readonly AsistenciaRepository $asistencia,
        private readonly InscripcionRepository $inscripciones,
        private readonly AutorizacionPort $autorizacion,
        callable $hoy,
        private readonly bool $portal = false,
    ) {
        $this->hoy = $hoy;
    }

    public function ejecutar(array $v): array
    {
        $id = Entrada::requerido($v, 'enrollment_id', 64);
        $m = $this->matriculas->buscar($id);
        if (!$m) {
            throw ReglaNegocioError::noEncontrado('Matrícula no encontrada.');
        }
        $anio = Anio::exigir($this->anios->bloquear($m['year_id']));
        $m = $this->matriculas->bloquear($id);
        $this->autorizacion->asegurarAmbito($m['year_id'], $m['section_id']);
        ReglasCambioSeccion::exigirActiva($m);
        ReglasPago::exigirConfirmado($this->pagos->buscarPorMatricula($id));
        $turnoId = Entrada::requerido($v, 'shift_id', 64);
        if ($this->turnos->hayCambiosManuales($id)) {
            // Tras un cambio manual el estudiante no reubica en línea. El personal autorizado solo
            // confirma el turno de la sección vigente (sin mover la matrícula), lo que habilita volver
            // a inscribir cursos. Otro turno exige un nuevo cambio de sección con resolución.
            ReglasTurno::exigirSinCambiosManuales($this->portal);
            $actual = $this->turnos->turnoDeSeccion($m['year_id'], $m['section_id']);
            ReglasTurno::exigirTurnoDeSeccionVigente($actual, $turnoId);
            $this->turnos->confirmarEleccion($id, $m['section_id'], $turnoId, $this->autorizacion->actorId());
            return ['section_id' => $m['section_id'], 'shift' => $actual, 'changed' => false];
        }
        ReglasTurno::exigirAntesDeClases(($this->hoy)(), Anio::inicioDeClases($anio));
        $turno = null;
        foreach ($this->turnos->turnosDelGrado($m['year_id'], $m['grade_id']) as $t) {
            if ($t['id'] === $turnoId) {
                $turno = $t;
            }
        }
        if (!$turno) {
            throw new ReglaNegocioError('El turno elegido no está disponible para su grado.');
        }
        $cambio = $this->turnos->cambioPorTurno($id);
        $provisional = $cambio['previous_section_id'] ?? $m['section_id'];
        $destino = ReglasTurno::seccionDestino($this->turnos->seccionesDelGradoEnTurno($m['year_id'], $m['grade_id'], $turnoId), $m['section_id'], $provisional);
        $this->turnos->confirmarEleccion($id, $destino['id'], $turnoId, $this->autorizacion->actorId());
        if ($destino['id'] === $m['section_id']) {
            return ['section_id' => $m['section_id'], 'shift' => $turno, 'changed' => false];
        }
        $this->autorizacion->asegurarAmbito($m['year_id'], $destino['id']);
        $fecha = $m['enrollment_date'];
        ReglasCambioSeccion::exigirSinMesCerrado($this->asistencia->fechaEnMesCerrado($m['year_id'], $m['section_id'], $fecha));
        ReglasCambioSeccion::exigirSinMesCerrado($this->asistencia->fechaEnMesCerrado($m['year_id'], $destino['id'], $fecha));
        ReglasCambioSeccion::exigirSinAsistenciaPosterior($this->asistencia->hayRegistrosDesde($m['student_id'], $m['year_id'], $fecha));
        if ($cambio && $destino['id'] === $provisional) {
            $this->turnos->eliminarCambio($cambio['id']);
        } else {
            $this->turnos->guardarCambioPorTurno($cambio['id'] ?? null, [
                'enrollment_id' => $id, 'previous_section_id' => $provisional, 'new_section_id' => $destino['id'],
                'date' => $fecha, 'resolution' => 'Elección de turno: ' . $turno['name'],
                'observations' => 'Reubicación automática por turno antes del inicio de clases.',
            ]);
        }
        $this->matriculas->actualizarSeccion($id, $destino['id']);
        $this->matriculas->registrarHistorial($id, 'Activo', 'Activo', 'Elección de turno: ' . $turno['name'], $fecha);
        $this->inscripciones->archivarYRetirar($id, 'Elección de turno: ' . $turno['name'], $this->autorizacion->actorId());
        return ['section_id' => $destino['id'], 'shift' => $turno, 'changed' => true];
    }
}
