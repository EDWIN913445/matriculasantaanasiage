<?php
declare(strict_types=1);
// Pruebas unitarias de las Fases 3 a 6 (pagos por QR, elección de turno, inscripción a cursos y
// horario vinculado a cursos) con repositorios en memoria. Sin PDO, HTTP ni base de datos.
// Importes y códigos son ficticios: no representan cuentas ni montos institucionales.
require_once __DIR__.'/../../api/Autoload.php';
require_once __DIR__.'/../../api/Infrastructure/InMemory/RepositoriosMemoria.php';

use IE22627\Application\UseCases\ConfirmarPago;
use IE22627\Application\UseCases\ElegirTurno;
use IE22627\Application\UseCases\InscribirCursos;
use IE22627\Application\UseCases\ProgramarBloqueHorario;
use IE22627\Application\UseCases\RegistrarPago;
use IE22627\Domain\Inscripcion\ReglasInscripcion;
use IE22627\Domain\Pago\ReglasPago;
use IE22627\Domain\Shared\ReglaNegocioError;
use IE22627\Domain\Turno\ReglasTurno;
use IE22627\Infrastructure\InMemory\AniosMemoria;
use IE22627\Infrastructure\InMemory\AsistenciaMemoria;
use IE22627\Infrastructure\InMemory\AutorizacionMemoria;
use IE22627\Infrastructure\InMemory\HorarioMemoria;
use IE22627\Infrastructure\InMemory\InscripcionesMemoria;
use IE22627\Infrastructure\InMemory\MatriculasMemoria;
use IE22627\Infrastructure\InMemory\OfertasMemoria;
use IE22627\Infrastructure\InMemory\PagosMemoria;
use IE22627\Infrastructure\InMemory\SeccionesMemoria;
use IE22627\Infrastructure\InMemory\TurnosMemoria;

$checks = 0;
function ok(bool $cond, string $label): void
{
    global $checks;
    if (!$cond) {
        throw new RuntimeException('FALLO UNITARIO: '.$label);
    }
    $checks++;
    echo "UNIDAD F3-6 OK $checks · $label\n";
}
function rechaza(callable $fn, string $tipo, string $fragmento): void
{
    try {
        $fn();
    } catch (ReglaNegocioError $e) {
        ok($e->tipo === $tipo && str_contains($e->getMessage(), $fragmento), "Rechazo {$tipo}: {$fragmento}");
        return;
    }
    throw new RuntimeException('Se esperaba rechazo: '.$fragmento);
}

const ANIO = ['id' => 'y1', 'year_number' => 2027, 'status_name' => 'Activo', 'start_date' => '2027-03-01', 'end_date' => '2027-12-15', 'classes_start_date' => '2027-03-15'];
const CONFIG = ['amount' => '1.00', 'qr_image' => 'data:image/png;base64,AAAA'];
function anios(array $extra = []): AniosMemoria { return new AniosMemoria(['y1' => [...ANIO, ...$extra]]); }
function matriculas(string $seccion = 's1'): MatriculasMemoria
{
    $m = new MatriculasMemoria();
    $m->filas['enr1'] = ['id' => 'enr1', 'student_id' => 'e1', 'year_id' => 'y1', 'grade_id' => 'g1', 'section_id' => $seccion, 'status' => 'Activo', 'enrollment_date' => '2027-03-02'];
    $m->filas['enr2'] = ['id' => 'enr2', 'student_id' => 'e2', 'year_id' => 'y1', 'grade_id' => 'g1', 'section_id' => $seccion, 'status' => 'Activo', 'enrollment_date' => '2027-03-02'];
    return $m;
}
function pagoConfirmado(PagosMemoria $p, string $m = 'enr1'): void
{
    $pago = $p->crearPendiente($m, 'u1');
    $p->registrarOperacion($pago['id'], 'Yape', 'OP-'.$m, '1.00', 'u1', ['payer_name' => 'Rosa Prueba', 'payer_relationship' => 'Madre', 'payer_guardian_id' => null], 'Secretaria');
    $p->confirmar($pago['id'], 'u1', ['verified_payer_name' => 'Rosa Prueba', 'verified_amount' => '1.00', 'verification_note' => '']);
}

