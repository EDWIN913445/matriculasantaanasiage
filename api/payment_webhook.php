<?php
declare(strict_types=1);
// Punto de entrada de las notificaciones de la pasarela de pagos (sin sesión ni CSRF: se autentica
// por firma HMAC). Responde 200 a notificaciones procesadas o repetidas para que el proveedor no
// reintente; 401 a firmas no válidas; 503 mientras la integración no esté configurada.
require_once __DIR__ . '/domain.php';
header('Cache-Control: no-store');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        fail('Método no permitido.', 405);
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    if (getenv('IE22627_ENV') === 'production' && !$https) {
        fail('Se requiere una conexión HTTPS.', 403);
    }
    $cuerpo = (string)file_get_contents('php://input', false, null, 0, \IE22627\Http\NotificacionesPagoController::CUERPO_MAXIMO + 1);
    $cabeceras = [
        'x-webhook-timestamp' => $_SERVER['HTTP_X_WEBHOOK_TIMESTAMP'] ?? '',
        'x-webhook-signature' => $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '',
    ];
    jsonResponse(\IE22627\Http\NotificacionesPagoController::recibir(db(), $cabeceras, $cuerpo, time()));
} catch (DomainError $e) {
    jsonResponse(['error' => $e->getMessage()], $e->status);
} catch (Throwable $e) {
    error_log($e->__toString());
    jsonResponse(['error' => 'No se pudo procesar la notificación.'], 500);
}
