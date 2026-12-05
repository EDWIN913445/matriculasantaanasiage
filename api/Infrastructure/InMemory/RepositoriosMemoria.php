<?php
declare(strict_types=1);
namespace IE22627\Infrastructure\InMemory;

use IE22627\Application\Ports\AnioAcademicoRepository;
use IE22627\Application\Ports\AsistenciaRepository;
use IE22627\Application\Ports\AuditoriaPort;
use IE22627\Application\Ports\AutorizacionPort;
use IE22627\Application\Ports\CuentaEstudianteRepository;
use IE22627\Application\Ports\InscripcionRepository;
use IE22627\Application\Ports\OfertaRepository;
use IE22627\Application\Ports\PagoRepository;
use IE22627\Application\Ports\TurnoRepository;
use IE22627\Application\Ports\EstudianteRepository;
use IE22627\Application\Ports\FaseRepository;
use IE22627\Application\Ports\HorarioRepository;
use IE22627\Application\Ports\MatriculaRepository;
use IE22627\Application\Ports\NominaRepository;
use IE22627\Application\Ports\SeccionRepository;
use IE22627\Application\Ports\TrasladoRepository;
use IE22627\Application\Ports\UnidadDeTrabajo;
use IE22627\Domain\Horario\ReglasHorario;
use IE22627\Domain\Shared\ReglaNegocioError;

// Repositorios en memoria para pruebas unitarias. Implementan los mismos puertos que los adaptadores MySQL.
// Sin PDO ni HTTP: las pruebas de reglas no requieren base de datos.

final class EstudiantesMemoria implements EstudianteRepository
{
    public array $domicilios = [];
    public array $propietarios = [];
    public array $vinculos = [];

    /** @param array<string,array> $estudiantes @param array<string,list<string>> $apoderados */
    public function __construct(public array $estudiantes = [], public array $apoderados = []) {}
    public function bloquear(string $id): ?array { return $this->estudiantes[$id] ?? null; }
    public function apoderadosVinculados(string $estudianteId): array { return $this->apoderados[$estudianteId] ?? []; }
    public function bloquearAnios(): void {}

    public function guardarFicha(string $id, array $ficha, bool $nuevo): void
    {
        $version = $nuevo ? 1 : (int)($this->estudiantes[$id]['version'] ?? 1) + 1;
        $this->estudiantes[$id] = [...$ficha, 'id' => $id, 'version' => $version];
    }

    public function guardarDomicilio(string $id, array $domicilio): void { $this->domicilios[$id] = $domicilio; }

    public function reemplazarApoderados(string $id, array $apoderados): void
    {
        $this->vinculos[$id] = $apoderados;
        $this->apoderados[$id] = array_column($apoderados, 'id');
    }

    public function registrarPropietario(string $id, string $usuarioId): void { $this->propietarios[$id] = $usuarioId; }

    public function reactivar(string $id): void
    {
        $this->estudiantes[$id]['status'] = 'Activo';
        $this->estudiantes[$id]['version'] = (int)($this->estudiantes[$id]['version'] ?? 1) + 1;
    }

    public function detalle(string $id, string $anioContexto = ''): array
    {
        return [...$this->estudiantes[$id], 'guardians' => $this->vinculos[$id] ?? []];
    }
}

final class AniosMemoria implements AnioAcademicoRepository
{
    public function __construct(public array $anios = []) {}
    public function bloquear(string $id): ?array { return $this->anios[$id] ?? null; }
    public function buscar(string $id): ?array { return $this->anios[$id] ?? null; }
    public function guardarInicioDeClases(string $id, ?string $fecha): void { $this->anios[$id]['classes_start_date'] = $fecha; }
}

final class SeccionesMemoria implements SeccionRepository
{
    /** @param array<string,array> $secciones clave: sección; $ocupacion clave año|sección */
    public function __construct(public array $secciones = [], public array $ocupacion = []) {}
    public function bloquearConCupo(string $anioId, string $seccionId): ?array
    {
        $s = $this->secciones[$seccionId] ?? null;
        if ($s === null) {
            return null;
        }
        $s['available'] = max(0, (int)$s['capacity'] - (int)($this->ocupacion[$anioId.'|'.$seccionId] ?? 0));
        return $s;
    }
}

