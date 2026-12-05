<?php
declare(strict_types=1);
namespace IE22627\Application\UseCases;

use IE22627\Application\Entrada;
use IE22627\Application\Ports\AnioAcademicoRepository;
use IE22627\Application\Ports\AsistenciaRepository;
use IE22627\Application\Ports\SeccionRepository;
use IE22627\Domain\Asistencia\ReglasAsistencia;
use IE22627\Domain\Matricula\ReglasSeccion;
use IE22627\Domain\Shared\Anio;

// Caso de uso: guardar celdas de asistencia mensual y, opcionalmente, cerrar el mes.
// Toda la operación es atómica: un error revierte cada celda. Requiere transacción externa.
final class GuardarAsistencia
{
    public function __construct(
        private readonly AsistenciaRepository $asistencia,
        private readonly AnioAcademicoRepository $anios,
        private readonly SeccionRepository $secciones,
    ) {}

    public function ejecutar(array $v, bool $cerrar = false): array
    {
        $anioId = Entrada::requerido($v, 'year_id', 64);
        Anio::exigir($this->anios->bloquear($anioId));
        $seccionId = Entrada::requerido($v, 'section_id', 64);
        ReglasSeccion::exigirCompatible($this->secciones->bloquearConCupo($anioId, $seccionId));
        $hoja = $this->asistencia->hoja($v);
        $mes = $hoja['month'];
        ReglasAsistencia::exigirMesAbierto($mes);
        ReglasAsistencia::exigirVersion($v['version'] ?? 0, $mes);
        $cambios = ReglasAsistencia::cambios($v['changes'] ?? []);
        $mesId = $mes ? $mes['id'] : $this->asistencia->crearMes($anioId, $seccionId, (int)$v['month']);
        $porId = array_column($hoja['students'], null, 'id');
        $fechas = array_column($hoja['days'], 'date');
        // Se validan todas las celdas antes de escribir; los registros existentes se leen en una sola consulta.
        $celdas = array_map(fn($c) => ReglasAsistencia::celda($c, $porId, $fechas), $cambios);
        $existentes = $celdas && $fechas ? $this->asistencia->mesesDeRegistros(array_values(array_unique(array_column($celdas, 0))), min($fechas), max($fechas)) : [];
        $guardar = [];
        foreach ($celdas as [$sid, $fecha, $estado]) {
            if ($estado === null) {
                $this->asistencia->borrarRegistro($mesId, $sid, $fecha);
                continue;
            }
            ReglasAsistencia::exigirMismaSeccion($existentes[$sid . '|' . $fecha] ?? null, $mesId);
            $guardar[] = [$sid, $fecha, $estado];
        }
        $this->asistencia->guardarRegistros($mesId, $guardar);
        $this->asistencia->incrementarVersion($mesId);
        if ($cerrar) {
            $control = $this->asistencia->hoja($v);
            ReglasAsistencia::exigirCompletoParaCerrar((int)$control['filled'], (int)$control['expected']);
            $this->asistencia->cerrarMes($mesId);
        }
        return $this->asistencia->hoja($v);
    }
}
