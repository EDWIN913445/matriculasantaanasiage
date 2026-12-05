<?php
declare(strict_types=1);
namespace IE22627\Application\UseCases;

use IE22627\Application\Entrada;
use IE22627\Application\Ports\AnioAcademicoRepository;
use IE22627\Application\Ports\AsistenciaRepository;
use IE22627\Application\Ports\EstudianteRepository;
use IE22627\Application\Ports\FaseRepository;
use IE22627\Application\Ports\MatriculaRepository;
use IE22627\Application\Ports\PagoRepository;
use IE22627\Application\Ports\SeccionRepository;
use IE22627\Domain\Matricula\ReglasMatricula;
use IE22627\Domain\Shared\ReglaNegocioError;

// Caso de uso: registrar una matrícula en un año académico (RF02, RN01, RN02, RN03).
// Requiere ejecutarse dentro de una transacción provista por la capa externa.
final class CrearMatricula
{
    public function __construct(
        private readonly AnioAcademicoRepository $anios,
        private readonly EstudianteRepository $estudiantes,
        private readonly SeccionRepository $secciones,
        private readonly FaseRepository $fases,
        private readonly MatriculaRepository $matriculas,
        private readonly AsistenciaRepository $asistencia,
        // Fase 3: cada matrícula nace con su pago PENDIENTE. Opcional para conservar las pruebas anteriores.
        private readonly ?PagoRepository $pagos = null,
        private readonly ?string $actorId = null,
    ) {}

    public function ejecutar(array $v): array
    {
        // Orden de validaciones idéntico al de la API anterior.
        $anioId = Entrada::requerido($v, 'year_id', 64);
        $anio = $this->anios->bloquear($anioId);
        if ($anio === null) {
            throw new ReglaNegocioError('Año escolar no encontrado.', ReglaNegocioError::NO_ENCONTRADO);
        }
        if ($anio['status_name'] !== 'Activo') {
            throw new ReglaNegocioError('El año escolar está inactivo o cerrado.', ReglaNegocioError::CONFLICTO);
        }

        $estudianteId = Entrada::requerido($v, 'student_id', 64);
        $estudiante = $this->estudiantes->bloquear($estudianteId);
        if ($estudiante === null) {
            throw new ReglaNegocioError('Estudiante no encontrado.', ReglaNegocioError::NO_ENCONTRADO);
        }
        ReglasMatricula::rn01EstudianteActivo((string)$estudiante['status']);
        ReglasMatricula::rn01SinMatriculaActivaEnElAnio(
            $this->matriculas->buscarActivaPorEstudianteYAnio($estudianteId, $anioId) !== null
        );

        $seccionId = Entrada::requerido($v, 'section_id', 64);
        $gradoId = Entrada::requerido($v, 'grade_id', 64);
        $seccion = $this->secciones->bloquearConCupo($anioId, $seccionId);
        if ($seccion === null) {
            throw new ReglaNegocioError('Sección no encontrada.', ReglaNegocioError::NO_ENCONTRADO);
        }
        if ($seccion['grade_id'] !== $gradoId) {
            throw new ReglaNegocioError('La sección no pertenece al grado seleccionado.');
        }
        if ($seccion['section_status'] !== 'Activo' || $seccion['grade_status'] !== 'Activo') {
            throw new ReglaNegocioError('El grado o la sección está inactivo o cerrado.', ReglaNegocioError::CONFLICTO);
        }
        if ((int)$seccion['available'] < 1) {
            throw new ReglaNegocioError('La sección no tiene vacantes.', ReglaNegocioError::CONFLICTO);
        }

        $faseId = Entrada::requerido($v, 'phase_id', 64);
        $fase = $this->fases->bloquear($faseId);
        if ($fase === null || $fase['status_name'] !== 'Activo') {
            throw new ReglaNegocioError('Seleccione una fase activa.');
        }

        $fecha = Entrada::fecha(Entrada::requerido($v, 'enrollment_date'));
        if ($fecha < $anio['start_date'] || $fecha > $anio['end_date'] || $fecha < $fase['from_date'] || $fecha > $fase['to_date']) {
            throw new ReglaNegocioError('La fecha debe estar dentro del año escolar y de la fase.');
        }
        $ultimaSalida = $this->matriculas->ultimaFechaDeSalida($estudianteId, $anioId);
        if ($ultimaSalida !== null && $fecha <= $ultimaSalida) {
            throw new ReglaNegocioError('El reingreso debe ser posterior a la última salida o retiro.', ReglaNegocioError::CONFLICTO);
        }
        if ($this->asistencia->fechaEnMesCerrado($anioId, $seccionId, $fecha)) {
            throw new ReglaNegocioError('La fecha afecta un mes de asistencia cerrado. Use una fecha posterior.', ReglaNegocioError::CONFLICTO);
        }

        $vinculados = $this->estudiantes->apoderadosVinculados($estudianteId);
        $apoderadoElegido = isset($v['guardian_id']) && is_string($v['guardian_id']) ? $v['guardian_id'] : null;
        $apoderadoId = ReglasMatricula::rn03ApoderadoVinculado($apoderadoElegido, $vinculados);

        $tipo = Entrada::opcion(Entrada::requerido($v, 'enrollment_type'), ['Ingreso', 'Continuidad', 'Traslado']);
        $instantanea = ReglasMatricula::rn02Instantanea($gradoId, $seccionId);

        $matricula = $this->matriculas->insertar([
            'student_id' => $estudianteId,
            'year_id' => $anioId,
            'grade_id' => $instantanea['grade_id'],
            'section_id' => $instantanea['section_id'],
            'phase_id' => $fase['id'],
            'guardian_id' => $apoderadoId,
            'enrollment_date' => $fecha,
            'enrollment_type' => $tipo,
            'observations' => Entrada::opcional($v, 'observations'),
            'exemptions' => Entrada::opcional($v, 'exemptions'),
            'year_number' => (int)$anio['year_number'],
        ], 'Registro de matrícula');
        if ($this->pagos !== null) {
            $pago = $this->pagos->crearPendiente($matricula['id'], $this->actorId);
            $this->pagos->registrarEvento($pago['id'], 'CREADO', $this->actorId, 'Pago pendiente generado con la matrícula.');
        }
        return $matricula;
    }
}
