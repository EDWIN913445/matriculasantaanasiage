<?php
declare(strict_types=1);
namespace IE22627\Application\UseCases;

use IE22627\Application\Entrada;
use IE22627\Application\Ports\AnioAcademicoRepository;
use IE22627\Application\Ports\AsistenciaRepository;
use IE22627\Application\Ports\AutorizacionPort;
use IE22627\Application\Ports\EstudianteRepository;
use IE22627\Application\Ports\MatriculaRepository;
use IE22627\Domain\Estudiante\ReglasEstudiante;
use IE22627\Domain\Matricula\ReglasCambioSeccion;
use IE22627\Domain\Shared\Anio;
use IE22627\Domain\Shared\ReglaNegocioError;

// Caso de uso: registrar o actualizar la ficha del estudiante con sus apoderados (RF01, RN02, RN03).
// La baja del estudiante aplica el estado a sus matrículas activas y conserva el historial (RN09).
// Requiere ejecutarse dentro de una transacción provista por la capa externa.
final class GuardarEstudiante
{
    /** @var callable():string */
    private $nuevoId;
    /** @var callable():string */
    private $hoy;

    public function __construct(
        private readonly EstudianteRepository $estudiantes,
        private readonly MatriculaRepository $matriculas,
        private readonly AnioAcademicoRepository $anios,
        private readonly AsistenciaRepository $asistencia,
        private readonly AutorizacionPort $autorizacion,
        callable $nuevoId,
        callable $hoy,
    ) {
        $this->nuevoId = $nuevoId;
        $this->hoy = $hoy;
    }

    public function ejecutar(array $v, ?string $id): array
    {
        $this->estudiantes->bloquearAnios();
        $anterior = $id ? $this->estudiantes->bloquear($id) : null;
        if ($id && !$anterior) {
            throw ReglaNegocioError::noEncontrado('Estudiante no encontrado.');
        }
        if ($anterior && (int)($v['version'] ?? 0) !== (int)$anterior['version']) {
            throw ReglaNegocioError::conflicto('Otro usuario modificó esta ficha. Vuelva a abrirla.');
        }
        $ficha = ReglasEstudiante::ficha($v, ($this->hoy)());
        $apoderados = ReglasEstudiante::apoderados($v['guardians'] ?? []);

        // Los cambios de estado comparten el bloqueo del año con las operaciones de matrícula.
        $contexto = Entrada::opcional($v, 'context_year', 64);
        $estadoPrevio = $anterior['status'] ?? '';
        if ($anterior && $contexto) {
            Anio::exigir($this->anios->bloquear($contexto), false);
            $estadoPrevio = $this->matriculas->ultimoEstadoEnAnio($id, $contexto) ?? $estadoPrevio;
        }
        if ($anterior && $estadoPrevio !== $ficha['status']) {
            $this->aplicarCambioDeEstado($id, $v, $ficha['status'], $contexto);
        }

        $id = $id ?? ($this->nuevoId)('stu');
        // Con matrícula activa (o contexto anual), el estado global de la ficha se conserva: lo determinan las matrículas.
        if ($anterior && ($contexto || $this->matriculas->tieneMatriculaActiva($id))) {
            $ficha['status'] = $anterior['status'];
        }
        $ficha['sex'] = Entrada::opcion(Entrada::requerido($v, 'sex'), ['F', 'M', 'No especificado']);
        $ficha['disability'] = Entrada::opcional($v, 'disability');
        $ficha['employment'] = Entrada::opcional($v, 'employment');
        $ficha['additional_info'] = Entrada::opcional($v, 'additional_info');
        $this->estudiantes->guardarFicha($id, $ficha, !$anterior);

        $domicilio = $v['address'] ?? [];
        if (!is_array($domicilio)) {
            throw new ReglaNegocioError('Domicilio no válido.');
        }
        $this->estudiantes->guardarDomicilio($id, [
            'department' => Entrada::opcional($domicilio, 'department', 120),
            'province' => Entrada::opcional($domicilio, 'province', 120),
            'district' => Entrada::opcional($domicilio, 'district', 120),
            'address' => Entrada::opcional($domicilio, 'address', 220),
        ]);

        $vinculados = $this->estudiantes->apoderadosVinculados($id);
        $validados = [];
        $vistos = [];
        foreach ($apoderados as $g) {
            $a = ReglasEstudiante::apoderado(is_array($g) ? $g : [], $vinculados, $vistos, fn() => ($this->nuevoId)('gua'));
            $vistos[] = $a['id'];
            $validados[] = $a;
        }
        $this->estudiantes->reemplazarApoderados($id, $validados);

        $actor = $this->autorizacion->actorId();
        if (!$anterior && $actor) {
            $this->estudiantes->registrarPropietario($id, $actor);
        }
        return $this->estudiantes->detalle($id, $contexto);
    }

    private function aplicarCambioDeEstado(string $id, array $v, string $nuevo, string $contexto): void
    {
        ReglasEstudiante::exigirSinReingresoPorFicha($contexto, $nuevo);
        foreach ($this->matriculas->aniosConMatriculaActiva($id) as $anioId) {
            Anio::exigir($this->anios->bloquear($anioId), false);
        }
        if ($nuevo === 'Activo') {
            return;
        }
        $efectiva = Entrada::fecha(Entrada::requerido($v, 'status_date'));
        $motivo = Entrada::requerido($v, 'status_reason', 1000);
        foreach ($this->matriculas->activasDelEstudiante($id, $contexto ?: null) as $e) {
            $finAnio = (string)($this->anios->buscar($e['year_id'])['end_date'] ?? '');
            $ultimoCambio = $this->matriculas->ultimaFechaDeCambio($e['id']);
            if (!ReglasEstudiante::bajaAplicaA($e, $efectiva, $finAnio, $ultimoCambio, (bool)$contexto)) {
                continue;
            }
            ReglasCambioSeccion::exigirSinMesCerrado($this->asistencia->fechaEnMesCerrado($e['year_id'], $e['section_id'], $efectiva));
            $this->matriculas->cambiarEstado($e['id'], 'Activo', $nuevo, $motivo, $efectiva);
        }
    }
}
