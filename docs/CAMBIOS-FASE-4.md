# Cambios de la Fase 4 — Portal del estudiante

Fecha: 2026-12-04.

## Alcance implementado

- Nuevo rol **`estudiante`** con un único permiso `portal`. Los roles existentes no cambian.
- **Una cuenta por estudiante**, creada solo por Administración desde Seguridad (selector de estudiante; tabla `student_accounts` con `student_id` único; duplicado → 409). La cuenta no tiene ámbitos de personal.
- El portal (`/` para cuentas de estudiante, con marco propio, sin módulos ni datos del personal) muestra: matrícula, estado del pago, QR e importe configurados, formulario para informar la operación, turno, cursos y horario con descarga PDF/Excel.
- **Pertenencia verificada en el servidor**: los recursos `portal`, `portal-payment`, `portal-shift`, `portal-courses` y la exportación `my-schedule` resuelven la matrícula a partir de la cuenta de la sesión (`MatriculaEnLineaController::matriculaDelPortal`); si se envía otro `enrollment_id` responde 403. Cualquier recurso del personal responde 403 al estudiante.
- Contraseña de la cuenta: mínimo 14 caracteres (regla existente); no se incorporan contraseñas predeterminadas.

## Archivos

- `database/schema.sql`: rol `estudiante` en `local_users.role`, tabla `student_accounts`.
- `api/security.php`: rol, permiso `portal`, alta/edición de cuentas de estudiante, `student_id` en la sesión.
- Puerto/adaptador: `CuentaEstudianteRepository`, `MysqlCuentaEstudianteRepository`, `CuentasMemoria`.
- Caso de uso de lectura: `ConsultarMatriculaEnLinea`.
- HTTP: `api/Http/MatriculaEnLineaController.php`.
- Interfaz: `src/pages/school/StudentPortal.tsx`, `src/components/school/OnlineEnrollmentView.tsx` (vista compartida con Secretaría), `src/components/RequireSession.tsx` (las cuentas de estudiante solo ven el portal), `src/pages/school/SecurityPage.tsx`.
- Corrección relacionada: el selector de estudiantes (`StudentPicker`) busca en toda la institución (`all_years`) para encontrar estudiantes aún sin matrícula del año seleccionado; antes la matrícula individual no encontraba estudiantes nuevos.

## Pruebas

- Integración: alta de cuenta, duplicado 409, sin estudiante 422, portal con datos propios, 403 en recursos del personal y en matrículas ajenas, pago confirmado no modificable desde el portal.
- Verificación manual en navegador (base de prueba): ingreso del estudiante, elección de turno, inscripción y horario.
- Prueba de interfaz completa (`npm run test:ui`): 41 comprobaciones.
