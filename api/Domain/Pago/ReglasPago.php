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
    // Operación que el personal no pudo verificar (código inexistente, importe distinto, etc.).
    // La matrícula sigue vigente, pero turno y cursos siguen exigiendo el pago CONFIRMADO.
    public const FALLIDO = 'FALLIDO';
    public const ESTADOS = [self::PENDIENTE, self::CONFIRMADO, self::FALLIDO];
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

    // Registrar o corregir la operación, o confirmarla, solo mientras el pago no esté confirmado.
    // Un pago FALLIDO admite una operación nueva, que lo devuelve a PENDIENTE.
    public static function exigirPendiente(array $pago): void
    {
        if (!in_array($pago['status'], [self::PENDIENTE, self::FALLIDO], true)) {
            throw ReglaNegocioError::conflicto('El pago ya está confirmado. Solo el personal autorizado puede anular la confirmación.');
        }
    }

    // Confirmar solo un pago PENDIENTE: uno FALLIDO vuelve antes a pendiente (o recibe una operación nueva).
    public static function exigirConfirmable(array $pago): void
    {
        self::exigirPendiente($pago);
        if ($pago['status'] === self::FALLIDO) {
            throw ReglaNegocioError::conflicto('El pago está marcado como fallido. Devuélvalo a pendiente o registre una operación nueva antes de confirmarlo.');
        }
    }

    // Marcar como fallido: un pago pendiente con operación registrada, o uno confirmado cuya
    // operación resultó inválida. El motivo es obligatorio y queda en la bitácora.
    public static function exigirMarcableFallido(array $pago): void
    {
        if ($pago['status'] === self::FALLIDO) {
            throw ReglaNegocioError::conflicto('El pago ya está marcado como fallido.');
        }
        if ($pago['status'] === self::PENDIENTE && (empty($pago['operation_code']) || empty($pago['method']))) {
            throw ReglaNegocioError::conflicto('Solo se marca como fallido un pago con una operación registrada. Este pago aún no tiene operación: déjelo pendiente.');
        }
    }

    public static function exigirFallido(array $pago): void
    {
        if ($pago['status'] !== self::FALLIDO) {
            throw ReglaNegocioError::conflicto('Solo un pago fallido puede volver a pendiente.');
        }
    }

    public static function motivo(mixed $valor, string $mensaje): string
    {
        $motivo = is_string($valor) ? trim(preg_replace('/\s+/u', ' ', $valor)) : '';
        if (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 300) {
            throw new ReglaNegocioError($mensaje);
        }
        return $motivo;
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

    // ---- Pagador declarado (lo que informa quien reporta) y verificación (lo que comprueba el colegio)

    // Relación del pagador real con el estudiante. El apoderado de la ficha puede no ser quien pagó.
    public const RELACION_APODERADO = 'Apoderado de la ficha';
    public const RELACIONES = [self::RELACION_APODERADO, 'Padre', 'Madre', 'Otro familiar', 'Estudiante', 'Otra persona'];
    public const CANALES = ['Secretaria', 'Portal', 'Pasarela'];

    // Datos mínimos del pagador declarado: nombre y relación. Si es un apoderado de la ficha, se
    // vincula por id y el nombre se toma de la ficha. No se piden documento, teléfono ni cuenta.
    // $apoderados: apoderados de la ficha del estudiante [id, name].
    public static function pagadorDeclarado(array $v, array $apoderados): array
    {
        $relacion = is_string($v['payer_relationship'] ?? null) ? trim($v['payer_relationship']) : '';
        if (!in_array($relacion, self::RELACIONES, true)) {
            throw new ReglaNegocioError('Indique quién realizó el pago: ' . implode(', ', self::RELACIONES) . '.');
        }
        if ($relacion === self::RELACION_APODERADO) {
            $id = is_string($v['payer_guardian_id'] ?? null) ? $v['payer_guardian_id'] : '';
            foreach ($apoderados as $a) {
                if ($a['id'] === $id) {
                    return ['payer_name' => $a['name'], 'payer_relationship' => $relacion, 'payer_guardian_id' => $id];
                }
            }
            throw new ReglaNegocioError('Seleccione un apoderado registrado en la ficha del estudiante.');
        }
        return ['payer_name' => self::nombrePersona($v['payer_name'] ?? null, 'Ingrese los nombres y apellidos de quien pagó (2 a 160 caracteres).'), 'payer_relationship' => $relacion, 'payer_guardian_id' => null];
    }

    public static function nombrePersona(mixed $valor, string $mensaje): string
    {
        $nombre = is_string($valor) ? trim(preg_replace('/\s+/u', ' ', $valor)) : '';
        if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 160 || !preg_match("/^[\\p{L}\\p{M} .'\\-]+$/u", $nombre)) {
            throw new ReglaNegocioError($mensaje);
        }
        return $nombre;
    }

    // Verificación manual: el personal anota el nombre del pagador y el importe que ve en la app o en el
    // estado de cuenta. El importe verificado debe coincidir con el importe del pago.
    public static function verificacionManual(array $v, array $pago): array
    {
        $nombre = self::nombrePersona($v['verified_payer_name'] ?? null, 'Anote el nombre del pagador tal como aparece en la operación verificada.');
        $importe = self::importe($v['verified_amount'] ?? null);
        if ($importe !== number_format((float)$pago['amount'], 2, '.', '')) {
            throw ReglaNegocioError::conflicto('El importe verificado (S/ ' . $importe . ') no coincide con el importe del pago (S/ ' . $pago['amount'] . '). No confirme el pago.');
        }
        $nota = is_string($v['verification_note'] ?? null) ? trim($v['verification_note']) : '';
        if (mb_strlen($nota) > 300) {
            throw new ReglaNegocioError('La observación de la verificación admite hasta 300 caracteres.');
        }
        return ['verified_payer_name' => $nombre, 'verified_amount' => $importe, 'verification_note' => $nota];
    }

    // Referencia única del pago, para el mensaje de Yape o la orden de una pasarela.
    public static function referencia(string $anio, string $aleatorio): string
    {
        return 'MAT-' . preg_replace('/\D/', '', $anio) . '-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $aleatorio), 0, 8));
    }

    // ---- Notificaciones de una pasarela de pagos (confirmación automática)

    // Normaliza la notificación ya autenticada (la firma se valida antes, en el adaptador HTTP).
    public static function notificacion(array $n): array
    {
        $evento = is_string($n['event_id'] ?? null) ? trim($n['event_id']) : '';
        if (!preg_match('/^[A-Za-z0-9_.:\-]{4,120}$/', $evento)) {
            throw new ReglaNegocioError('Notificación sin identificador de evento válido.');
        }
        $referencia = is_string($n['reference'] ?? null) ? strtoupper(trim($n['reference'])) : '';
        $codigo = isset($n['operation_code']) && $n['operation_code'] !== '' ? self::codigoOperacion($n['operation_code']) : null;
        $pagador = isset($n['payer_name']) && $n['payer_name'] !== '' ? mb_substr(trim((string)$n['payer_name']), 0, 160) : null;
        return [
            'event_id' => $evento,
            'type' => is_string($n['type'] ?? null) ? $n['type'] : '',
            'reference' => preg_match('/^MAT-\d{4}-[A-Z0-9]{8}$/', $referencia) ? $referencia : null,
            'amount' => is_numeric($n['amount'] ?? null) ? number_format((float)$n['amount'], 2, '.', '') : null,
            'currency' => is_string($n['currency'] ?? null) ? strtoupper($n['currency']) : '',
            'operation_code' => $codigo,
            'payer_name' => $pagador,
            'provider_payment_id' => is_string($n['provider_payment_id'] ?? null) ? mb_substr($n['provider_payment_id'], 0, 80) : null,
            'method' => in_array($n['method'] ?? 'Yape', self::METODOS, true) ? ($n['method'] ?? 'Yape') : 'Yape',
        ];
    }

    // Resultado de contrastar la notificación con el pago y la matrícula. Devuelve [resultado, detalle];
    // 'CONFIRMAR' es el único resultado que modifica el pago.
    public static function evaluarNotificacion(array $n, ?array $pago, ?array $matricula, ?array $config): array
    {
        if ($n['type'] !== 'payment.succeeded') {
            return ['IGNORADO', 'Evento ' . ($n['type'] ?: 'sin tipo') . ' no acredita un pago.'];
        }
        if (!$n['reference'] || !$pago || !$matricula) {
            return ['SIN_REFERENCIA', 'La referencia no corresponde a ningún pago de matrícula.'];
        }
        if ($matricula['status'] !== 'Activo') {
            return ['RECHAZADO_MATRICULA', 'La matrícula ' . $matricula['number'] . ' no está activa.'];
        }
        if ($pago['status'] === self::CONFIRMADO) {
            return ['YA_CONFIRMADO', 'El pago ya estaba confirmado; no se modifica.'];
        }
        $esperado = $pago['amount'] ?? ($config['amount'] ?? null);
        if ($esperado === null || $n['currency'] !== 'PEN' || $n['amount'] === null || $n['amount'] !== number_format((float)$esperado, 2, '.', '')) {
            return ['RECHAZADO_IMPORTE', 'Importe notificado ' . ($n['currency'] ?: '?') . ' ' . ($n['amount'] ?? '?') . '; esperado PEN ' . ($esperado ?? 'sin configurar') . '.'];
        }
        return ['CONFIRMAR', 'Pago acreditado por la pasarela por PEN ' . $n['amount'] . '.'];
    }

    public static function exigirConfirmadoParaAnular(array $pago): void
    {
        if ($pago['status'] !== self::CONFIRMADO) {
            throw ReglaNegocioError::conflicto('Solo se puede anular un pago confirmado.');
        }
    }
}
