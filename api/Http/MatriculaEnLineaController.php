<?php
declare(strict_types=1);
namespace IE22627\Http;

// Controlador de la matrícula en línea (Fases 4 y 5). Las acciones del personal aplican su
// ámbito año/sección; las del portal resuelven la matrícula desde la cuenta del estudiante,
// de modo que un estudiante nunca opera sobre una matrícula ajena aunque envíe otro id.
final class MatriculaEnLineaController
{
    public static function consultar(\PDO $db, string $matriculaId): array
    {
        return ErroresHttp::ejecutar(fn() => componerConsultarMatriculaEnLinea($db)->ejecutar($matriculaId));
    }

    public static function elegirTurno(\PDO $db, array $v, bool $portal = false): array
    {
        return ErroresHttp::ejecutar(fn() => unidadDeTrabajoMysql($db)->ejecutar(fn() => componerElegirTurno($db, $portal)->ejecutar($v)));
    }

    public static function inscribir(\PDO $db, array $v, bool $portal = false): array
    {
        return ErroresHttp::ejecutar(fn() => unidadDeTrabajoMysql($db)->ejecutar(fn() => componerInscribirCursos($db, $portal)->ejecutar($v)));
    }

    // ---- Portal del estudiante (Fase 4)

    public static function matriculaDelPortal(\PDO $db, array $v): string
    {
        $actor = currentActor($db);
        $cuentas = componerRepositorioCuentaEstudiante($db);
        $estudiante = $cuentas->estudianteDeUsuario((string)($actor['id'] ?? ''));
        if (!$estudiante) {
            fail('Su cuenta no está vinculada a un estudiante. Comuníquese con Administración.', 403);
        }
        $m = $cuentas->matriculaVigente($estudiante);
        if (!$m) {
            fail('Aún no tiene una matrícula registrada. Comuníquese con Secretaría.', 404);
        }
        if (!empty($v['enrollment_id']) && $v['enrollment_id'] !== $m['id']) {
            fail('La matrícula indicada no pertenece a su cuenta.', 403);
        }
        return $m['id'];
    }

    public static function portal(\PDO $db): array
    {
        return self::consultar($db, self::matriculaDelPortal($db, $_GET));
    }

    public static function portalPago(\PDO $db, array $v): array
    {
        $v['enrollment_id'] = self::matriculaDelPortal($db, $v);
        return ErroresHttp::ejecutar(fn() => unidadDeTrabajoMysql($db)->ejecutar(fn() => componerRegistrarPago($db, true)->ejecutar($v)));
    }

    public static function portalTurno(\PDO $db, array $v): array
    {
        $v['enrollment_id'] = self::matriculaDelPortal($db, $v);
        return self::elegirTurno($db, $v, true);
    }

    public static function portalCursos(\PDO $db, array $v): array
    {
        $v['enrollment_id'] = self::matriculaDelPortal($db, $v);
        return self::inscribir($db, $v, true);
    }
}
