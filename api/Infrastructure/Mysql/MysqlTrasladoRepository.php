<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\TrasladoRepository;

final class MysqlTrasladoRepository implements TrasladoRepository
{
    public function __construct(private readonly \PDO $db) {}

    public function institucionExiste(string $id): bool
    {
        return (bool)one($this->db, 'SELECT id FROM external_institutions WHERE id=?', [$id]);
    }

    public function insertar(array $t, array $documentos): string
    {
        $id = uid('tra');
        run($this->db, 'INSERT INTO transfers(id,student_id,enrollment_id,institution_id,type,date,resolution,observations,status) VALUES(?,?,?,?,?,?,?,?,?)', [$id, $t['student_id'], $t['enrollment_id'], $t['institution_id'], $t['type'], $t['date'], $t['resolution'], $t['observations'], $t['status']]);
        foreach ($documentos as $d) {
            run($this->db, 'INSERT INTO transfer_documents(transfer_id,document_type) VALUES(?,?)', [$id, $d]);
        }
        return $id;
    }
}
