<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

// Puerto de pagos de matrícula: un pago por matrícula con referencia única, pagador declarado,
// verificación (manual o por pasarela), configuración anual, bitácora y notificaciones de pasarela.
interface PagoRepository
{
    public function buscarPorMatricula(string $matriculaId): ?array;
    public function bloquearPorMatricula(string $matriculaId): ?array;
    // Crea el pago PENDIENTE con su referencia única (MAT-AAAA-XXXXXXXX).
    public function crearPendiente(string $matriculaId, ?string $actorId): array;
    // Apoderados de la ficha del estudiante de la matrícula: [id, name, relationship].
    public function apoderadosDeMatricula(string $matriculaId): array;
    // $pagador: payer_name, payer_relationship, payer_guardian_id. $canal: Secretaria o Portal.
    public function registrarOperacion(string $pagoId, string $metodo, string $codigo, string $importe, ?string $actorId, array $pagador, string $canal): void;
    // $verificacion: verified_payer_name, verified_amount, verification_note.
    public function confirmar(string $pagoId, string $actorId, array $verificacion): void;
    // Devuelve el pago a PENDIENTE y borra los datos de confirmación y verificación.
    public function anularConfirmacion(string $pagoId): void;
    // FALLIDO con motivo (limpia la confirmación si la había) y vuelta a PENDIENTE conservando la operación.
    public function marcarFallido(string $pagoId, string $actorId, string $motivo): void;
    public function reabrir(string $pagoId): void;
    public function codigoUsado(string $codigo, string $excluirPagoId): bool;
    public function registrarEvento(string $pagoId, string $accion, ?string $actorId, string $detalle, string $resultado = 'EXITO'): void;
    public function configuracion(string $anioId): ?array;
    public function guardarConfiguracion(string $anioId, array $config, string $actorId): void;
    public function detalle(string $pagoId): array;

    // ---- Notificaciones de pasarela (idempotentes por proveedor + id de evento)
    public function bloquearPorReferencia(string $referencia): ?array;
    // Registra la notificación recibida. Devuelve su id o null si el evento ya fue recibido antes
    // (en ese caso incrementa el contador de recepciones y no se vuelve a procesar).
    public function registrarNotificacion(string $proveedor, array $notificacion, string $hashCuerpo): ?int;
    public function cerrarNotificacion(int $id, string $resultado, string $detalle, ?string $pagoId): void;
    // Confirma por pasarela: verificación 'Pasarela', importe y pagador informados por el proveedor.
    public function confirmarPorPasarela(string $pagoId, string $proveedor, array $notificacion): void;
}
