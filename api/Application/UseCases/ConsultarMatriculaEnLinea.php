<?php
declare(strict_types=1);
namespace IE22627\Application\UseCases;

use IE22627\Application\Ports\CuentaEstudianteRepository;
use IE22627\Application\Ports\InscripcionRepository;
use IE22627\Application\Ports\OfertaRepository;
use IE22627\Application\Ports\PagoRepository;
use IE22627\Application\Ports\TurnoRepository;
use IE22627\Domain\Pago\ReglasPago;
use IE22627\Domain\Shared\Anio;
use IE22627\Domain\Shared\ReglaNegocioError;

// Caso de uso de lectura (Fases 3 a 5): estado de la matrícula en línea para el portal del
// estudiante y para Secretaría: pago y QR, turno, cursos ofertados e inscritos, y horario.
final class ConsultarMatriculaEnLinea
{
    /** @var callable():string */
    private $hoy;

    public function __construct(
        private readonly CuentaEstudianteRepository $cuentas,
        private readonly PagoRepository $pagos,
        private readonly TurnoRepository $turnos,
        private readonly OfertaRepository $ofertas,
        private readonly InscripcionRepository $inscripciones,
        callable $hoy,
    ) {
        $this->hoy = $hoy;
    }

    public function ejecutar(string $matriculaId): array
    {
        $m = $this->cuentas->resumenMatricula($matriculaId);
        if (!$m) {
            throw ReglaNegocioError::noEncontrado('Matrícula no encontrada.');
        }
        $pago = $this->pagos->buscarPorMatricula($matriculaId);
        $config = $this->pagos->configuracion($m['year_id']);
        $confirmado = $pago && $pago['status'] === ReglasPago::CONFIRMADO;
        $inicio = Anio::inicioDeClases($m);
        $ofertas = InscribirCursos::ofertasIndexadas($this->ofertas->cursosConBloques($m['year_id'], $m['section_id']));
        $inscritos = $this->inscripciones->inscritasDeMatricula($matriculaId);
        $horario = [];
        foreach ($inscritos as $cid) {
            foreach ($ofertas[$cid]['blocks'] ?? [] as $b) {
                $horario[] = [...$b, 'course_name' => $ofertas[$cid]['course_name']];
            }
        }
        usort($horario, fn($a, $b) => [(int)$a['weekday'], $a['start_time']] <=> [(int)$b['weekday'], $b['start_time']]);
        $activa = $m['status'] === 'Activo' && $m['year_status'] === 'Activo';
        $shift = $this->turnos->turnoDeSeccion($m['year_id'], $m['section_id']);
        $chosen = $shift && $this->turnos->eleccionConfirmada($matriculaId, $m['section_id'], $shift['id']);
        $manual = $this->turnos->hayCambiosManuales($matriculaId);
        return [
            'shift_confirmed' => $chosen,
            'enrollment' => $m,
            'payment' => $pago ? $this->pagos->detalle($pago['id']) : null,
            'settings' => $config ? [
                'amount' => $config['amount'], 'qr_image' => $config['qr_image'], 'account_label' => $config['account_label'],
                'instructions' => $config['instructions'], 'configured' => $config['amount'] !== null && !empty($config['qr_image']),
            ] : ['configured' => false],
            // Apoderados de la ficha (solo id, nombre y relación) para declarar quién pagó.
            'guardians' => $this->pagos->apoderadosDeMatricula($matriculaId),
            'classes_start_date' => $inicio,
            'shift' => $this->turnos->turnoDeSeccion($m['year_id'], $m['section_id']),
            'shifts' => $this->turnos->turnosDelGrado($m['year_id'], $m['grade_id']),
            'can_choose_shift' => $activa && $confirmado && ($this->hoy)() < $inicio && !$manual,
            // Tras un cambio manual, el personal autorizado confirma el turno de la sección vigente.
            'manual_change' => $manual,
            'can_confirm_current_shift' => $activa && $confirmado && $manual && $shift !== null && !$chosen,
            'can_register_courses' => $activa && $confirmado && $chosen,
            'offering' => array_values($ofertas),
            'registered' => $inscritos,
            'schedule' => $horario,
        ];
    }
}