final class FasesMemoria implements FaseRepository
{
    public function __construct(public array $fases = []) {}
    public function bloquear(string $id): ?array { return $this->fases[$id] ?? null; }
}

// Hoja de asistencia simulada: días y estudiantes fijos, registros por estudiante|fecha.
final class AsistenciaMemoria implements AsistenciaRepository
{
    public ?array $mes = null;
    public array $dias = [];
    /** @var array<string,array{id:string,locked:array}> */
    public array $estudiantesHoja = [];
    /** @var array<string,array{mes:string,estado:string}> clave estudiante|fecha */
    public array $registros = [];
    /** @var list<array{student_id:string,year_id:string,date:string}> */
    public array $asistencias = [];

    /** @param list<string> $mesesCerrados claves anio|seccion|fecha */
    public function __construct(public array $mesesCerrados = []) {}

    public function fechaEnMesCerrado(string $anioId, string $seccionId, string $fecha): bool
    {
        return in_array($anioId.'|'.$seccionId.'|'.$fecha, $this->mesesCerrados, true);
    }

    public function hayRegistrosDesde(string $estudianteId, string $anioId, string $fecha): bool
    {
        foreach ($this->asistencias as $a) {
            if ($a['student_id'] === $estudianteId && $a['year_id'] === $anioId && $a['date'] >= $fecha) {
                return true;
            }
        }
        return false;
    }

    public function hoja(array $consulta): array
    {
        $esperadas = 0;
        $registradas = 0;
        foreach ($this->estudiantesHoja as $s) {
            foreach ($this->dias as $d) {
                if (isset($s['locked'][$d['date']])) {
                    continue;
                }
                $esperadas++;
                $r = $this->registros[$s['id'].'|'.$d['date']] ?? null;
                if ($r && $this->mes && $r['mes'] === $this->mes['id']) {
                    $registradas++;
                }
            }
        }
        return ['month' => $this->mes, 'days' => $this->dias, 'students' => array_values($this->estudiantesHoja),
            'filled' => $registradas, 'expected' => $esperadas, 'records' => $this->registros];
    }

    public function crearMes(string $anioId, string $seccionId, int $mes): string
    {
        $this->mes = ['id' => 'am-mem', 'year_id' => $anioId, 'section_id' => $seccionId, 'month' => $mes, 'version' => 0, 'closed_at' => null];
        return 'am-mem';
    }

    public function mesDeRegistro(string $estudianteId, string $fecha): ?string
    {
        return $this->registros[$estudianteId.'|'.$fecha]['mes'] ?? null;
    }

    public function mesesDeRegistros(array $estudianteIds, string $desde, string $hasta): array
    {
        $mapa = [];
        foreach ($this->registros as $clave => $r) {
            [$sid, $fecha] = explode('|', $clave);
            if (in_array($sid, $estudianteIds, true) && $fecha >= $desde && $fecha <= $hasta) {
                $mapa[$clave] = $r['mes'];
            }
        }
        return $mapa;
    }

    public function guardarRegistros(string $mesId, array $filas): void
    {
        foreach ($filas as [$sid, $fecha, $estado]) {
            $this->guardarRegistro($mesId, $sid, $fecha, $estado);
        }
    }

    public function guardarRegistro(string $mesId, string $estudianteId, string $fecha, string $estado): void
    {
        $this->registros[$estudianteId.'|'.$fecha] = ['mes' => $mesId, 'estado' => $estado];
    }

    public function borrarRegistro(string $mesId, string $estudianteId, string $fecha): void
    {
        if (($this->registros[$estudianteId.'|'.$fecha]['mes'] ?? null) === $mesId) {
            unset($this->registros[$estudianteId.'|'.$fecha]);
        }
    }

    public function incrementarVersion(string $mesId): void { $this->mes['version'] = (int)$this->mes['version'] + 1; }
    public function cerrarMes(string $mesId): void { $this->mes['closed_at'] = '2027-01-01 00:00:00'; }
}

final class MatriculasMemoria implements MatriculaRepository
{
    public array $filas = [];
    public array $salidas = [];
    public array $historial = [];
    public array $cambios = [];
    private int $secuencia = 0;

