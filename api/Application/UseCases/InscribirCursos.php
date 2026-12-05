<?php
declare(strict_types=1);
namespace IE22627\Application\UseCases;

use IE22627\Application\Entrada;
use IE22627\Application\Ports\AnioAcademicoRepository;
use IE22627\Application\Ports\AutorizacionPort;
use IE22627\Application\Ports\InscripcionRepository;
use IE22627\Application\Ports\MatriculaRepository;
use IE22627\Application\Ports\OfertaRepository;
use IE22627\Application\Ports\PagoRepository;
use IE22627\Application\Ports\TurnoRepository;
use IE22627\Domain\Inscripcion\ReglasInscripcion;
use IE22627\Domain\Matricula\ReglasCambioSeccion;
use IE22627\Domain\Pago\ReglasPago;
use IE22627\Domain\Shared\Anio;
use IE22627\Domain\Shared\ReglaNegocioError;

// Caso de uso (Fase 5): inscribir la matrícula en cursos ofertados a su grado, sección, turno y año.
// Sustituye la selección completa de forma atómica. Requiere transacción externa.
final class InscribirCursos
{
    public function __construct(
        private readonly MatriculaRepository $matriculas,
        private readonly AnioAcademicoRepository $anios,
        private readonly PagoRepository $pagos,
        private readonly TurnoRepository $turnos,
        private readonly OfertaRepository $ofertas,
        private readonly InscripcionRepository $inscripciones,
        private readonly AutorizacionPort $autorizacion,
    ) {}

    public function ejecutar(array $v): array
    {
        $id = Entrada::requerido($v, 'enrollment_id', 64);
        $m = $this->matriculas->buscar($id);
        if (!$m) {
            throw ReglaNegocioError::noEncontrado('Matrícula no encontrada.');
        }
        Anio::exigir($this->anios->bloquear($m['year_id']));
        $m = $this->matriculas->bloquear($id);
        $this->autorizacion->asegurarAmbito($m['year_id'], $m['section_id']);
        ReglasCambioSeccion::exigirActiva($m);
        ReglasPago::exigirConfirmado($this->pagos->buscarPorMatricula($id));
        $turno = $this->turnos->turnoDeSeccion($m['year_id'], $m['section_id']);
        if (!$turno || !$this->turnos->eleccionConfirmada($id, $m['section_id'], $turno['id'])) {
            throw ReglaNegocioError::conflicto('La sección aún no tiene turno asignado. Elija primero su turno.');
        }
        $seleccion = ReglasInscripcion::seleccion($v['course_ids'] ?? null);
        $ofertas = self::ofertasIndexadas($this->ofertas->cursosConBloques($m['year_id'], $m['section_id']));
        ReglasInscripcion::exigirOfertados($seleccion, $ofertas);
        ReglasInscripcion::exigirSinCruces($seleccion, $ofertas);
        $this->inscripciones->reemplazarInscripciones($id, $seleccion, $this->autorizacion->actorId());
        return ['course_ids' => $this->inscripciones->inscritasDeMatricula($id)];
    }

    // Cursos de la sección indexados por id, con disponibilidad calculada por el dominio.
    public static function ofertasIndexadas(array $cursos): array
    {
        $ofertas = [];
        foreach ($cursos as $c) {
            [$disponible, $motivo] = ReglasInscripcion::disponibilidad($c, $c['blocks']);
            $ofertas[$c['id']] = [...$c, 'available' => $disponible, 'reason' => $motivo];
        }
        return $ofertas;
    }
}