// ---------------------------------------------------------------- Reglas de pago (dominio)
ok(ReglasPago::importe('150') === '150.00' && ReglasPago::importe('12.5') === '12.50', 'Pagos: importe normalizado a dos decimales');
rechaza(fn() => ReglasPago::importe('0'), ReglaNegocioError::VALIDACION, 'mayor que cero');
rechaza(fn() => ReglasPago::importe('1.234'), ReglaNegocioError::VALIDACION, 'dos decimales');
rechaza(fn() => ReglasPago::importe('-5'), ReglaNegocioError::VALIDACION, 'importe');
ok(ReglasPago::codigoOperacion(' ab-12cd ') === 'AB-12CD', 'Pagos: código de operación normalizado en mayúsculas');
rechaza(fn() => ReglasPago::codigoOperacion('<script>'), ReglaNegocioError::VALIDACION, 'código de operación');
rechaza(fn() => ReglasPago::codigoOperacion('abc'), ReglaNegocioError::VALIDACION, 'entre 4 y 40');
ok(str_starts_with(ReglasPago::imagenQr('data:image/png;base64,iVBORw0KGgo='), 'data:image/png'), 'Pagos: acepta QR en PNG embebido');
rechaza(fn() => ReglasPago::imagenQr('data:image/svg+xml;base64,PHN2Zz4='), ReglaNegocioError::VALIDACION, 'QR');
rechaza(fn() => ReglasPago::imagenQr('https://externo.invalid/qr.png'), ReglaNegocioError::VALIDACION, 'QR');
rechaza(fn() => ReglasPago::exigirConfirmado(null), ReglaNegocioError::CONFLICTO, 'no está confirmado');
rechaza(fn() => ReglasPago::exigirConfirmado(['status' => 'PENDIENTE']), ReglaNegocioError::CONFLICTO, 'no está confirmado');

