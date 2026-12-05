<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\PagoRepository;
use IE22627\Domain\Pago\ReglasPago;

final class MysqlPagoRepository implements PagoRepository
{
    public function __construct(private readonly \PDO $db) {}

    public function buscarPorMatricula(string $matriculaId): ?array
    {
        return one($this->db, 'SELECT * FROM payments WHERE enrollment_id=?', [$matriculaId]) ?: null;
    }

    public function bloquearPorMatricula(string $matriculaId): ?array
    {
        return one($this->db, 'SELECT * FROM payments WHERE enrollment_id=? FOR UPDATE', [$matriculaId]) ?: null;
    }

    public function crearPendiente(string $matriculaId, ?string $actorId): array
    {
        $id = uid('pay');
        $anio = (string)(one($this->db, 'SELECT y.year_number FROM enrollments e JOIN school_years y ON y.id=e.year_id WHERE e.id=?', [$matriculaId])['year_number'] ?? date('Y'));
        // La referencia es única (índice uq_payment_reference); ante una colisión improbable se reintenta.
        for ($intento = 0; ; $intento++) {
            try {
                run($this->db, 'INSERT INTO payments(id,enrollment_id,reference) VALUES(?,?,?)', [$id, $matriculaId, ReglasPago::referencia($anio, bin2hex(random_bytes(4)))]);
                break;
            } catch (\PDOException $e) {
                if ($intento >= 3 || ($e->errorInfo[1] ?? 0) !== 1062 || one($this->db, 'SELECT id FROM payments WHERE enrollment_id=?', [$matriculaId])) {
                    throw $e;
                }
            }
        }
        return one($this->db, 'SELECT * FROM payments WHERE id=?', [$id]);
    }

    public function apoderadosDeMatricula(string $matriculaId): array
    {
        return rows($this->db, 'SELECT g.id,g.name,sg.relationship FROM enrollments e JOIN student_guardians sg ON sg.student_id=e.student_id JOIN guardians g ON g.id=sg.guardian_id WHERE e.id=? ORDER BY sg.is_primary DESC,g.name', [$matriculaId]);
    }

    public function registrarOperacion(string $pagoId, string $metodo, string $codigo, string $importe, ?string $actorId, array $pagador, string $canal): void
    {
        run($this->db, "UPDATE payments SET method=?,operation_code=?,amount=?,registered_by=?,registered_at=NOW(),status='PENDIENTE',failure_reason=NULL,failed_by=NULL,failed_at=NULL,payer_name=?,payer_relationship=?,payer_guardian_id=?,reported_channel=? WHERE id=?", [$metodo, $codigo, $importe, $actorId, $pagador['payer_name'], $pagador['payer_relationship'], $pagador['payer_guardian_id'], $canal, $pagoId]);
    }

    public function confirmar(string $pagoId, string $actorId, array $verificacion): void
    {
        run($this->db, "UPDATE payments SET status='CONFIRMADO',confirmed_by=?,confirmed_at=NOW(),verification_method='Manual',verified_payer_name=?,verified_amount=?,verification_note=?,failure_reason=NULL,failed_by=NULL,failed_at=NULL WHERE id=?", [$actorId, $verificacion['verified_payer_name'], $verificacion['verified_amount'], $verificacion['verification_note'] !== '' ? $verificacion['verification_note'] : null, $pagoId]);
    }

    public function anularConfirmacion(string $pagoId): void
    {
        run($this->db, "UPDATE payments SET status='PENDIENTE',confirmed_by=NULL,confirmed_at=NULL,verification_method=NULL,verified_payer_name=NULL,verified_amount=NULL,verification_note=NULL WHERE id=?", [$pagoId]);
    }

    public function marcarFallido(string $pagoId, string $actorId, string $motivo): void
    {
        run($this->db, "UPDATE payments SET status='FALLIDO',failure_reason=?,failed_by=?,failed_at=NOW(),confirmed_by=NULL,confirmed_at=NULL,verification_method=NULL,verified_payer_name=NULL,verified_amount=NULL,verification_note=NULL WHERE id=?", [$motivo, $actorId, $pagoId]);
    }

    public function reabrir(string $pagoId): void
    {
        run($this->db, "UPDATE payments SET status='PENDIENTE',failure_reason=NULL,failed_by=NULL,failed_at=NULL WHERE id=?", [$pagoId]);
    }

    public function codigoUsado(string $codigo, string $excluirPagoId): bool
    {
        return (bool)one($this->db, 'SELECT id FROM payments WHERE operation_code=? AND id<>?', [$codigo, $excluirPagoId]);
    }

    public function registrarEvento(string $pagoId, string $accion, ?string $actorId, string $detalle, string $resultado = 'EXITO'): void
    {
        run($this->db, 'INSERT INTO payment_events(payment_id,action,actor_id,detail,result) VALUES(?,?,?,?,?)', [$pagoId, $accion, $actorId, mb_substr($detalle, 0, 500), $resultado]);
    }

