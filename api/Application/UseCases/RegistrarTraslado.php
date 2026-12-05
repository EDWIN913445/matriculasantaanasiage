<?php
declare(strict_types=1);
namespace IE22627\Application\UseCases;

use IE22627\Application\Entrada;
use IE22627\Application\Ports\AnioAcademicoRepository;
use IE22627\Application\Ports\AsistenciaRepository;
use IE22627\Application\Ports\AutorizacionPort;
use IE22627\Application\Ports\EstudianteRepository;
use IE22627\Application\Ports\MatriculaRepository;
use IE22627\Application\Ports\TrasladoRepository;
use IE22627\Domain\Matricula\ReglasCambioSeccion;
use IE22627\Domain\Shared\Anio;
use IE22627\Domain\Shared\ReglaNegocioError;
use IE22627\Domain\Traslado\ReglasTraslado;

// Caso de uso: traslado de salida (aplica solo a la matrícula elegida) o de ingreso (reactiva la ficha).
// Requiere transacción externa.
final class RegistrarTraslado
{
    public function __construct(
        private readonly TrasladoRepository $traslados,
        private readonly EstudianteRepository $estudiantes,
        private readonly MatriculaRepository $matriculas,
        private readonly AnioAcademicoRepository $anios,
        private readonly AsistenciaRepository $asistencia,
        private readonly AutorizacionPort $autorizacion,
    ) {}

    public function ejecutar(array $v): array
    {
        $this->estudiantes->bloquearAnios();
        $sid = Entrada::requerido($v, 'student_id', 64);
        $s = $this->estudiantes->bloquear($sid);
        if (!$s) {
            throw ReglaNegocioError::noEncontrado('Estudiante no encontrado.');
        }
        $institucion = Entrada::requerido($v, 'institution_id', 64);
        if (!$this->traslados->institucionExiste($institucion)) {
            throw ReglaNegocioError::noEncontrado('Institución no encontrada.');
        }
        $tipo = Entrada::opcion(Entrada::requerido($v, 'type'), ['Ingreso', 'Salida']);
        $fecha = Entrada::fecha(Entrada::requerido($v, 'date'));
        $resolucion = Entrada::requerido($v, 'resolution');
        $matriculaId = null;
        $estado = 'Registrado';
        if ($tipo === 'Salida') {
            $matriculaId = Entrada::requerido($v, 'enrollment_id', 64);
            $e = $this->matriculas->buscarDeEstudiante($matriculaId, $sid);
            if (!$e) {
                throw ReglaNegocioError::noEncontrado('Matrícula no encontrada.');
            }
            $anio = Anio::exigir($this->anios->bloquear($e['year_id']));
            $e = $this->matriculas->bloquear($matriculaId);
            $this->autorizacion->asegurarAmbito($e['year_id'], $e['section_id']);
            ReglasTraslado::exigirMatriculaActiva($e);
            ReglasTraslado::exigirFechaDeSalida($fecha, $e['enrollment_date'], $anio['end_date']);
            ReglasCambioSeccion::exigirSinMesCerrado($this->asistencia->fechaEnMesCerrado($e['year_id'], $e['section_id'], $fecha));
            ReglasTraslado::exigirPosteriorAlCambio($fecha, $this->matriculas->ultimaFechaDeCambio($matriculaId));
            $this->matriculas->cambiarEstado($matriculaId, 'Activo', 'Trasladado', $resolucion, $fecha);
            $estado = 'Aplicado';
        } else {
            if (!$this->autorizacion->esAdministrador() && $this->autorizacion->tieneMatriculasFueraDeAmbito($sid)) {
                throw ReglaNegocioError::prohibido('Esta ficha compartida requiere intervención de Administración.');
            }
            ReglasTraslado::exigirIngresoPermitido((string)$s['status']);
            $this->estudiantes->reactivar($sid);
        }
        $documentos = ReglasTraslado::documentos($v['documents'] ?? []);
        $id = $this->traslados->insertar([
            'student_id' => $sid, 'enrollment_id' => $matriculaId, 'institution_id' => $institucion, 'type' => $tipo,
            'date' => $fecha, 'resolution' => $resolucion, 'observations' => Entrada::opcional($v, 'observations'), 'status' => $estado,
        ], $documentos);
        return ['id' => $id];
    }
}