// ---------------------------------------------------------------- Registrar y confirmar pago
$pagos = new PagosMemoria();
$m = matriculas();
$registrar = new RegistrarPago($pagos, $m, anios(), new AutorizacionMemoria('sec1'));
$confirmar = new ConfirmarPago($pagos, $m, anios(), new AutorizacionMemoria('adm1'));
$pago = ['enrollment_id' => 'enr1', 'method' => 'Yape', 'operation_code' => 'op-0001', 'payer_relationship' => 'Otro familiar', 'payer_name' => 'Tío Ficticio Pérez'];
$pagos->apoderados['enr1'] = [['id' => 'g-ficha', 'name' => 'Apoderada Ficticia', 'relationship' => 'Madre']];
$verificado = ['reviewed_operation_code' => 'OP-0002', 'reviewed_method' => 'Plin', 'verified_payer_name' => 'Tío Ficticio Pérez', 'verified_amount' => '1.00'];
rechaza(fn() => $registrar->ejecutar($pago), ReglaNegocioError::CONFLICTO, 'no configuró');
$pagos->configuraciones['y1'] = CONFIG;
rechaza(fn() => $registrar->ejecutar([...$pago, 'method' => 'Efectivo']), ReglaNegocioError::VALIDACION, '');
rechaza(fn() => $registrar->ejecutar([...$pago, 'payer_relationship' => '']), ReglaNegocioError::VALIDACION, 'quién realizó el pago');
rechaza(fn() => $registrar->ejecutar([...$pago, 'payer_name' => '<b>x</b>']), ReglaNegocioError::VALIDACION, 'quien pagó');
rechaza(fn() => $registrar->ejecutar([...$pago, 'payer_relationship' => 'Apoderado de la ficha', 'payer_guardian_id' => 'g-ajeno']), ReglaNegocioError::VALIDACION, 'apoderado registrado');
$r = $registrar->ejecutar($pago);
ok($r['payer_name'] === 'Tío Ficticio Pérez' && $r['payer_relationship'] === 'Otro familiar' && $r['payer_guardian_id'] === null && $r['reported_channel'] === 'Secretaria', 'Pagos: el pagador declarado puede ser distinto del apoderado de la ficha');
ok($r['status'] === 'PENDIENTE' && $r['operation_code'] === 'OP-0001' && $r['amount'] === '1.00' && $r['registered_by'] === 'sec1', 'Pagos: registro con importe configurado, código único y usuario');
ok($pagos->eventos[0]['accion'] === 'REGISTRADO', 'Pagos: el registro queda en la bitácora del pago');
$r = $registrar->ejecutar([...$pago, 'method' => 'Plin', 'operation_code' => 'OP-0002']);
$rApoderado = $registrar->ejecutar([...$pago, 'method' => 'Plin', 'operation_code' => 'OP-0002', 'payer_relationship' => 'Apoderado de la ficha', 'payer_guardian_id' => 'g-ficha', 'payer_name' => 'ignorado']);
ok($rApoderado['payer_name'] === 'Apoderada Ficticia' && $rApoderado['payer_guardian_id'] === 'g-ficha', 'Pagos: el apoderado de la ficha se vincula por id y su nombre sale de la ficha');
$registrar->ejecutar([...$pago, 'method' => 'Plin', 'operation_code' => 'OP-0002']);
array_splice($pagos->eventos, 2);
ok($r['method'] === 'Plin' && $pagos->eventos[1]['accion'] === 'MODIFICADO' && str_contains($pagos->eventos[1]['detalle'], 'antes: Yape'), 'Pagos: la modificación guarda el valor anterior');
rechaza(fn() => $registrar->ejecutar(['enrollment_id' => 'enr2', 'method' => 'Yape', 'operation_code' => 'OP-0002']), ReglaNegocioError::CONFLICTO, 'ya fue registrado');
rechaza(fn() => $confirmar->ejecutar(['enrollment_id' => 'enr2', 'action' => 'confirm', ...$verificado], 'adm1'), ReglaNegocioError::CONFLICTO, 'Registre primero');
rechaza(fn() => $confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'confirm', 'reviewed_operation_code' => 'OP-0002', 'reviewed_method' => 'Plin'], 'adm1'), ReglaNegocioError::VALIDACION, 'nombre del pagador');
rechaza(fn() => $confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'confirm', ...$verificado, 'reviewed_operation_code' => 'OP-0001'], 'adm1'), ReglaNegocioError::CONFLICTO, 'Actualice el detalle');
rechaza(fn() => $confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'confirm', ...$verificado, 'reviewed_method' => 'Yape'], 'adm1'), ReglaNegocioError::CONFLICTO, 'Actualice el detalle');
rechaza(fn() => $confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'confirm', ...$verificado, 'verified_amount' => '0.50'], 'adm1'), ReglaNegocioError::CONFLICTO, 'no coincide');
$r = $confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'confirm', ...$verificado, 'verification_note' => 'Visto en la app'], 'adm1');
ok($r['status'] === 'CONFIRMADO' && $r['confirmed_by'] === 'adm1', 'Pagos: confirmación manual con usuario confirmador');
ok($r['verification_method'] === 'Manual' && $r['verified_payer_name'] === 'Tío Ficticio Pérez' && $r['verified_amount'] === '1.00' && $r['payer_name'] === 'Tío Ficticio Pérez', 'Pagos: lo verificado se guarda aparte de lo declarado');
rechaza(fn() => $confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'confirm', ...$verificado], 'adm1'), ReglaNegocioError::CONFLICTO, 'ya está confirmado');
rechaza(fn() => $registrar->ejecutar([...$pago, 'operation_code' => 'OP-0003']), ReglaNegocioError::CONFLICTO, 'ya está confirmado');
rechaza(fn() => $confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'annul'], 'adm1'), ReglaNegocioError::VALIDACION, '');
rechaza(fn() => $confirmar->ejecutar(['enrollment_id' => 'enr2', 'action' => 'annul', 'reason' => 'x'], 'adm1'), ReglaNegocioError::CONFLICTO, 'Solo se puede anular');
$r = $confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'annul', 'reason' => 'Operación no ubicada'], 'adm1');
ok($r['status'] === 'PENDIENTE' && $r['confirmed_by'] === null && $r['verified_payer_name'] === null && end($pagos->eventos)['accion'] === 'ANULADO', 'Pagos: la anulación con motivo vuelve a PENDIENTE, borra la verificación y se audita');
// ---------------------------------------------------------------- Pago fallido y vuelta a pendiente
rechaza(fn() => $confirmar->ejecutar(['enrollment_id' => 'enr2', 'action' => 'fail', 'reason' => 'Código no encontrado'], 'adm1'), ReglaNegocioError::CONFLICTO, 'déjelo pendiente');
rechaza(fn() => $confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'fail', 'reason' => 'x'], 'adm1'), ReglaNegocioError::VALIDACION, 'motivo');
rechaza(fn() => $confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'reopen', 'reason' => 'Revisión nueva'], 'adm1'), ReglaNegocioError::CONFLICTO, 'Solo un pago fallido');
$r = $confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'fail', 'reason' => 'Código no encontrado en Yape'], 'adm1');
ok($r['status'] === 'FALLIDO' && $r['failure_reason'] === 'Código no encontrado en Yape' && $r['failed_by'] === 'adm1' && end($pagos->eventos)['accion'] === 'FALLIDO', 'Pagos: un pago pendiente con operación se marca FALLIDO con motivo y se audita');
rechaza(fn() => ReglasPago::exigirConfirmado($r), ReglaNegocioError::CONFLICTO, 'no está confirmado');
rechaza(fn() => $confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'fail', 'reason' => 'Otra vez'], 'adm1'), ReglaNegocioError::CONFLICTO, 'ya está marcado como fallido');
rechaza(fn() => $confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'confirm', ...$verificado], 'adm1'), ReglaNegocioError::CONFLICTO, 'marcado como fallido');
$r = $confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'reopen', 'reason' => 'El apoderado envió la constancia'], 'adm1');
ok($r['status'] === 'PENDIENTE' && $r['failure_reason'] === null && $r['operation_code'] === 'OP-0002' && end($pagos->eventos)['accion'] === 'REABIERTO', 'Pagos: un pago fallido vuelve a PENDIENTE con motivo y conserva la operación');
$confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'fail', 'reason' => 'Importe distinto'], 'adm1');
$r = $registrar->ejecutar([...$pago, 'operation_code' => 'OP-0010']);
ok($r['status'] === 'PENDIENTE' && $r['failure_reason'] === null && $r['operation_code'] === 'OP-0010' && str_contains(end($pagos->eventos)['detalle'], 'tras el pago fallido'), 'Pagos: una operación nueva sobre un pago fallido lo devuelve a PENDIENTE');
$r = $confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'confirm', ...$verificado, 'reviewed_operation_code' => 'OP-0010', 'reviewed_method' => 'Yape'], 'adm1');
$r = $confirmar->ejecutar(['enrollment_id' => 'enr1', 'action' => 'fail', 'reason' => 'Yape revirtió la operación'], 'adm1');
ok($r['status'] === 'FALLIDO' && $r['confirmed_by'] === null && $r['verified_payer_name'] === null, 'Pagos: un pago confirmado puede marcarse FALLIDO y pierde la confirmación');
$m->filas['enr2']['status'] = 'Retirado';
rechaza(fn() => $registrar->ejecutar(['enrollment_id' => 'enr2', 'method' => 'Yape', 'operation_code' => 'OP-0009']), ReglaNegocioError::CONFLICTO, '');
rechaza(fn() => (new RegistrarPago($pagos, matriculas(), anios(['status_name' => 'Cerrado']), new AutorizacionMemoria()))->ejecutar($pago), ReglaNegocioError::CONFLICTO, '');
rechaza(fn() => (new RegistrarPago($pagos, matriculas(), anios(), new AutorizacionMemoria('sec2', false, ['y1|s9'])))->ejecutar($pago), ReglaNegocioError::PROHIBIDO, 'No tiene acceso');

