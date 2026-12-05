<?php
declare(strict_types=1);
// Composición de dependencias: único lugar donde se eligen los adaptadores concretos.
use IE22627\Application\Ports\AutorizacionPort;
use IE22627\Application\Ports\AnioAcademicoRepository;
use IE22627\Application\Ports\CuentaEstudianteRepository;
use IE22627\Application\Ports\PagoRepository;
use IE22627\Application\UseCases\CambiarSeccion;
use IE22627\Application\UseCases\ConfigurarPagos;
use IE22627\Application\UseCases\ConfirmarPago;
use IE22627\Application\UseCases\ConsultarMatriculaEnLinea;
use IE22627\Application\UseCases\ElegirTurno;
use IE22627\Application\UseCases\InscribirCursos;
use IE22627\Application\UseCases\ProcesarNotificacionPago;
use IE22627\Application\UseCases\RegistrarPago;
use IE22627\Application\UseCases\CrearMatricula;
use IE22627\Application\UseCases\EnviarNomina;
use IE22627\Application\UseCases\GenerarNomina;
use IE22627\Application\UseCases\GuardarAsistencia;
use IE22627\Application\UseCases\GuardarEstudiante;
use IE22627\Application\UseCases\ProgramarBloqueHorario;
use IE22627\Application\UseCases\RegistrarTraslado;
use IE22627\Infrastructure\Mysql\AutorizacionPortal;
use IE22627\Infrastructure\Mysql\MysqlAnioAcademicoRepository;
use IE22627\Infrastructure\Mysql\MysqlCuentaEstudianteRepository;
use IE22627\Infrastructure\Mysql\MysqlInscripcionRepository;
use IE22627\Infrastructure\Mysql\MysqlOfertaRepository;
use IE22627\Infrastructure\Mysql\MysqlPagoRepository;
use IE22627\Infrastructure\Mysql\MysqlTurnoRepository;
use IE22627\Infrastructure\Mysql\MysqlAsistenciaRepository;
use IE22627\Infrastructure\Mysql\MysqlAuditoria;
use IE22627\Infrastructure\Mysql\MysqlAutorizacion;
use IE22627\Infrastructure\Mysql\MysqlEstudianteRepository;
use IE22627\Infrastructure\Mysql\MysqlFaseRepository;
use IE22627\Infrastructure\Mysql\MysqlHorarioRepository;
use IE22627\Infrastructure\Mysql\MysqlMatriculaRepository;
use IE22627\Infrastructure\Mysql\MysqlNominaRepository;
use IE22627\Infrastructure\Mysql\MysqlSeccionRepository;
use IE22627\Infrastructure\Mysql\MysqlTrasladoRepository;
use IE22627\Infrastructure\Mysql\MysqlUnidadDeTrabajo;

function componerCrearMatricula(PDO $db): CrearMatricula
{
    return new CrearMatricula(
        new MysqlAnioAcademicoRepository($db),
        new MysqlEstudianteRepository($db),
        new MysqlSeccionRepository($db),
        new MysqlFaseRepository($db),
        new MysqlMatriculaRepository($db),
        new MysqlAsistenciaRepository($db),
        new MysqlPagoRepository($db),
        actorActualId($db),
    );
}

function componerGuardarEstudiante(PDO $db): GuardarEstudiante
{
    return new GuardarEstudiante(
        new MysqlEstudianteRepository($db),
        new MysqlMatriculaRepository($db),
        new MysqlAnioAcademicoRepository($db),
        new MysqlAsistenciaRepository($db),
        new MysqlAutorizacion($db),
        fn(string $prefijo): string => uid($prefijo),
        fn(): string => date('Y-m-d'),
    );
}

function componerCambiarSeccion(PDO $db): CambiarSeccion
{
    return new CambiarSeccion(
        new MysqlMatriculaRepository($db),
        new MysqlAnioAcademicoRepository($db),
        new MysqlSeccionRepository($db),
        new MysqlAsistenciaRepository($db),
        new MysqlAutorizacion($db),
        new MysqlTurnoRepository($db),
        new MysqlInscripcionRepository($db),
    );
}

function componerRegistrarTraslado(PDO $db): RegistrarTraslado
{
    return new RegistrarTraslado(
        new MysqlTrasladoRepository($db),
        new MysqlEstudianteRepository($db),
        new MysqlMatriculaRepository($db),
        new MysqlAnioAcademicoRepository($db),
        new MysqlAsistenciaRepository($db),
        new MysqlAutorizacion($db),
    );
}

