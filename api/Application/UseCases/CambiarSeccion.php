<?php
declare(strict_types=1);
namespace IE22627\Application\UseCases;

use IE22627\Application\Entrada;
use IE22627\Application\Ports\AnioAcademicoRepository;
use IE22627\Application\Ports\AsistenciaRepository;
use IE22627\Application\Ports\AutorizacionPort;
use IE22627\Application\Ports\MatriculaRepository;
use IE22627\Application\Ports\SeccionRepository;
use IE22627\Domain\Matricula\ReglasCambioSeccion;
use IE22627\Domain\Matricula\ReglasSeccion;
use IE22627\Domain\Shared\Anio;
use IE22627\Domain\Shared\ReglaNegocioError;

// Caso de uso: cambiar la sección de una matrícula activa del mismo grado, con aforo,
// conservando la asistencia y el historial. Requiere transacción externa.
final class CambiarSeccion
{
    public function __construct(
        private readonly MatriculaRepository $matriculas,
        private readonly AnioAcademicoRepository $anios,
        private readonly SeccionRepository $secciones,
        private readonly AsistenciaRepository $asistencia,
        private readonly AutorizacionPort $autorizacion,
    ) {}

    public function ejecutar(array $v): array
    {
        $id = Entrada::requerido($v, 'enrollment_id', 64);
        $e = $this->matriculas->buscar($id);
        if (!$e) {
            throw ReglaNegocioError::noEncontrado('Matrícula no encontrada.');
        }
        Anio::exigir($this->anios->bloquear($e['year_id']));
        $e = $this->matriculas->bloquear($id);
        $this->autorizacion->asegurarAmbito($e['year_id'], $e['section_id']);
        $this->autorizacion->asegurarAmbito($e['year_id'], Entrada::requerido($v, 'section_id', 64));
        ReglasCambioSeccion::exigirActiva($e);
        $destino = Entrada::requerido($v, 'section_id', 64);
        ReglasCambioSeccion::exigirDistinta($e['section_id'], $destino);
        $seccion = ReglasSeccion::exigirCompatible($this->secciones->bloquearConCupo($e['year_id'], $destino), $e['grade_id']);
        ReglasSeccion::exigirCupo($seccion);
        $fecha = Entrada::fecha(Entrada::requerido($v, 'date'));
        $anio = $this->anios->buscar($e['year_id']);
        ReglasCambioSeccion::exigirFecha($fecha, $e['enrollment_date'], $anio['end_date'], $this->matriculas->ultimaFechaDeCambio($id));
        ReglasCambioSeccion::exigirSinMesCerrado($this->asistencia->fechaEnMesCerrado($e['year_id'], $e['section_id'], $fecha));
        ReglasCambioSeccion::exigirSinMesCerrado($this->asistencia->fechaEnMesCerrado($e['year_id'], $destino, $fecha));
        ReglasCambioSeccion::exigirSinAsistenciaPosterior($this->asistencia->hayRegistrosDesde($e['student_id'], $e['year_id'], $fecha));
        $resolucion = Entrada::requerido($v, 'resolution');
        $cambioId = $this->matriculas->registrarCambioDeSeccion([
            'enrollment_id' => $id, 'previous_section_id' => $e['section_id'], 'new_section_id' => $destino,
            'date' => $fecha, 'resolution' => $resolucion, 'observations' => Entrada::opcional($v, 'observations'),
        ]);
        $this->matriculas->actualizarSeccion($id, $destino);
        $this->matriculas->registrarHistorial($id, 'Activo', 'Activo', 'Cambio de sección: ' . $resolucion, $fecha);
        return ['id' => $cambioId];
    }
}
