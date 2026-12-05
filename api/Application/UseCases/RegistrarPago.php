<?php
declare(strict_types=1);
namespace IE22627\Application\UseCases;

use IE22627\Application\Entrada;
use IE22627\Application\Ports\AnioAcademicoRepository;
use IE22627\Application\Ports\AutorizacionPort;
use IE22627\Application\Ports\MatriculaRepository;
use IE22627\Application\Ports\PagoRepository;
use IE22627\Domain\Matricula\ReglasCambioSeccion;
use IE22627\Domain\Pago\ReglasPago;
use IE22627\Domain\Shared\Anio;
use IE22627\Domain\Shared\ReglaNegocioError;

// Caso de uso: el estudiante (portal) o Secretaría reporta el método, el código de operación y el
// pagador real (nombre y relación; puede no ser el apoderado de la ficha) del pago hecho con el QR
// institucional. Son datos DECLARADOS: el pago sigue PENDIENTE hasta su verificación.
final class RegistrarPago
{
    public function __construct(
        private readonly PagoRepository $pagos,
        private readonly MatriculaRepository $matriculas,
        private readonly AnioAcademicoRepository $anios,
        private readonly AutorizacionPort $autorizacion,
        private readonly string $canal = 'Secretaria',
    ) {}

    public function ejecutar(array $v): array
    {
        $matriculaId = Entrada::requerido($v, 'enrollment_id', 64);
        $m = $this->matriculas->buscar($matriculaId);
        if (!$m) {
            throw ReglaNegocioError::noEncontrado('Matrícula no encontrada.');
        }
        Anio::exigir($this->anios->bloquear($m['year_id']));
        $m = $this->matriculas->bloquear($matriculaId);
        $this->autorizacion->asegurarAmbito($m['year_id'], $m['section_id']);
        ReglasCambioSeccion::exigirActiva($m);
        $actor = $this->autorizacion->actorId();
        $pago = $this->pagos->bloquearPorMatricula($matriculaId) ?? $this->pagos->crearPendiente($matriculaId, $actor);
        ReglasPago::exigirPendiente($pago);
        $config = ReglasPago::exigirConfiguracion($this->pagos->configuracion($m['year_id']));
        $metodo = Entrada::opcion(Entrada::requerido($v, 'method'), ReglasPago::METODOS);
        $codigo = ReglasPago::codigoOperacion($v['operation_code'] ?? '');
        ReglasPago::exigirCodigoLibre($this->pagos->codigoUsado($codigo, $pago['id']));
        $importe = ReglasPago::importe($config['amount']);
        $pagador = ReglasPago::pagadorDeclarado($v, $this->pagos->apoderadosDeMatricula($matriculaId));
        $accion = empty($pago['operation_code']) ? 'REGISTRADO' : 'MODIFICADO';
        $this->pagos->registrarOperacion($pago['id'], $metodo, $codigo, $importe, $actor, $pagador, $this->canal);
        $detalle = $metodo . ' · operación ' . $codigo . ' · S/ ' . $importe . ' · pagador declarado: ' . $pagador['payer_name'] . ' (' . $pagador['payer_relationship'] . ') · reportado por ' . $this->canal;
        if ($accion === 'MODIFICADO') {
            $detalle .= ' (antes: ' . $pago['method'] . ' · ' . $pago['operation_code'] . ')';
        }
        if ($pago['status'] === ReglasPago::FALLIDO) {
            $detalle .= ' · nueva operación tras el pago fallido; vuelve a PENDIENTE';
        }
        $this->pagos->registrarEvento($pago['id'], $accion, $actor, $detalle);
        return $this->pagos->detalle($pago['id']);
    }
}