    public function buscarActivaPorEstudianteYAnio(string $estudianteId, string $anioId): ?array
    {
        foreach ($this->filas as $f) {
            if ($f['student_id'] === $estudianteId && $f['year_id'] === $anioId && $f['status'] === 'Activo') {
                return $f;
            }
        }
        return null;
    }

    public function ultimaFechaDeSalida(string $estudianteId, string $anioId): ?string
    {
        return $this->salidas[$estudianteId.'|'.$anioId] ?? null;
    }

    public function insertar(array $m, string $motivoHistorial): array
    {
        // Emula la restricción UNIQUE de matrícula activa por estudiante y año.
        if ($this->buscarActivaPorEstudianteYAnio($m['student_id'], $m['year_id']) !== null) {
            throw new \PDOException('Duplicado de matrícula activa', 23000);
        }
        $id = 'enr-mem-'.(++$this->secuencia);
        $fila = [...$m, 'id' => $id, 'status' => 'Activo', 'number' => 'M-MEM-'.$this->secuencia, 'motivo' => $motivoHistorial];
        unset($fila['year_number']);
        $this->filas[$id] = $fila;
        return $fila;
    }

    public function buscar(string $id): ?array { return $this->filas[$id] ?? null; }
    public function bloquear(string $id): ?array { return $this->filas[$id] ?? null; }

    public function buscarDeEstudiante(string $id, string $estudianteId): ?array
    {
        $f = $this->filas[$id] ?? null;
        return $f && $f['student_id'] === $estudianteId ? $f : null;
    }

    public function activasDelEstudiante(string $estudianteId, ?string $anioId = null): array
    {
        return array_values(array_filter($this->filas, fn($f) => $f['student_id'] === $estudianteId && $f['status'] === 'Activo' && ($anioId === null || $f['year_id'] === $anioId)));
    }

    public function aniosConMatriculaActiva(string $estudianteId): array
    {
        $anios = array_unique(array_column($this->activasDelEstudiante($estudianteId), 'year_id'));
        sort($anios);
        return $anios;
    }

    public function ultimoEstadoEnAnio(string $estudianteId, string $anioId): ?string
    {
        $filas = array_values(array_filter($this->filas, fn($f) => $f['student_id'] === $estudianteId && $f['year_id'] === $anioId));
        usort($filas, fn($a, $b) => [$b['enrollment_date'], $b['id']] <=> [$a['enrollment_date'], $a['id']]);
        return $filas[0]['status'] ?? null;
    }

    public function tieneMatriculaActiva(string $estudianteId): bool { return (bool)$this->activasDelEstudiante($estudianteId); }

    public function tieneMatriculas(string $estudianteId): bool
    {
        return (bool)array_filter($this->filas, fn($f) => $f['student_id'] === $estudianteId);
    }

    public function cambiarEstado(string $id, string $anterior, string $nuevo, string $motivo, string $fecha): void
    {
        $this->filas[$id]['status'] = $nuevo;
        $this->registrarHistorial($id, $anterior, $nuevo, $motivo, $fecha);
    }

    public function registrarHistorial(string $id, ?string $anterior, string $nuevo, string $motivo, string $fecha): void
    {
        $this->historial[] = compact('id', 'anterior', 'nuevo', 'motivo', 'fecha');
    }

    public function ultimaFechaDeCambio(string $matriculaId): ?string
    {
        $fechas = array_column(array_filter($this->cambios, fn($c) => $c['enrollment_id'] === $matriculaId), 'date');
        return $fechas ? max($fechas) : null;
    }

    public function registrarCambioDeSeccion(array $cambio): string
    {
        $id = 'chg-mem-'.(count($this->cambios) + 1);
        $this->cambios[$id] = $cambio;
        return $id;
    }

    public function actualizarSeccion(string $matriculaId, string $seccionId): void { $this->filas[$matriculaId]['section_id'] = $seccionId; }
}

// Autorización simulada: ámbitos permitidos como claves año|sección; null = sin restricción.
final class AutorizacionMemoria implements AutorizacionPort
{
    public function __construct(
        public ?string $actor = 'usr-mem',
        public bool $administrador = true,
        public ?array $ambitos = null,
        public array $fueraDeAmbito = [],
    ) {}

