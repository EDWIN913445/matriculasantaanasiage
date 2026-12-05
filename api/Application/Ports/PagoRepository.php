<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

// Puerto de pagos de matrícula (Fase 3): un pago por matrícula, configuración anual y auditoría.
interface PagoRepository
{
    public function buscarPorMatricula(string $matriculaId): ?array;
    public function bloquearPorMatricula(string $matriculaId): ?array;
    public function crearPendiente(string $matriculaId, ?string $actorId): array;
    public function registrarOperacion(string $pagoId, string $metodo, string $codigo, string $importe, ?string $actorId): void;
    public function confirmar(string $pagoId, string $actorId): void;
    // Devuelve el pago a PENDIENTE y borra los datos de confirmación.
    public function anularConfirmacion(string $pagoId): void;
    public function codigoUsado(string $codigo, string $excluirPagoId): bool;
    public function registrarEvento(string $pagoId, string $accion, ?string $actorId, string $detalle): void;
    public function configuracion(string $anioId): ?array;
    public function guardarConfiguracion(string $anioId, array $config, string $actorId): void;
    public function detalle(string $pagoId): array;
}