// ---------------------------------------------------------------- Notificaciones de pasarela
$pagosN = new PagosMemoria(['y1' => CONFIG]);
$mN = matriculas();
$mN->filas['enr1']['number'] = 'M-1';
$mN->filas['enr2']['number'] = 'M-2';
$pN = $pagosN->crearPendiente('enr1', null);
$procesar = new \IE22627\Application\UseCases\ProcesarNotificacionPago($pagosN, $mN);
$evento = ['event_id' => 'evt_0001', 'type' => 'payment.succeeded', 'reference' => $pN['reference'], 'amount' => '1.00', 'currency' => 'PEN', 'payer_name' => 'Pagador Pasarela', 'operation_code' => 'PSR-0001'];
ok(preg_match('/^MAT-2027-[A-Z0-9]{8}$/', $pN['reference']) === 1, 'Pasarela: cada pago tiene una referencia única MAT-AAAA-XXXXXXXX');
ok($procesar->ejecutar('prueba', [...$evento, 'event_id' => 'evt_0000', 'amount' => '0.90'], 'h0')['outcome'] === 'RECHAZADO_IMPORTE' && $pagosN->pagos[$pN['id']]['status'] === 'PENDIENTE', 'Pasarela: un importe distinto no confirma el pago');
ok($procesar->ejecutar('prueba', [...$evento, 'event_id' => 'evt_000X', 'currency' => 'USD'], 'hx')['outcome'] === 'RECHAZADO_IMPORTE', 'Pasarela: otra moneda no confirma el pago');
ok($procesar->ejecutar('prueba', [...$evento, 'event_id' => 'evt_000R', 'reference' => 'MAT-2027-ZZZZZZZZ'], 'hr')['outcome'] === 'SIN_REFERENCIA', 'Pasarela: una referencia desconocida se registra sin tocar pagos');
$rN = $procesar->ejecutar('prueba', $evento, 'h1');
$pagoN = $pagosN->pagos[$pN['id']];
ok($rN['outcome'] === 'CONFIRMADO' && $pagoN['status'] === 'CONFIRMADO' && $pagoN['verification_method'] === 'Pasarela' && $pagoN['confirmed_by'] === null && $pagoN['verified_payer_name'] === 'Pagador Pasarela', 'Pasarela: la notificación válida confirma con verificación por pasarela');
$eventosAntes = count($pagosN->eventos);
ok($procesar->ejecutar('prueba', $evento, 'h1')['outcome'] === 'DUPLICADO' && count($pagosN->eventos) === $eventosAntes && $pagosN->notificaciones[4]['times_received'] === 2, 'Pasarela: una notificación repetida no duplica el pago ni la bitácora');
ok($procesar->ejecutar('prueba', [...$evento, 'event_id' => 'evt_0002'], 'h2')['outcome'] === 'YA_CONFIRMADO', 'Pasarela: otro evento sobre un pago confirmado no lo modifica');
$mN->filas['enr2']['status'] = 'Retirado';
$pN2 = $pagosN->crearPendiente('enr2', null);
ok($procesar->ejecutar('prueba', [...$evento, 'event_id' => 'evt_0003', 'reference' => $pN2['reference']], 'h3')['outcome'] === 'RECHAZADO_MATRICULA', 'Pasarela: no confirma pagos de una matrícula inactiva');
ok($procesar->ejecutar('prueba', [...$evento, 'event_id' => 'evt_0004', 'type' => 'payment.failed'], 'h4')['outcome'] === 'IGNORADO', 'Pasarela: los eventos que no acreditan pago se ignoran');
rechaza(fn() => $procesar->ejecutar('prueba', [...$evento, 'event_id' => '<x>'], 'h5'), ReglaNegocioError::VALIDACION, 'identificador de evento');

