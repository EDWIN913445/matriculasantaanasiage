<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\AuditoriaPort;

// Bitácora de seguridad (security_audit) existente.
final class MysqlAuditoria implements AuditoriaPort
{
    public function __construct(private readonly \PDO $db) {}

    public function registrar(string $accion, string $detalle, ?string $usuarioId = null): void
    {
        auditEvent($this->db, $accion, $detalle, $usuarioId);
    }
}
