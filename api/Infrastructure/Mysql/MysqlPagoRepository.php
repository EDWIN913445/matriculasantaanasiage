<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\PagoRepository;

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
        run($this->db, 'INSERT INTO payments(id,enrollment_id) VALUES(?,?)', [$id, $matriculaId]);
        return one($this->db, 'SELECT * FROM payments WHERE id=?', [$id]);
    }

    public function registrarOperacion(string $pagoId, string $metodo, string $codigo, string $importe, ?string $actorId): void
    {
        run($this->db, 'UPDATE payments SET method=?,operation_code=?,amount=?,registered_by=?,registered_at=NOW() WHERE id=?', [$metodo, $codigo, $importe, $actorId, $pagoId]);
    }

    public function confirmar(string $pagoId, string $actorId): void
    {
        run($this->db, "UPDATE payments SET status='CONFIRMADO',confirmed_by=?,confirmed_at=NOW() WHERE id=?", [$actorId, $pagoId]);
    }

    public function anularConfirmacion(string $pagoId): void
    {
        run($this->db, "UPDATE payments SET status='PENDIENTE',confirmed_by=NULL,confirmed_at=NULL WHERE id=?", [$pagoId]);
    }

    public function codigoUsado(string $codigo, string $excluirPagoId): bool
    {
        return (bool)one($this->db, 'SELECT id FROM payments WHERE operation_code=? AND id<>?', [$codigo, $excluirPagoId]);
    }

    public function registrarEvento(string $pagoId, string $accion, ?string $actorId, string $detalle): void
    {
        run($this->db, 'INSERT INTO payment_events(payment_id,action,actor_id,detail) VALUES(?,?,?,?)', [$pagoId, $accion, $actorId, mb_substr($detalle, 0, 500)]);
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
        $p = one($this->db, "SELECT p.*,e.number enrollment_number,e.year_id,e.section_id,e.student_id,e.status enrollment_status,s.code student_code,CONCAT(s.last_name,' ',s.first_name) student_name,g.grade_name,sec.section_name,y.year_number,r.display_name registered_by_name,c.display_name confirmed_by_name FROM payments p JOIN enrollments e ON e.id=p.enrollment_id JOIN students s ON s.id=e.student_id JOIN grades g ON g.id=e.grade_id JOIN sections sec ON sec.id=e.section_id JOIN school_years y ON y.id=e.year_id LEFT JOIN local_users r ON r.id=p.registered_by LEFT JOIN local_users c ON c.id=p.confirmed_by WHERE p.id=?", [$pagoId]);
        if (!$p) {
            fail('Pago de matrícula no encontrado.', 404);
        }
        $p['events'] = rows($this->db, 'SELECT ev.action,ev.result,ev.detail,ev.occurred_at,u.display_name actor_name FROM payment_events ev LEFT JOIN local_users u ON u.id=ev.actor_id WHERE ev.payment_id=? ORDER BY ev.id', [$pagoId]);
        $p['attempts'] = array_values(array_filter($p['events'], fn($e) => $e['result'] === 'RECHAZO'));
        $p['events'] = array_values(array_filter($p['events'], fn($e) => $e['result'] === 'EXITO'));
        return $p;
    }
}