// ---------------------------------------------------------------- Elección de turno
ok(ReglasTurno::seccionDestino([['id' => 's2', 'section_name' => 'B', 'available' => 0, 'section_status' => 'Activo', 'grade_status' => 'Activo'], ['id' => 's1', 'section_name' => 'A', 'available' => 0, 'section_status' => 'Activo', 'grade_status' => 'Activo']], 's1')['id'] === 's1', 'Turno: conserva la sección actual si ya tiene el turno');
rechaza(fn() => ReglasTurno::seccionDestino([['id' => 's2', 'section_name' => 'B', 'available' => 0, 'section_status' => 'Activo', 'grade_status' => 'Activo']], 's1'), ReglaNegocioError::CONFLICTO, 'No hay vacantes');
rechaza(fn() => ReglasTurno::seccionDestino([['id' => 's2', 'section_name' => 'B', 'available' => 5, 'section_status' => 'Inactivo', 'grade_status' => 'Activo']], 's1'), ReglaNegocioError::CONFLICTO, 'No hay secciones activas');
rechaza(fn() => ReglasTurno::exigirAntesDeClases('2027-03-15', '2027-03-15'), ReglaNegocioError::CONFLICTO, 'Las clases ya iniciaron');

$base = ['grade_id' => 'g1', 'capacity' => 2, 'section_status' => 'Activo', 'grade_status' => 'Activo'];
$escTurno = function (string $hoy = '2027-03-05', array $ocupacion = []) use ($base) {
    $m = matriculas();
    $pagos = new PagosMemoria(['y1' => CONFIG]);
    $turnos = new TurnosMemoria(
        [['id' => 'tm', 'name' => 'Mañana'], ['id' => 'tt', 'name' => 'Tarde']],
        ['s1' => 'tm', 's2' => 'tt', 's3' => 'tt'],
        ['s1' => ['id' => 's1', 'section_name' => 'A', ...$base], 's2' => ['id' => 's2', 'section_name' => 'B', ...$base], 's3' => ['id' => 's3', 'section_name' => 'C', ...$base]],
        $ocupacion,
    );
    $insc = new InscripcionesMemoria();
    $asis = new AsistenciaMemoria();
    $caso = new ElegirTurno($m, anios(), $pagos, $turnos, $asis, $insc, new AutorizacionMemoria(), fn() => $hoy);
    return [$caso, $m, $pagos, $turnos, $insc, $asis];
};
[$caso, $m, $pagos, $turnos, $insc] = $escTurno();
rechaza(fn() => $caso->ejecutar(['enrollment_id' => 'enr1', 'shift_id' => 'tt']), ReglaNegocioError::CONFLICTO, 'no está confirmado');
pagoConfirmado($pagos);
rechaza(fn() => $caso->ejecutar(['enrollment_id' => 'enr1', 'shift_id' => 'tx']), ReglaNegocioError::VALIDACION, 'no está disponible');
$insc->inscripciones['enr1'] = ['c1'];
$r = $caso->ejecutar(['enrollment_id' => 'enr1', 'shift_id' => 'tt']);
$cambio = $turnos->cambioPorTurno('enr1');
ok($r['changed'] && $r['section_id'] === 's2' && $m->filas['enr1']['section_id'] === 's2' && $cambio['previous_section_id'] === 's1' && $cambio['date'] === '2027-03-02', 'Turno: reubica en la primera sección con vacante, con fecha de matrícula');
ok(!isset($insc->inscripciones['enr1']), 'Turno: el cambio reinicia la selección de cursos');
ok($caso->ejecutar(['enrollment_id' => 'enr1', 'shift_id' => 'tt'])['changed'] === false && count($turnos->cambios) === 1, 'Turno: elegir el mismo turno no genera cambios');
$r = $caso->ejecutar(['enrollment_id' => 'enr1', 'shift_id' => 'tm']);
ok($r['section_id'] === 's1' && $turnos->cambios === [], 'Turno: volver a la sección provisional elimina el cambio por turno');
[$caso, $m, $pagos] = $escTurno('2027-03-05', ['s2' => 2]);
pagoConfirmado($pagos);
ok($caso->ejecutar(['enrollment_id' => 'enr1', 'shift_id' => 'tt'])['section_id'] === 's3', 'Turno: salta las secciones sin vacante');
[$caso, $m, $pagos] = $escTurno('2027-03-05', ['s2' => 2, 's3' => 2]);
pagoConfirmado($pagos);
rechaza(fn() => $caso->ejecutar(['enrollment_id' => 'enr1', 'shift_id' => 'tt']), ReglaNegocioError::CONFLICTO, 'No hay vacantes');
ok($m->filas['enr1']['section_id'] === 's1', 'Turno: sin vacante la matrícula conserva su sección');
[$caso, $m, $pagos] = $escTurno('2027-03-15');
pagoConfirmado($pagos);
rechaza(fn() => $caso->ejecutar(['enrollment_id' => 'enr1', 'shift_id' => 'tt']), ReglaNegocioError::CONFLICTO, 'Las clases ya iniciaron');
[$caso, $m, $pagos, $turnos] = $escTurno();
pagoConfirmado($pagos);
$turnos->cambios['chg-manual'] = ['id' => 'chg-manual', 'enrollment_id' => 'enr1', 'origin' => 'Manual'];
rechaza(fn() => $caso->ejecutar(['enrollment_id' => 'enr1', 'shift_id' => 'tt']), ReglaNegocioError::CONFLICTO, 'solo se confirma el turno de la sección actual');
$portalTurno = new ElegirTurno($m, anios(), $pagos, $turnos, new AsistenciaMemoria(), new InscripcionesMemoria(), new AutorizacionMemoria(), fn() => '2027-03-05', true);
rechaza(fn() => $portalTurno->ejecutar(['enrollment_id' => 'enr1', 'shift_id' => 'tm']), ReglaNegocioError::CONFLICTO, 'cambios de sección registrados');
// Secretaría confirma el turno de la sección vigente tras un cambio manual, incluso con clases iniciadas.
$staffTarde = new ElegirTurno($m, anios(), $pagos, $turnos, new AsistenciaMemoria(), new InscripcionesMemoria(), new AutorizacionMemoria('sec1'), fn() => '2027-04-20');
$r = $staffTarde->ejecutar(['enrollment_id' => 'enr1', 'shift_id' => 'tm']);
ok(!$r['changed'] && $m->filas['enr1']['section_id'] === 's1' && $turnos->eleccionConfirmada('enr1', 's1', 'tm'), 'Turno: tras un cambio manual el personal confirma el turno vigente sin reubicar');
[$caso, $m, $pagos, , , $asis] = $escTurno();
pagoConfirmado($pagos);
$asis->asistencias[] = ['student_id' => 'e1', 'year_id' => 'y1', 'date' => '2027-03-03'];
rechaza(fn() => $caso->ejecutar(['enrollment_id' => 'enr1', 'shift_id' => 'tt']), ReglaNegocioError::CONFLICTO, '');
ok($m->filas['enr1']['section_id'] === 's1', 'Turno: el historial de asistencia no se reubica');

