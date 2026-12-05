<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\Mysql;

use IE22627\Application\Ports\EstudianteRepository;

final class MysqlEstudianteRepository implements EstudianteRepository
{
    public function __construct(private readonly \PDO $db) {}

    public function bloquear(string $id): ?array
    {
        return one($this->db, 'SELECT * FROM students WHERE id=? FOR UPDATE', [$id]) ?: null;
    }

    public function apoderadosVinculados(string $estudianteId): array
    {
        $filas = rows($this->db, 'SELECT guardian_id FROM student_guardians WHERE student_id=? ORDER BY is_primary DESC, guardian_id', [$estudianteId]);
        return array_map(fn(array $f) => (string)$f['guardian_id'], $filas);
    }

    public function bloquearAnios(): void
    {
        rows($this->db, 'SELECT id FROM school_years ORDER BY id FOR UPDATE');
    }

    public function guardarFicha(string $id, array $f, bool $nuevo): void
    {
        $valores = [$f['code'], $f['document_type'], $f['document_number'], $f['first_name'], $f['last_name'], $f['birth_date'], $f['sex'], $f['status'], $f['disability'], $f['employment'], $f['additional_info']];
        if ($nuevo) {
            run($this->db, 'INSERT INTO students(code,document_type,document_number,first_name,last_name,birth_date,sex,status,disability,employment,additional_info,id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', [...$valores, $id]);
        } else {
            run($this->db, 'UPDATE students SET code=?,document_type=?,document_number=?,first_name=?,last_name=?,birth_date=?,sex=?,status=?,disability=?,employment=?,additional_info=?,version=version+1 WHERE id=?', [...$valores, $id]);
        }
    }

    public function guardarDomicilio(string $id, array $a): void
    {
        run($this->db, 'INSERT INTO student_addresses(student_id,department,province,district,address) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE department=VALUES(department),province=VALUES(province),district=VALUES(district),address=VALUES(address)', [$id, $a['department'], $a['province'], $a['district'], $a['address']]);
    }

    public function reemplazarApoderados(string $id, array $apoderados): void
    {
        // Las filas de apoderados referenciadas por historial se conservan; solo se reemplazan los vínculos.
        run($this->db, 'DELETE FROM student_guardians WHERE student_id=?', [$id]);
        foreach ($apoderados as $g) {
            run($this->db, 'INSERT INTO guardians(id,name,document,phone,email) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),document=VALUES(document),phone=VALUES(phone),email=VALUES(email)', [$g['id'], $g['name'], $g['document'], $g['phone'], $g['email']]);
            run($this->db, 'INSERT INTO student_guardians(student_id,guardian_id,relationship,is_primary) VALUES(?,?,?,?)', [$id, $g['id'], $g['relationship'], $g['is_primary']]);
        }
    }

    public function registrarPropietario(string $id, string $usuarioId): void
    {
        run($this->db, 'INSERT INTO student_owners(student_id,user_id) VALUES(?,?)', [$id, $usuarioId]);
    }

    public function reactivar(string $id): void
    {
        run($this->db, "UPDATE students SET status='Activo',version=version+1 WHERE id=?", [$id]);
    }

    public function detalle(string $id, string $anioContexto = ''): array
    {
        return studentDetail($this->db, $id, $anioContexto);
    }
}
