<?php
declare(strict_types=1);
require_once __DIR__.'/administration.php';
require_once __DIR__.'/security.php';

// Compatibilidad: el permiso se valida aquí (antes de la transacción); la lógica vive en EnviarNomina.
function sendPayroll(PDO $db,array $v): array {
    $actor=requirePermission($db,'payroll.write',true);
    return \IE22627\Http\NominasController::enviar($db,$v,$actor['id']);
}