    public function actorId(): ?string { return $this->actor; }
    public function esAdministrador(): bool { return $this->administrador; }

    public function asegurarAmbito(string $anioId, string $seccionId): void
    {
        if ($this->ambitos !== null && !in_array($anioId.'|'.$seccionId, $this->ambitos, true)) {
            throw ReglaNegocioError::prohibido('No tiene acceso a la sección solicitada.');
        }
    }

    public function asegurarAmbitoEstudiante(string $estudianteId): void {}
    public function tieneMatriculasFueraDeAmbito(string $estudianteId): bool { return in_array($estudianteId, $this->fueraDeAmbito, true); }
}

final class TrasladosMemoria implements TrasladoRepository
{
    public array $traslados = [];
    public function __construct(public array $instituciones = []) {}
    public function institucionExiste(string $id): bool { return in_array($id, $this->instituciones, true); }

    public function insertar(array $traslado, array $documentos): string
    {
        $id = 'tra-mem-'.(count($this->traslados) + 1);
        $this->traslados[$id] = [...$traslado, 'documents' => $documentos];
        return $id;
    }
}

final class NominasMemoria implements NominaRepository
{
    public array $nominas = [];
    public array $envios = [];
    /** @param array<string,list<array>> $activas clave año|sección */
    public function __construct(public array $activas = []) {}

    public function ultimaVersion(string $anioId, string $seccionId, string $tipo): int
    {
        $v = 0;
        foreach ($this->nominas as $n) {
            if ($n['year_id'] === $anioId && $n['section_id'] === $seccionId && $n['type'] === $tipo) {
                $v = max($v, (int)$n['version']);
            }
        }
        return $v;
    }

    public function matriculasActivasDeSeccion(string $anioId, string $seccionId): array { return $this->activas[$anioId.'|'.$seccionId] ?? []; }

    public function insertar(array $nomina, array $estudiantes): string
    {
        $this->nominas[$nomina['id']] = [...$nomina, 'status' => 'Generada', 'students' => $estudiantes];
        return $nomina['id'];
    }

    public function bloquear(string $id): ?array { return $this->nominas[$id] ?? null; }

    public function registrarEnvio(string $id, string $usuarioId): void
    {
        $this->envios[$id] ??= $usuarioId;
        $this->nominas[$id]['status'] = 'Enviada';
    }

    public function detalle(string $id): array { return $this->nominas[$id]; }
}

final class HorarioMemoria implements HorarioRepository
{
    public array $bloques = [];
    private int $secuencia = 0;

    public function __construct(
        public array $docentesActivos = [],
        public array $areas = [],
        public array $turnos = [],
        public ?array $plan = null,
        public array $cursos = [],
        public array $aulas = [],
        public int $minutosHora = 45,
    ) {}

    public function curso(string $cursoId): ?array { return $this->cursos[$cursoId] ?? null; }

    public function cursoPorNombre(string $seccionId, string $nombre): ?array
    {
        $matches=array_values(array_filter($this->cursos, fn($c)=>$c['section_id']===$seccionId && $c['course_name']===$nombre && ($c['status']??'Activo')==='Activo'));
        return count($matches)===1?$matches[0]:null;
    }

    public function minutosProgramados(string $anioId, string $cursoId, string $excluirId): int
    {
        $total = 0;
        foreach ($this->bloques as $b) {
            if ($b['year_id'] === $anioId && ($b['course_id'] ?? null) === $cursoId && $b['id'] !== $excluirId) {
                $total += ReglasHorario::minutos($b['start_time'], $b['end_time']);
            }
        }
        return $total;
    }

    public function minutosPorHoraPedagogica(string $anioId): int { return $this->minutosHora; }

    public function existeCruceDeAmbiente(string $anioId, int $dia, string $excluirId, string $inicio, string $fin, string $seccionId): bool
    {
        $aula = $this->aulas[$seccionId] ?? null;
        foreach ($this->bloques as $b) {
            if ($aula !== null && $b['id'] !== $excluirId && $b['section_id'] !== $seccionId && ($this->aulas[$b['section_id']] ?? null) === $aula
                && $b['year_id'] === $anioId && (int)$b['weekday'] === $dia && ReglasHorario::seSuperponen($inicio, $fin, $b['start_time'], $b['end_time'])) {
                return true;
            }
        }
        return false;
    }

