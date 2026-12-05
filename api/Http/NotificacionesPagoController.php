<?php
declare(strict_types=1);
namespace IE22627\Http;

// Adaptador HTTP de las notificaciones de una pasarela de pagos (confirmación automática).
// Desactivado mientras no exista IE22627_PAYMENT_WEBHOOK_SECRET (mínimo 32 caracteres), que entrega
// el proveedor contratado. Autenticidad: firma HMAC-SHA256 en hexadecimal de "<timestamp>.<cuerpo>"
// en la cabecera X-Webhook-Signature y la hora Unix en X-Webhook-Timestamp (máximo 300 s de desfase).
// El formato del cuerpo es el normalizado del sistema; el adaptador del proveedor elegido (Culqi,
// Izipay, Niubiz, Mercado Pago u otro) debe traducir su evento a este formato y su firma a esta regla.
final class NotificacionesPagoController
{
    public const TOLERANCIA_SEGUNDOS = 300;
    public const CUERPO_MAXIMO = 65536;

    public static function secreto(): ?string
    {
        $s = (string)(getenv('IE22627_PAYMENT_WEBHOOK_SECRET') ?: '');
        return strlen($s) >= 32 ? $s : null;
    }

    public static function proveedor(): string
    {
        $p = (string)(getenv('IE22627_PAYMENT_PROVIDER') ?: 'pasarela');
        return preg_match('/^[a-z0-9_-]{2,40}$/', $p) ? $p : 'pasarela';
    }

    public static function firma(string $secreto, string $timestamp, string $cuerpo): string
    {
        return hash_hmac('sha256', $timestamp . '.' . $cuerpo, $secreto);
    }

    // $cabeceras: X-Webhook-Timestamp y X-Webhook-Signature (claves en minúsculas).
    public static function recibir(\PDO $db, array $cabeceras, string $cuerpo, int $ahora): array
    {
        $secreto = self::secreto();
        if ($secreto === null) {
            fail('La confirmación automática no está configurada: falta la credencial de la pasarela. Use el registro y la verificación manual.', 503);
        }
        if (strlen($cuerpo) > self::CUERPO_MAXIMO) {
            fail('Notificación demasiado grande.', 413);
        }
        $timestamp = (string)($cabeceras['x-webhook-timestamp'] ?? '');
        $firma = strtolower((string)($cabeceras['x-webhook-signature'] ?? ''));
        $proveedor = self::proveedor();
        if (!ctype_digit($timestamp) || abs($ahora - (int)$timestamp) > self::TOLERANCIA_SEGUNDOS || !hash_equals(self::firma($secreto, $timestamp, $cuerpo), $firma)) {
            // Sin datos del cuerpo: solo el intento rechazado, para la bitácora de seguridad.
            run($db, 'INSERT INTO security_audit(actor_id,action,target_id) VALUES(NULL,?,?)', ['payment-webhook.firma-rechazada', substr(hash('sha256', $cuerpo), 0, 64)]);
            fail('Firma o vigencia de la notificación no válida.', 401);
        }
        $datos = json_decode($cuerpo, true);
        if (!is_array($datos)) {
            fail('La notificación no contiene JSON válido.', 400);
        }
        return ErroresHttp::ejecutar(fn() => unidadDeTrabajoMysql($db)->ejecutar(
            fn() => componerProcesarNotificacionPago($db)->ejecutar($proveedor, $datos, hash('sha256', $cuerpo))
        ));
    }
}
