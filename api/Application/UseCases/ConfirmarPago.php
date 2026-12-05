<?php
declare(strict_types=1);
namespace IE22627\Application\UseCases;

use IE22627\Application\Entrada;
use IE22627\Application\Ports\AnioAcademicoRepository;
use IE22627\Application\Ports\AutorizacionPort;
use IE22627\Application\Ports\MatriculaRepository;
use IE22627\Application\Ports\PagoRepository;
use IE22627\Domain\Pago\ReglasPago;
use IE22627\Domain\Shared\Anio;
use IE22627\Domain\Shared\ReglaNegocioError;

// Caso de uso: el personal autorizado confirma un pago verificado o anula una confirmación
// (con motivo). Cada acción queda en la auditoría del pago.
final class ConfirmarPago
{
    public function __construct(
        private readonly PagoRepository $pagos,
        private readonly MatriculaRepository $matriculas,
        private readonly AnioAcademicoRepository $anios,
        private readonly AutorizacionPort $autorizacion,
    ) {}

    public function ejecutar(array $v, string $actorId): array
    {
        $matriculaId = Entrada::requerido($v, 'enrollment_id', 64);
        $m = $this->matriculas->buscar($matriculaId);
        if (!$m) {
            throw ReglaNegocioError::noEncontrado('Matrícula no encontrada.');
        }
        Anio::exigir($this->anios->bloquear($m['year_id']));
        $this->autorizacion->asegurarAmbito($m['year_id'], $m['section_id']);
        $pago = ReglasPago::exigirExistente($this->pagos->bloquearPorMatricula($matriculaId));
        $accion = Entrada::opcion(Entrada::requerido($v, 'action'), ['confirm', 'annul']);
        if ($accion === 'confirm') {
            ReglasPago::exigirPendiente($pago);
            ReglasPago::exigirRegistrado($pago);
            $this->pagos->confirmar($pago['id'], $actorId);
            $this->pagos->registrarEvento($pago['id'], 'CONFIRMADO', $actorId, 'Verificado: ' . $pago['method'] . ' · operación ' . $pago['operation_code']);
        } else {
            ReglasPago::exigirConfirmadoParaAnular($pago);
            $motivo = Entrada::requerido($v, 'reason', 500);
            $this->pagos->anularConfirmacion($pago['id']);
            $this->pagos->registrarEvento($pago['id'], 'ANULADO', $actorId, 'Confirmación anulada: ' . $motivo);
        }
        return $this->pagos->detalle($pago['id']);
    }
}