    public function bloquear(string $id): ?array { return $this->bloques[$id] ?? null; }
    public function eliminar(string $id): void { unset($this->bloques[$id]); }
    public function docenteActivo(string $docenteId): bool { return in_array($docenteId, $this->docentesActivos, true); }
    public function areaDeSeccion(string $seccionId, string $area): bool { return in_array($seccionId.'|'.$area, $this->areas, true); }
    public function turnoDeSeccion(string $anioId, string $seccionId): ?array { return $this->turnos[$anioId.'|'.$seccionId] ?? null; }
    public function planSemanal(string $anioId): ?array { return $this->plan; }

    public function existeCruce(string $anioId, int $dia, string $excluirId, string $inicio, string $fin, string $docenteId, string $seccionId): bool
    {
        foreach ($this->bloques as $b) {
            if ($b['id'] !== $excluirId && $b['year_id'] === $anioId && (int)$b['weekday'] === $dia
                && ReglasHorario::seSuperponen($inicio, $fin, $b['start_time'], $b['end_time'])
                && ($b['staff_id'] === $docenteId || $b['section_id'] === $seccionId)) {
                return true;
            }
        }
        return false;
    }

    public function guardar(?string $id, array $bloque): array
    {
        $id ??= 'block-mem-'.(++$this->secuencia);
        $this->bloques[$id] = [...$bloque, 'id' => $id];
        return $this->bloques[$id];
    }
}

final class UnidadDeTrabajoMemoria implements UnidadDeTrabajo
{
    public function ejecutar(callable $operacion): mixed { return $operacion(); }
}

final class AuditoriaMemoria implements AuditoriaPort
{
    public array $eventos = [];
    public function registrar(string $accion, string $detalle, ?string $usuarioId = null): void
    {
        $this->eventos[] = compact('accion', 'detalle', 'usuarioId');
    }
}

// ---- Fases 3 a 5

final class PagosMemoria implements PagoRepository
{
    public array $pagos = [];
    public array $eventos = [];
    public array $notificaciones = [];
    /** @var array<string,list<array>> apoderados por matrícula */
    public array $apoderados = [];
    private int $secuencia = 0;

    /** @param array<string,array> $configuraciones clave año */
    public function __construct(public array $configuraciones = []) {}

    public function buscarPorMatricula(string $matriculaId): ?array
    {
        foreach ($this->pagos as $p) {
            if ($p['enrollment_id'] === $matriculaId) {
                return $p;
            }
        }
        return null;
    }

    public function bloquearPorMatricula(string $matriculaId): ?array { return $this->buscarPorMatricula($matriculaId); }

    public function crearPendiente(string $matriculaId, ?string $actorId): array
    {
        $id = 'pay-mem-' . (++$this->secuencia);
        return $this->pagos[$id] = ['id' => $id, 'enrollment_id' => $matriculaId, 'reference' => \IE22627\Domain\Pago\ReglasPago::referencia('2027', sprintf('%08X', $this->secuencia)), 'status' => 'PENDIENTE', 'method' => null, 'operation_code' => null, 'amount' => null, 'confirmed_by' => null];
    }

    public function apoderadosDeMatricula(string $matriculaId): array { return $this->apoderados[$matriculaId] ?? []; }

    public function registrarOperacion(string $pagoId, string $metodo, string $codigo, string $importe, ?string $actorId, array $pagador, string $canal): void
    {
        $this->pagos[$pagoId] = [...$this->pagos[$pagoId], ...$pagador, 'method' => $metodo, 'operation_code' => $codigo, 'amount' => $importe, 'registered_by' => $actorId, 'reported_channel' => $canal, 'status' => 'PENDIENTE', 'failure_reason' => null, 'failed_by' => null];
    }

    public function confirmar(string $pagoId, string $actorId, array $verificacion): void
    {
        $this->pagos[$pagoId] = [...$this->pagos[$pagoId], ...$verificacion, 'status' => 'CONFIRMADO', 'confirmed_by' => $actorId, 'verification_method' => 'Manual', 'failure_reason' => null, 'failed_by' => null];
    }

