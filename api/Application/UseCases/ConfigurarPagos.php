<?php
declare(strict_types=1);
namespace IE22627\Application\UseCases;

use IE22627\Application\Entrada;
use IE22627\Application\Ports\AnioAcademicoRepository;
use IE22627\Application\Ports\AuditoriaPort;
use IE22627\Application\Ports\PagoRepository;
use IE22627\Domain\Pago\ReglasPago;
use IE22627\Domain\Shared\Anio;
use IE22627\Domain\Shared\ReglaNegocioError;

// Caso de uso: Administración configura por año el importe de matrícula, el QR institucional
// y la fecha de inicio de clases. No hay valores por defecto: los define la institución.
final class ConfigurarPagos
{
    public function __construct(
        private readonly PagoRepository $pagos,
        private readonly AnioAcademicoRepository $anios,
        private readonly AuditoriaPort $auditoria,
    ) {}

    public function ejecutar(array $v, string $actorId): array
    {
        $anioId = Entrada::requerido($v, 'year_id', 64);
        $anio = Anio::exigir($this->anios->bloquear($anioId), false);
        $actual = $this->pagos->configuracion($anioId);
        $qr = isset($v['qr_image']) && $v['qr_image'] !== '' ? ReglasPago::imagenQr($v['qr_image']) : ($actual['qr_image'] ?? null);
        $config = [
            'amount' => ReglasPago::importe($v['amount'] ?? ''),
            'qr_image' => $qr,
            'account_label' => Entrada::opcional($v, 'account_label', 160),
            'instructions' => Entrada::opcional($v, 'instructions', 500),
        ];
        if ($config['qr_image'] === null) {
            throw new ReglaNegocioError('Suba la imagen del QR institucional.');
        }
        $inicio = Entrada::opcional($v, 'classes_start_date', 10);
        if ($inicio !== '') {
            $inicio = Entrada::fecha($inicio);
            if ($inicio < $anio['start_date'] || $inicio > $anio['end_date']) {
                throw new ReglaNegocioError('La fecha de inicio de clases debe estar dentro del año escolar.');
            }
        }
        $this->pagos->guardarConfiguracion($anioId, $config, $actorId);
        $this->anios->guardarInicioDeClases($anioId, $inicio !== '' ? $inicio : null);
        $this->auditoria->registrar('payment-settings.saved', $anioId, $actorId);
        return $this->pagos->configuracion($anioId) ?? [];
    }
}
