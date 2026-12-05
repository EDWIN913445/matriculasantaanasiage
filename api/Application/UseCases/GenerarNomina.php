<?php
declare(strict_types=1);
namespace IE22627\Application\UseCases;

use IE22627\Application\Entrada;
use IE22627\Application\Ports\AnioAcademicoRepository;
use IE22627\Application\Ports\NominaRepository;
use IE22627\Application\Ports\SeccionRepository;
use IE22627\Domain\Matricula\ReglasSeccion;
use IE22627\Domain\Nomina\ReglasNomina;
use IE22627\Domain\Shared\Anio;

// Caso de uso: generar una nueva versión de nómina con la instantánea de matrículas activas.
// Requiere transacción externa.
final class GenerarNomina
{
    /** @var callable(string):string */
    private $nuevoId;

    public function __construct(
        private readonly NominaRepository $nominas,
        private readonly AnioAcademicoRepository $anios,
        private readonly SeccionRepository $secciones,
        callable $nuevoId,
    ) {
        $this->nuevoId = $nuevoId;
    }

    public function ejecutar(array $v): array
    {
        $anioId = Entrada::requerido($v, 'year_id', 64);
        $anio = Anio::exigir($this->anios->bloquear($anioId));
        $seccionId = Entrada::requerido($v, 'section_id', 64);
        $seccion = ReglasSeccion::exigirCompatible($this->secciones->bloquearConCupo($anioId, $seccionId), Entrada::requerido($v, 'grade_id', 64));
        $tipo = Entrada::opcion(Entrada::requerido($v, 'type'), ReglasNomina::TIPOS);
        $ultima = $this->nominas->ultimaVersion($anioId, $seccion['id'], $tipo);
        ReglasNomina::exigirVersionConfirmada($ultima, $v['expected_version'] ?? 0);
        $estudiantes = $this->nominas->matriculasActivasDeSeccion($anioId, $seccion['id']);
        ReglasNomina::exigirEstudiantes($estudiantes);
        $id = ($this->nuevoId)('nom');
        $this->nominas->insertar([
            'id' => $id, 'number' => ReglasNomina::numero((int)$anio['year_number'], $id), 'year_id' => $anioId,
            'grade_id' => $seccion['grade_id'], 'section_id' => $seccion['id'], 'type' => $tipo, 'version' => $ultima + 1,
            'responsible' => Entrada::requerido($v, 'responsible'), 'resolution' => Entrada::requerido($v, 'resolution'),
            'date' => Entrada::fecha(Entrada::requerido($v, 'date')),
        ], $estudiantes);
        return $this->nominas->detalle($id);
    }
}