// ---------------------------------------------------------------- Inscripción a cursos
$bloq = fn(string $c, int $d, string $i, string $f, string $st = 'Activo') => ['course_id' => $c, 'weekday' => $d, 'start_time' => $i, 'end_time' => $f, 'staff_status' => $st];
$cursos = [
    ['id' => 'c1', 'code'=>'TEST', 'course_name' => 'Comunicación', 'hours'=>2, 'status' => 'Activo', 'blocks' => [$bloq('c1', 1, '08:00:00', '09:30:00')]],
    ['id' => 'c2', 'code'=>'TEST', 'course_name' => 'Matemática', 'hours'=>2, 'status' => 'Activo', 'blocks' => [$bloq('c2', 1, '09:30:00', '10:15:00'), $bloq('c2', 2, '08:00:00', '08:45:00')]],
    ['id' => 'c3', 'code'=>'TEST', 'course_name' => 'Taller A', 'hours'=>1, 'status' => 'Activo', 'blocks' => [$bloq('c3', 1, '09:00:00', '09:45:00')]],
    ['id' => 'c4', 'code'=>'TEST', 'course_name' => 'Arte', 'status' => 'Inactivo', 'blocks' => [$bloq('c4', 3, '08:00:00', '08:45:00')]],
    ['id' => 'c5', 'code'=>'TEST', 'course_name' => 'Inglés', 'status' => 'Activo', 'blocks' => []],
    ['id' => 'c6', 'code'=>'TEST', 'course_name' => 'Ciencia', 'status' => 'Activo', 'blocks' => [$bloq('c6', 4, '08:00:00', '08:45:00', 'Inactivo')]],
];
$ofertas = InscribirCursos::ofertasIndexadas($cursos);
ok($ofertas['c1']['available'] && $ofertas['c4']['reason'] === 'curso inactivo' && $ofertas['c5']['reason'] === 'sin horario programado' && $ofertas['c6']['reason'] === 'docente inactivo', 'Inscripción: disponibilidad por estado del curso, horario y docente');
rechaza(fn() => ReglasInscripcion::seleccion([]), ReglaNegocioError::VALIDACION, 'Seleccione entre');
rechaza(fn() => ReglasInscripcion::seleccion(array_map(fn($i) => "c$i", range(1, 41))), ReglaNegocioError::VALIDACION, 'Seleccione entre');
rechaza(fn() => ReglasInscripcion::seleccion(['c1', 'c1']), ReglaNegocioError::CONFLICTO, 'repetido');
rechaza(fn() => ReglasInscripcion::exigirSinCruces(['c1', 'c3'], $ofertas), ReglaNegocioError::CONFLICTO, 'Cruce de horario entre Comunicación y Taller A');
ReglasInscripcion::exigirSinCruces(['c1', 'c2'], $ofertas);
ok(true, 'Inscripción: bloques contiguos (09:30) no son cruce');