    public function anularConfirmacion(string $pagoId): void
    {
        $this->pagos[$pagoId] = [...$this->pagos[$pagoId], 'status' => 'PENDIENTE', 'confirmed_by' => null, 'verification_method' => null, 'verified_payer_name' => null, 'verified_amount' => null];
    }

    public function marcarFallido(string $pagoId, string $actorId, string $motivo): void
    {
        $this->pagos[$pagoId] = [...$this->pagos[$pagoId], 'status' => 'FALLIDO', 'failure_reason' => $motivo, 'failed_by' => $actorId, 'confirmed_by' => null, 'verification_method' => null, 'verified_payer_name' => null, 'verified_amount' => null];
    }

    public function reabrir(string $pagoId): void
    {
        $this->pagos[$pagoId] = [...$this->pagos[$pagoId], 'status' => 'PENDIENTE', 'failure_reason' => null, 'failed_by' => null];
    }

    public function codigoUsado(string $codigo, string $excluirPagoId): bool
    {
        foreach ($this->pagos as $p) {
            if ($p['operation_code'] === $codigo && $p['id'] !== $excluirPagoId) {
                return true;
            }
        }
        return false;
    }

    public function registrarEvento(string $pagoId, string $accion, ?string $actorId, string $detalle, string $resultado = 'EXITO'): void
    {
        $this->eventos[] = compact('pagoId', 'accion', 'actorId', 'detalle', 'resultado');
    }

    public function configuracion(string $anioId): ?array { return $this->configuraciones[$anioId] ?? null; }
    public function guardarConfiguracion(string $anioId, array $config, string $actorId): void { $this->configuraciones[$anioId] = [...$config, 'year_id' => $anioId]; }
    public function detalle(string $pagoId): array { return $this->pagos[$pagoId]; }

    public function bloquearPorReferencia(string $referencia): ?array
    {
        foreach ($this->pagos as $p) {
            if (($p['reference'] ?? null) === $referencia) {
                return $p;
            }
        }
        return null;
    }

    public function registrarNotificacion(string $proveedor, array $n, string $hashCuerpo): ?int
    {
        foreach ($this->notificaciones as $id => $existente) {
            if ($existente['provider'] === $proveedor && $existente['event_id'] === $n['event_id']) {
                $this->notificaciones[$id]['times_received']++;
                return null;
            }
        }
        $id = count($this->notificaciones) + 1;
        $this->notificaciones[$id] = ['provider' => $proveedor, 'event_id' => $n['event_id'], 'times_received' => 1, 'outcome' => 'RECIBIDO', 'payment_id' => null];
        return $id;
    }

    public function cerrarNotificacion(int $id, string $resultado, string $detalle, ?string $pagoId): void
    {
        $this->notificaciones[$id] = [...$this->notificaciones[$id], 'outcome' => $resultado, 'detail' => $detalle, 'payment_id' => $pagoId];
    }

    public function confirmarPorPasarela(string $pagoId, string $proveedor, array $n): void
    {
        $p = $this->pagos[$pagoId];
        $this->pagos[$pagoId] = [...$p, 'status' => 'CONFIRMADO', 'confirmed_by' => null, 'verification_method' => 'Pasarela', 'failure_reason' => null, 'failed_by' => null, 'verified_payer_name' => $n['payer_name'], 'verified_amount' => $n['amount'], 'provider' => $proveedor, 'amount' => $p['amount'] ?? $n['amount'], 'method' => $p['method'] ?? $n['method'], 'operation_code' => $p['operation_code'] ?? $n['operation_code']];
    }
}

final class TurnosMemoria implements TurnoRepository
{
    public array $elecciones = [];
    public function confirmarEleccion(string $matriculaId, string $seccionId, string $turnoId, ?string $actorId): void { $this->elecciones[$matriculaId] = [$seccionId,$turnoId]; }
    public function eleccionConfirmada(string $matriculaId, string $seccionId, string $turnoId): bool { return ($this->elecciones[$matriculaId] ?? null) === [$seccionId,$turnoId]; }

    public array $cambios = [];

