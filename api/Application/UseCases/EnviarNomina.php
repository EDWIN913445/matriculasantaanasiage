<?php
declare(strict_types=1);
namespace IE22627\Application\UseCases;

use IE22627\Application\Entrada;
use IE22627\Application\Ports\AuditoriaPort;
use IE22627\Application\Ports\AutorizacionPort;
use IE22627\Application\Ports\NominaRepository;
use IE22627\Domain\Nomina\ReglasNomina;
use IE22627\Domain\Shared\ReglaNegocioError;

// Caso de uso: enviar internamente la versión exacta consultada. Idempotente. Requiere transacción externa.
final class EnviarNomina
{
    public function __construct(
        private readonly NominaRepository $nominas,
        private readonly AutorizacionPort $autorizacion,
        private readonly AuditoriaPort $auditoria,
    ) {}

    public function ejecutar(array $v, string $actorId): array
    {
        $id = Entrada::requerido($v, 'payroll_id', 64);
        $nomina = $this->nominas->bloquear($id);
        if (!$nomina) {
            throw ReglaNegocioError::noEncontrado('Nómina no encontrada.');
        }
        $this->autorizacion->asegurarAmbito($nomina['year_id'], $nomina['section_id']);
        ReglasNomina::exigirVersionEnviada($v['version'] ?? 0, $nomina);
        $this->nominas->registrarEnvio($id, $actorId);
        $this->auditoria->registrar('payroll.sent', $id, $actorId);
        return $this->nominas->detalle($id);
    }
}