$escInsc = function (bool $confirmado = true, bool $conTurno = true) use ($cursos) {
    $m = matriculas();
    $pagos = new PagosMemoria(['y1' => CONFIG]);
    if ($confirmado) {
        pagoConfirmado($pagos);
    }
    $turnos = new TurnosMemoria([['id' => 'tm', 'name' => 'Mañana']], $conTurno ? ['s1' => 'tm'] : []);
    $turnos->confirmarEleccion('enr1','s1','tm','u1');
    $insc = new InscripcionesMemoria();
    return [new InscribirCursos($m, anios(), $pagos, $turnos, new OfertasMemoria(['s1' => $cursos]), $insc, new AutorizacionMemoria()), $insc];
};
rechaza(fn() => $escInsc(false)[0]->ejecutar(['enrollment_id' => 'enr1', 'course_ids' => ['c1']]), ReglaNegocioError::CONFLICTO, 'no está confirmado');
rechaza(fn() => $escInsc(true, false)[0]->ejecutar(['enrollment_id' => 'enr1', 'course_ids' => ['c1']]), ReglaNegocioError::CONFLICTO, 'Elija primero su turno');
[$caso, $insc] = $escInsc();
rechaza(fn() => $caso->ejecutar(['enrollment_id' => 'enr1', 'course_ids' => ['c1', 'c9']]), ReglaNegocioError::CONFLICTO, 'no corresponde');
rechaza(fn() => $caso->ejecutar(['enrollment_id' => 'enr1', 'course_ids' => ['c1', 'c4']]), ReglaNegocioError::CONFLICTO, 'curso inactivo');
rechaza(fn() => $caso->ejecutar(['enrollment_id' => 'enr1', 'course_ids' => ['c1', 'c3']]), ReglaNegocioError::CONFLICTO, 'Cruce de horario');
ok($insc->inscripciones === [], 'Inscripción: una selección rechazada no guarda inscripciones parciales');
ok($caso->ejecutar(['enrollment_id' => 'enr1', 'course_ids' => ['c1', 'c2']])['course_ids'] === ['c1', 'c2'], 'Inscripción: guarda la selección válida completa');
ok($caso->ejecutar(['enrollment_id' => 'enr1', 'course_ids' => ['c2']])['course_ids'] === ['c2'], 'Inscripción: una nueva selección reemplaza la anterior');

