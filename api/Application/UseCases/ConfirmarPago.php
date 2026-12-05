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
// (con motivo). Al confirmar anota lo VERIFICADO (nombre del pagador e importe vistos en la
// operación), separado de lo declarado. También marca un pago como FALLIDO (con motivo) o lo
// devuelve a PENDIENTE. Cada acción queda en la auditoría del pago.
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
        $accion = Entrada::opcion(Entrada::requerido($v, 'action'), ['confirm', 'annul', 'fail', 'reopen']);
        if ($accion === 'confirm') {
            ReglasPago::exigirConfirmable($pago);
            ReglasPago::exigirRegistrado($pago);
            if (($v['reviewed_operation_code'] ?? null) !== $pago['operation_code'] ||
                ($v['reviewed_method'] ?? null) !== $pago['method']) {
                throw ReglaNegocioError::conflicto('La operación por confirmar no coincide con la registrada. Actualice el detalle y verifique la operación de nuevo.');
            }
            $verificacion = ReglasPago::verificacionManual($v, $pago);
            $this->pagos->confirmar($pago['id'], $actorId, $verificacion);
            $this->pagos->registrarEvento($pago['id'], 'CONFIRMADO', $actorId, 'Verificación manual: ' . $pago['method'] . ' · operación ' . $pago['operation_code'] . ' · pagador verificado: ' . $verificacion['verified_payer_name'] . ' · S/ ' . $verificacion['verified_amount'] . ($verificacion['verification_note'] !== '' ? ' · ' . $verificacion['verification_note'] : ''));
        } elseif ($accion === 'fail') {
            ReglasPago::exigirMarcableFallido($pago);
            $motivo = ReglasPago::motivo($v['reason'] ?? null, 'Indique el motivo por el que el pago es fallido (5 a 300 caracteres).');
            $this->pagos->marcarFallido($pago['id'], $actorId, $motivo);
            $this->pagos->registrarEvento($pago['id'], 'FALLIDO', $actorId, 'Pago fallido' . ($pago['status'] === ReglasPago::CONFIRMADO ? ' (se retira la confirmación)' : '') . ': ' . $motivo . ($pago['operation_code'] ? ' · operación ' . $pago['method'] . ' ' . $pago['operation_code'] : ''));
        } elseif ($accion === 'reopen') {
            ReglasPago::exigirFallido($pago);
            $motivo = ReglasPago::motivo($v['reason'] ?? null, 'Indique por qué el pago vuelve a pendiente (5 a 300 caracteres).');
            $this->pagos->reabrir($pago['id']);
            $this->pagos->registrarEvento($pago['id'], 'REABIERTO', $actorId, 'Vuelve a pendiente: ' . $motivo);
        } else {
            ReglasPago::exigirConfirmadoParaAnular($pago);
            $motivo = Entrada::requerido($v, 'reason', 500);
            $this->pagos->anularConfirmacion($pago['id']);
            $this->pagos->registrarEvento($pago['id'], 'ANULADO', $actorId, 'Confirmación anulada: ' . $motivo);
        }
        return $this->pagos->detalle($pago['id']);
    }
}