function componerGuardarAsistencia(PDO $db): GuardarAsistencia
{
    return new GuardarAsistencia(
        new MysqlAsistenciaRepository($db),
        new MysqlAnioAcademicoRepository($db),
        new MysqlSeccionRepository($db),
    );
}

function componerGenerarNomina(PDO $db): GenerarNomina
{
    return new GenerarNomina(
        new MysqlNominaRepository($db),
        new MysqlAnioAcademicoRepository($db),
        new MysqlSeccionRepository($db),
        fn(string $prefijo): string => uid($prefijo),
    );
}

function componerEnviarNomina(PDO $db): EnviarNomina
{
    return new EnviarNomina(new MysqlNominaRepository($db), new MysqlAutorizacion($db), new MysqlAuditoria($db));
}

function componerProgramarBloqueHorario(PDO $db): ProgramarBloqueHorario
{
    return new ProgramarBloqueHorario(
        new MysqlHorarioRepository($db),
        new MysqlAnioAcademicoRepository($db),
        new MysqlSeccionRepository($db),
    );
}

function actorActualId(PDO $db): ?string
{
    return function_exists('currentActor') ? (currentActor($db)['id'] ?? null) : null;
}

// Fases 3 a 5. $portal elige la autorización del portal del estudiante (pertenencia ya verificada).
function autorizacionMysql(PDO $db, bool $portal): AutorizacionPort
{
    return $portal ? new AutorizacionPortal($db) : new MysqlAutorizacion($db);
}

function componerRegistrarPago(PDO $db, bool $portal = false): RegistrarPago
{
    return new RegistrarPago(new MysqlPagoRepository($db), new MysqlMatriculaRepository($db), new MysqlAnioAcademicoRepository($db), autorizacionMysql($db, $portal), $portal ? 'Portal' : 'Secretaria');
}

// Confirmación automática por pasarela: la firma la valida NotificacionesPagoController.
function componerProcesarNotificacionPago(PDO $db): ProcesarNotificacionPago
{
    return new ProcesarNotificacionPago(new MysqlPagoRepository($db), new MysqlMatriculaRepository($db));
}

function componerConfirmarPago(PDO $db): ConfirmarPago
{
    return new ConfirmarPago(new MysqlPagoRepository($db), new MysqlMatriculaRepository($db), new MysqlAnioAcademicoRepository($db), new MysqlAutorizacion($db));
}

function componerConfigurarPagos(PDO $db): ConfigurarPagos
{
    return new ConfigurarPagos(new MysqlPagoRepository($db), new MysqlAnioAcademicoRepository($db), new MysqlAuditoria($db));
}

function componerElegirTurno(PDO $db, bool $portal = false): ElegirTurno
{
    return new ElegirTurno(
        new MysqlMatriculaRepository($db), new MysqlAnioAcademicoRepository($db), new MysqlPagoRepository($db),
        new MysqlTurnoRepository($db), new MysqlAsistenciaRepository($db), new MysqlInscripcionRepository($db),
        autorizacionMysql($db, $portal), fn(): string => date('Y-m-d'), $portal,
    );
}

function componerInscribirCursos(PDO $db, bool $portal = false): InscribirCursos
{
    return new InscribirCursos(
        new MysqlMatriculaRepository($db), new MysqlAnioAcademicoRepository($db), new MysqlPagoRepository($db),
        new MysqlTurnoRepository($db), new MysqlOfertaRepository($db), new MysqlInscripcionRepository($db),
        autorizacionMysql($db, $portal),
    );
}

function componerConsultarMatriculaEnLinea(PDO $db): ConsultarMatriculaEnLinea
{
    return new ConsultarMatriculaEnLinea(
        componerRepositorioCuentaEstudiante($db), componerRepositorioPagos($db), new MysqlTurnoRepository($db),
        new MysqlOfertaRepository($db), new MysqlInscripcionRepository($db), fn(): string => date('Y-m-d'),
    );
}

function componerRepositorioCuentaEstudiante(PDO $db): CuentaEstudianteRepository
{
    return new MysqlCuentaEstudianteRepository($db);
}

function componerRepositorioPagos(PDO $db): PagoRepository
{
    return new MysqlPagoRepository($db);
}

function componerRepositorioAnioAcademico(PDO $db): AnioAcademicoRepository
{
    return new MysqlAnioAcademicoRepository($db);
}

function unidadDeTrabajoMysql(PDO $db): MysqlUnidadDeTrabajo
{
    return new MysqlUnidadDeTrabajo($db);
}