// ---------------------------------------------------------------- Horario vinculado a cursos (Fase 6)
$turno = ['id' => 't1', 'start_time' => '07:30:00', 'end_time' => '13:00:00'];
$cursosHor = [
    'k1' => ['id' => 'k1', 'section_id' => 's1', 'code'=>'TEST', 'course_name' => 'Matemática', 'hours' => 2, 'status' => 'Activo'],
    'k2' => ['id' => 'k2', 'section_id' => 's1', 'code'=>'TEST', 'course_name' => 'Arte', 'hours' => 1, 'status' => 'Inactivo'],
    'k3' => ['id' => 'k3', 'section_id' => 's2', 'code'=>'TEST', 'course_name' => 'Historia', 'hours' => 1, 'status' => 'Activo'],
];
$escHor = function () use ($turno, $cursosHor) {
    $h = new HorarioMemoria(['doc1', 'doc2'], ['s1|Tutoría'], ['y1|s1' => $turno, 'y1|s2' => $turno], null, $cursosHor, ['s1' => 'aula-1', 's2' => 'aula-1']);
    $base = ['grade_id' => 'g1', 'capacity' => 2, 'section_status' => 'Activo', 'grade_status' => 'Activo'];
    $secc = new SeccionesMemoria(['s1' => ['id' => 's1', ...$base], 's2' => ['id' => 's2', ...$base]]);
    return [new ProgramarBloqueHorario($h, anios(), $secc), $h];
};
$blq = ['year_id' => 'y1', 'staff_id' => 'doc1', 'section_id' => 's1', 'grade_id' => 'g1', 'course_id' => 'k1', 'weekday' => 1, 'start_time' => '08:00', 'end_time' => '08:45'];
[$caso, $h] = $escHor();
$b = $caso->ejecutar($blq);
ok($b['course_id'] === 'k1' && $b['area_name'] === 'Matemática', 'Horario: el bloque guarda el curso y su nombre');
$caso->ejecutar([...$blq, 'weekday' => 2]);
ok(count($h->bloques) === 2, 'Horario: un curso admite varios bloques semanales');
rechaza(fn() => $caso->ejecutar([...$blq, 'weekday' => 3]), ReglaNegocioError::CONFLICTO, '2 horas pedagógicas');
$caso->ejecutar([...$blq, 'weekday' => 3], $b['id']);
ok(count($h->bloques) === 2 && (int)$h->bloques[$b['id']]['weekday'] === 3, 'Horario: editar un bloque no cuenta sus propios minutos dos veces');
rechaza(fn() => $caso->ejecutar([...$blq, 'course_id' => 'k2', 'weekday' => 4]), ReglaNegocioError::CONFLICTO, 'curso está inactivo');
rechaza(fn() => $caso->ejecutar([...$blq, 'course_id' => 'k3', 'weekday' => 4]), ReglaNegocioError::VALIDACION, 'curso existente');
rechaza(fn() => $caso->ejecutar([...$blq, 'course_id' => 'k3', 'section_id' => 's2', 'staff_id' => 'doc2', 'weekday' => 2, 'start_time' => '08:15', 'end_time' => '09:00']), ReglaNegocioError::CONFLICTO, 'Cruce de ambiente');
rechaza(fn() => $caso->ejecutar([...$blq, 'staff_id' => 'docX', 'weekday' => 4]), ReglaNegocioError::VALIDACION, 'docente activo');
// La expectativa anterior aceptaba ALTAS sin curso y contradecía RF08/RN10 (auditoría H08).
rechaza(fn() => $caso->ejecutar([...$blq, 'course_id'=>'', 'area_name'=>'Tutoría', 'weekday'=>5]), ReglaNegocioError::VALIDACION, 'curso existente');
ok($caso->ejecutar([...$blq, 'course_id'=>'', 'area_name'=>'Matemática', 'weekday'=>4], $b['id'])['course_id']==='k1', 'Compatibilidad: nombre inequívoco identifica un curso activo');

echo "UNIDAD F3-6 OK · {$checks} comprobaciones unitarias de las Fases 3 a 6\n";
