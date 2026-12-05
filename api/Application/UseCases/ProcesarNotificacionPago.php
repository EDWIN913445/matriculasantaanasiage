<?php
declare(strict_types=1);
namespace IE22627\Application\UseCases;

use IE22627\Application\Ports\MatriculaRepository;
use IE22627\Application\Ports\PagoRepository;
use IE22627\Domain\Pago\ReglasPago;

// Caso de uso: procesar la notificación de una pasarela de pagos (confirmación automática).
// La autenticidad (firma HMAC y vigencia) se valida antes, en el adaptador HTTP. Aquí se aplica:
// - idempotencia por proveedor + id de evento (una repetición no vuelve a procesarse);
// - correspondencia de la referencia única con un pago y una matrícula activa;
// - importe y moneda iguales a los del pago o de la configuración del año;
// - bitácora de cada notificación con su resultado. Requiere transacción externa.
final class ProcesarNotificacionPago
{
    public function __construct(
        private readonly PagoRepository $pagos,
        private readonly MatriculaRepository $matriculas,
    ) {}

    public function ejecutar(string $proveedor, array $cuerpo, string $hashCuerpo): array
    {
        $n = ReglasPago::notificacion($cuerpo);
        $notificacionId = $this->pagos->registrarNotificacion($proveedor, $n, $hashCuerpo);
        if ($notificacionId === null) {
            return ['outcome' => 'DUPLICADO', 'event_id' => $n['event_id']];
        }
        $pago = $n['reference'] ? $this->pagos->bloquearPorReferencia($n['reference']) : null;
        $matricula = $pago ? $this->matriculas->bloquear($pago['enrollment_id']) : null;
        $config = $matricula ? $this->pagos->configuracion($matricula['year_id']) : null;
        [$resultado, $detalle] = ReglasPago::evaluarNotificacion($n, $pago, $matricula, $config);
        if ($resultado === 'CONFIRMAR' && $n['operation_code'] && $this->pagos->codigoUsado($n['operation_code'], $pago['id'])) {
            [$resultado, $detalle] = ['RECHAZADO_DUPLICIDAD', 'El código de operación ' . $n['operation_code'] . ' ya pertenece a otro pago.'];
        }
        if ($resultado === 'CONFIRMAR') {
            $this->pagos->confirmarPorPasarela($pago['id'], $proveedor, $n);
            $this->pagos->registrarEvento($pago['id'], 'CONFIRMADO', null, 'Verificación por pasarela ' . $proveedor . ' · evento ' . $n['event_id'] . ' · S/ ' . $n['amount'] . ($n['payer_name'] ? ' · pagador informado por la pasarela: ' . $n['payer_name'] : ''));
            $resultado = 'CONFIRMADO';
        } elseif ($pago && $resultado !== 'YA_CONFIRMADO' && $resultado !== 'IGNORADO') {
            $this->pagos->registrarEvento($pago['id'], 'NOTIFICACION', null, $proveedor . ' · evento ' . $n['event_id'] . ' · ' . $detalle, 'RECHAZO');
        }
        $this->pagos->cerrarNotificacion($notificacionId, $resultado, $detalle, $pago['id'] ?? null);
        return ['outcome' => $resultado, 'event_id' => $n['event_id'], 'detail' => $detalle];
    }
}
