<?php
declare(strict_types=1);
namespace IE22627\Domain\Estudiante;

use IE22627\Domain\Shared\Validacion;
use IE22627\Domain\Shared\ReglaNegocioError;

// Reglas de la ficha del estudiante y sus apoderados (RF01, RN03, RN09). Sin PDO ni HTTP.
final class ReglasEstudiante
{
    public const ESTADOS = ['Activo', 'Retirado', 'Trasladado', 'Fallecido'];

    // Valida y normaliza la ficha. $hoy permite pruebas deterministas.
    public static function ficha(array $v, string $hoy): array
    {
        $tipo = Validacion::opcion(Validacion::requerido($v, 'document_type'), ['DNI', 'Otro', 'Código']);
        $documento = $tipo === 'Código' ? null : Validacion::requerido($v, 'document_number', 40);
        if ($tipo === 'DNI' && !preg_match('/^\d{8}$/', (string)$documento)) {
            throw new ReglaNegocioError('El DNI debe tener 8 dígitos.');
        }
        $codigo = Validacion::requerido($v, 'code', 40);
        $nombres = Validacion::requerido($v, 'first_name', 120);
        $apellidos = Validacion::requerido($v, 'last_name');
        $nacimiento = Validacion::fecha(Validacion::requerido($v, 'birth_date'));
        if ($nacimiento > $hoy || $nacimiento < '1900-01-01') {
            throw new ReglaNegocioError('Fecha de nacimiento fuera de rango.');
        }
        $estado = Validacion::opcion(Validacion::requerido($v, 'status'), self::ESTADOS);
        return [
            'code' => $codigo, 'document_type' => $tipo, 'document_number' => $documento,
            'first_name' => $nombres, 'last_name' => $apellidos, 'birth_date' => $nacimiento, 'status' => $estado,
        ];
    }

    // RN03: entre uno y diez apoderados, exactamente uno principal.
    public static function apoderados(mixed $apoderados): array
    {
        if (!is_array($apoderados) || count($apoderados) < 1 || count($apoderados) > 10) {
            throw new ReglaNegocioError('Registre entre uno y diez representantes.');
        }
        if (count(array_filter($apoderados, fn($g) => !empty($g['is_primary']))) !== 1) {
            throw new ReglaNegocioError('Seleccione exactamente un representante principal.');
        }
        return $apoderados;
    }

    // RN03: cada apoderado requiere nombre y parentesco; el correo, si existe, debe ser válido.
    // Los ids enviados deben pertenecer a los ya vinculados y no repetirse.
    public static function apoderado(array $g, array $vinculados, array $vistos, callable $nuevoId): array
    {
        $id = $g['id'] ?? '';
        if ($id && !in_array($id, $vinculados, true)) {
            throw new ReglaNegocioError('Representante ajeno al estudiante.');
        }
        $id = $id ?: $nuevoId();
        if (in_array($id, $vistos, true)) {
            throw new ReglaNegocioError('Representante repetido.');
        }
        $correo = Validacion::opcional($g, 'email', 160);
        if ($correo && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            throw new ReglaNegocioError('Correo del representante no válido.');
        }
        $telefono = Validacion::opcional($g, 'phone', 40);
        if (!$telefono && !$correo) {
            throw new ReglaNegocioError('Registre al menos un teléfono o correo del representante.');
        }
        return [
            'id' => $id, 'name' => Validacion::requerido($g, 'name'), 'document' => Validacion::opcional($g, 'document', 40),
            'phone' => Validacion::opcional($g, 'phone', 40), 'email' => $correo,
            'relationship' => Validacion::requerido($g, 'relationship', 60), 'is_primary' => empty($g['is_primary']) ? 0 : 1,
        ];
    }

    // Reingreso por ficha: debe hacerse con una nueva matrícula para conservar el historial de salidas.
    public static function exigirSinReingresoPorFicha(string $anioContexto, string $nuevoEstado): void
    {
        if ($anioContexto && $nuevoEstado === 'Activo') {
            throw ReglaNegocioError::conflicto('Para reingresar, registre una nueva matrícula individual. Se conserva el historial de salidas.');
        }
    }

    // Decide si la baja afecta a una matrícula activa concreta. Devuelve false para omitirla
    // (solo cuando no hay año de contexto); con contexto, los casos inválidos son errores.
    public static function bajaAplicaA(array $matricula, string $efectiva, string $finAnio, ?string $ultimoCambio, bool $conContexto): bool
    {
        if ($efectiva < $matricula['enrollment_date']) {
            if ($conContexto) {
                throw new ReglaNegocioError('El cambio de estado no puede preceder a la matrícula.');
            }
            return false;
        }
        if ($efectiva > $finAnio) {
            if ($conContexto) {
                throw new ReglaNegocioError('La fecha efectiva está fuera del año escolar.');
            }
            return false;
        }
        if ($ultimoCambio !== null && $efectiva < $ultimoCambio) {
            throw new ReglaNegocioError('La fecha de estado no puede preceder al último cambio de sección.');
        }
        return true;
    }

    // RN09: no se elimina un estudiante con matrículas asociadas; su baja conserva el historial.
    public static function exigirEliminable(bool $tieneMatriculas): void
    {
        if ($tieneMatriculas) {
            throw ReglaNegocioError::conflicto('No se puede eliminar un estudiante con matrículas asociadas. Registre su baja para conservar el historial.');
        }
    }
}