    public function configuracion(string $anioId): ?array
    {
        return one($this->db, 'SELECT p.*,ys.classes_start_date FROM payment_settings p LEFT JOIN school_year_settings ys ON ys.year_id=p.year_id WHERE p.year_id=?', [$anioId]) ?: null;
    }

    public function guardarConfiguracion(string $anioId, array $c, string $actorId): void
    {
        run($this->db, 'INSERT INTO payment_settings(year_id,amount,qr_image,account_label,instructions,updated_by) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount),qr_image=VALUES(qr_image),account_label=VALUES(account_label),instructions=VALUES(instructions),updated_by=VALUES(updated_by)', [$anioId, $c['amount'], $c['qr_image'], $c['account_label'], $c['instructions'], $actorId]);
    }

    public function detalle(string $pagoId): array
    {
        $p = one($this->db, "SELECT p.*,e.number enrollment_number,e.year_id,e.section_id,e.student_id,e.status enrollment_status,s.code student_code,CONCAT(s.last_name,' ',s.first_name) student_name,g.grade_name,sec.section_name,y.year_number,r.display_name registered_by_name,r.role registered_by_role,c.display_name confirmed_by_name,f.display_name failed_by_name FROM payments p JOIN enrollments e ON e.id=p.enrollment_id JOIN students s ON s.id=e.student_id JOIN grades g ON g.id=e.grade_id JOIN sections sec ON sec.id=e.section_id JOIN school_years y ON y.id=e.year_id LEFT JOIN local_users r ON r.id=p.registered_by LEFT JOIN local_users c ON c.id=p.confirmed_by LEFT JOIN local_users f ON f.id=p.failed_by WHERE p.id=?", [$pagoId]);
        if (!$p) {
            fail('Pago de matrícula no encontrado.', 404);
        }
        $p['events'] = rows($this->db, 'SELECT ev.action,ev.result,ev.detail,ev.occurred_at,u.display_name actor_name FROM payment_events ev LEFT JOIN local_users u ON u.id=ev.actor_id WHERE ev.payment_id=? ORDER BY ev.id', [$pagoId]);
        $p['attempts'] = array_values(array_filter($p['events'], fn($e) => $e['result'] === 'RECHAZO'));
        $p['events'] = array_values(array_filter($p['events'], fn($e) => $e['result'] === 'EXITO'));
        $p['guardians'] = $this->apoderadosDeMatricula($p['enrollment_id']);
        $p['notifications'] = rows($this->db, 'SELECT provider,event_id,outcome,detail,amount,currency,times_received,received_at,last_received_at FROM payment_notifications WHERE payment_id=? ORDER BY id', [$pagoId]);
        return $p;
    }

    public function bloquearPorReferencia(string $referencia): ?array
    {
        return one($this->db, 'SELECT * FROM payments WHERE reference=? FOR UPDATE', [$referencia]) ?: null;
    }

    public function registrarNotificacion(string $proveedor, array $n, string $hashCuerpo): ?int
    {
        try {
            run($this->db, 'INSERT INTO payment_notifications(provider,event_id,payload_sha256,reference,amount,currency,outcome) VALUES(?,?,?,?,?,?,?)', [$proveedor, $n['event_id'], $hashCuerpo, $n['reference'], $n['amount'], mb_substr($n['currency'], 0, 3) ?: null, 'RECIBIDO']);
            return (int)$this->db->lastInsertId();
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
            run($this->db, 'UPDATE payment_notifications SET times_received=times_received+1,last_received_at=NOW() WHERE provider=? AND event_id=?', [$proveedor, $n['event_id']]);
            return null;
        }
    }

    public function cerrarNotificacion(int $id, string $resultado, string $detalle, ?string $pagoId): void
    {
        run($this->db, 'UPDATE payment_notifications SET outcome=?,detail=?,payment_id=? WHERE id=?', [$resultado, mb_substr($detalle, 0, 300), $pagoId, $id]);
    }

    public function confirmarPorPasarela(string $pagoId, string $proveedor, array $n): void
    {
        run($this->db, "UPDATE payments SET status='CONFIRMADO',confirmed_by=NULL,confirmed_at=NOW(),verification_method='Pasarela',verified_payer_name=?,verified_amount=?,verification_note=?,provider=?,provider_payment_id=?,amount=COALESCE(amount,?),method=COALESCE(method,?),operation_code=COALESCE(operation_code,?),reported_channel=COALESCE(reported_channel,'Pasarela'),registered_at=COALESCE(registered_at,NOW()),failure_reason=NULL,failed_by=NULL,failed_at=NULL WHERE id=?", [$n['payer_name'], $n['amount'], 'Evento ' . $n['event_id'], $proveedor, $n['provider_payment_id'], $n['amount'], $n['method'], $n['operation_code'], $pagoId]);
    }
}