    /**
     * @param array $turnos lista de turnos [id, name] disponibles para el grado
     * @param array<string,string> $turnoPorSeccion clave sección => id de turno
     * @param array<string,array> $secciones clave sección: id, grade_id, section_name, capacity, estados
     * @param array<string,int> $ocupacion clave sección
     */
    public function __construct(
        public array $turnos = [],
        public array $turnoPorSeccion = [],
        public array $secciones = [],
        public array $ocupacion = [],
    ) {}

    public function turnosDelGrado(string $anioId, string $gradoId): array { return $this->turnos; }

    public function turnoDeSeccion(string $anioId, string $seccionId): ?array
    {
        foreach ($this->turnos as $t) {
            if ($t['id'] === ($this->turnoPorSeccion[$seccionId] ?? null)) {
                return $t;
            }
        }
        return null;
    }

    public function seccionesDelGradoEnTurno(string $anioId, string $gradoId, string $turnoId): array
    {
        $lista = [];
        foreach ($this->secciones as $id => $s) {
            if ($s['grade_id'] === $gradoId && ($this->turnoPorSeccion[$id] ?? null) === $turnoId) {
                $lista[] = [...$s, 'available' => max(0, (int)$s['capacity'] - (int)($this->ocupacion[$id] ?? 0))];
            }
        }
        return $lista;
    }

    public function cambioPorTurno(string $matriculaId): ?array
    {
        foreach ($this->cambios as $c) {
            if ($c['enrollment_id'] === $matriculaId && $c['origin'] === 'Turno') {
                return $c;
            }
        }
        return null;
    }

    public function hayCambiosManuales(string $matriculaId): bool
    {
        foreach ($this->cambios as $c) {
            if ($c['enrollment_id'] === $matriculaId && $c['origin'] === 'Manual') {
                return true;
            }
        }
        return false;
    }

    public function guardarCambioPorTurno(?string $cambioId, array $cambio): void
    {
        $id = $cambioId ?? 'chg-turno-' . (count($this->cambios) + 1);
        $this->cambios[$id] = [...($this->cambios[$id] ?? []), ...$cambio, 'id' => $id, 'origin' => 'Turno'];
    }

    public function eliminarCambio(string $cambioId): void { unset($this->cambios[$cambioId]); }
    public function eliminarEleccion(string $matriculaId): void { unset($this->elecciones[$matriculaId]); }
}

final class OfertasMemoria implements OfertaRepository
{
    /** @param array<string,list<array>> $cursos clave sección */
    public function __construct(public array $cursos = []) {}
    public function cursosConBloques(string $anioId, string $seccionId): array { return $this->cursos[$seccionId] ?? []; }
}

final class InscripcionesMemoria implements InscripcionRepository
{
    public array $inscripciones = [];
    public function inscritasDeMatricula(string $matriculaId): array { return $this->inscripciones[$matriculaId] ?? []; }
    public function reemplazarInscripciones(string $matriculaId, array $cursoIds, ?string $actorId): void { $this->inscripciones[$matriculaId] = $cursoIds; }
    public function borrarDeMatricula(string $matriculaId): void { unset($this->inscripciones[$matriculaId]); }
    public array $historial = [];
    public function archivarYRetirar(string $matriculaId, string $motivo, ?string $actorId): int
    {
        $n = count($this->inscripciones[$matriculaId] ?? []);
        foreach ($this->inscripciones[$matriculaId] ?? [] as $curso) {
            $this->historial[] = ['enrollment_id' => $matriculaId, 'course_id' => $curso, 'reason' => $motivo, 'removed_by' => $actorId];
        }
        unset($this->inscripciones[$matriculaId]);
        return $n;
    }
}

final class CuentasMemoria implements CuentaEstudianteRepository
{
    public function __construct(public array $cuentas = [], public array $matriculas = []) {}
    public function estudianteDeUsuario(string $usuarioId): ?string { return $this->cuentas[$usuarioId] ?? null; }

    public function matriculaVigente(string $estudianteId): ?array
    {
        foreach ($this->matriculas as $m) {
            if ($m['student_id'] === $estudianteId) {
                return $m;
            }
        }
        return null;
    }

    public function resumenMatricula(string $matriculaId): ?array { return $this->matriculas[$matriculaId] ?? null; }
}