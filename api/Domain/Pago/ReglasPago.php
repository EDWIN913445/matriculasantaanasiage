<?php
declare(strict_types=1);
namespace IE22627\Domain\Pago;

use IE22627\Domain\Shared\ReglaNegocioError;

// Reglas del pago de matrícula por QR institucional (Yape/Plin) con confirmación manual.
// El sistema no procesa cobros: solo registra el código de operación que informa el pagador
// y la confirmación del personal autorizado después de verificarlo.
final class ReglasPago
{
    public const METODOS = ['Yape', 'Plin'];
    public const PENDIENTE = 'PENDIENTE';
    public const CONFIRMADO = 'CONFIRMADO';
    private const QR_MAXIMO = 716800; // 700 KiB en data URL

    // Importe configurado por Administración. No hay importe por defecto.
    public static function importe(mixed $valor): string
    {
        if (!is_numeric($valor) || !preg_match('/^\d{1,5}(\.\d{1,2})?$/', (string)$valor) || (float)$valor <= 0) {
            throw new ReglaNegocioError('Ingrese un importe mayor que cero, con hasta dos decimales.');
        }
        return number_format((float)$valor, 2, '.', '');
    }

    // Imagen del QR institucional subida por Administración (PNG, JPEG o WEBP en data URL).
    public static function imagenQr(mixed $valor): string
    {
        if (!is_string($valor) || strlen($valor) > self::QR_MAXIMO || !preg_match('#^data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/]+=*$#', $valor)) {
            throw new ReglaNegocioError('Suba la imagen del QR institucional en PNG, JPEG o WEBP de hasta 500 KB.');
        }
        return $valor;
    }

    public static function codigoOperacion(mixed $valor): string
    {
        $codigo = strtoupper(trim(is_string($valor) ? $valor : ''));
        if (!preg_match('/^[A-Z0-9-]{4,40}$/', $codigo)) {
            throw new ReglaNegocioError('El código de operación debe tener entre 4 y 40 letras, números o guiones.');
        }
        return $codigo;
    }

    // Antes de registrar un pago, el año debe tener importe y QR configurados por Administración.
    public static function exigirConfiguracion(?array $config): array
    {
        if (!$config || $config['amount'] === null || $config['amount'] === '' || empty($config['qr_image'])) {
            throw ReglaNegocioError::conflicto('Administración aún no configuró el importe y el QR institucional de este año.');
        }
        return $config;
    }

    public static function exigirExistente(?array $pago): array
    {
        if (!$pago) {
            throw ReglaNegocioError::noEncontrado('Pago de matrícula no encontrado.');
        }
        return $pago;
    }

    public static function exigirPendiente(array $pago): void
    {
        if ($pago['status'] !== self::PENDIENTE) {
            throw ReglaNegocioError::conflicto('El pago ya está confirmado. Solo el personal autorizado puede anular la confirmación.');
        }
    }

    public static function exigirRegistrado(array $pago): void
    {
        if (empty($pago['operation_code']) || empty($pago['method'])) {
            throw ReglaNegocioError::conflicto('Registre primero el método y el código de operación.');
        }
    }

    public static function exigirCodigoLibre(bool $usado): void
    {
        if ($usado) {
            throw ReglaNegocioError::conflicto('El código de operación ya fue registrado en otro pago.');
        }
    }

    // Elegir turno, inscribirse a cursos y descargar el horario exigen el pago confirmado.
    public static function exigirConfirmado(?array $pago): void
    {
        if (!$pago || $pago['status'] !== self::CONFIRMADO) {
            throw ReglaNegocioError::conflicto('El pago de la matrícula aún no está confirmado.');
        }
    }

    public static function exigirConfirmadoParaAnular(array $pago): void
    {
        if ($pago['status'] !== self::CONFIRMADO) {
            throw ReglaNegocioError::conflicto('Solo se puede anular un pago confirmado.');
        }
    }
}
