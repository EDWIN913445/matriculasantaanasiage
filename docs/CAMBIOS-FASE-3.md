# Cambios de la Fase 3 — Pagos de matrícula por QR (Yape/Plin)

Fecha: 2026-12-04. Arquitectura hexagonal (dominio → puertos → casos de uso → adaptadores MySQL/memoria → controladores HTTP delgados).

## Alcance implementado

- Cada matrícula nace con un pago **PENDIENTE** (`CrearMatricula` crea el pago y el evento `CREADO`). Las matrículas existentes reciben su pago pendiente en la migración.
- Administración configura por año el **importe**, la **imagen del QR institucional** (PNG/JPEG/WEBP ≤ 500 KB, data URL), la referencia de la cuenta, las instrucciones y la **fecha de inicio de clases**. No existen importes ni cuentas por defecto: sin configuración, el servidor rechaza registrar pagos (409).
- Secretaría (o el propio estudiante desde el portal) registra **método** (Yape/Plin) y **código de operación** único (4–40 caracteres A–Z, 0–9, guion; se normaliza a mayúsculas). El importe se toma de la configuración, nunca del cliente.
- **Confirmación manual** por personal autorizado (`payments.confirm`: Administración, o Secretaría si Administración le asigna el permiso en Seguridad). La **anulación** exige motivo y devuelve el pago a PENDIENTE.
- **Auditoría**: bitácora propia del pago (`payment_events`: CREADO, REGISTRADO, MODIFICADO con valor anterior, CONFIRMADO, ANULADO, con usuario y fecha) además de la bitácora general (`audit_events`).
- **Bloqueo en el servidor** hasta que el pago esté CONFIRMADO: elección de turno, inscripción a cursos y descarga del horario (`ReglasPago::exigirConfirmado`).
- No se habilitan cobros reales: el sistema solo registra y verifica operaciones informadas; la cuenta, el importe y la habilitación requieren autorización institucional y validación normativa.

## Archivos

- Base de datos: `database/schema.sql` y `database/schema_mysql9.sql` (sección «Fases 3 a 6»): `payment_settings`, `payments`, `payment_events`, `school_year_settings` (inicio de clases en tabla aparte para no romper inserciones posicionales en `school_years`).
- Dominio: `api/Domain/Pago/ReglasPago.php`.
- Puerto: `api/Application/Ports/PagoRepository.php`.
- Casos de uso: `RegistrarPago`, `ConfirmarPago`, `ConfigurarPagos`; `CrearMatricula` ampliado.
- Adaptadores: `api/Infrastructure/Mysql/MysqlPagoRepository.php`; `PagosMemoria` en `RepositoriosMemoria.php`.
- HTTP: `api/Http/PagosController.php`; consultas `paymentList` y `paymentDetailForEnrollment` en `api/online_enrollment.php`; rutas `payments`, `payment-confirm`, `payment-settings` en `api/school.php`; permisos en `api/security.php`; exportación `payments` (PDF/Excel/CSV) en `api/report_queries.php`.
- Interfaz: `src/pages/school/PaymentsPage.tsx` (`/matricula/pagos`), `src/pages/school/OnlineEnrollmentSettings.tsx` (`/administracion/matricula-en-linea`), accesos en el Panel de Matrícula y en Administración IE, permiso de confirmación en Seguridad.

## Pruebas

- Unitarias (`tests/unit/fases3a6.php`): importe, código, QR, configuración ausente, registro, modificación, código duplicado, confirmación, anulación con/sin motivo, matrícula retirada, año cerrado, ámbito.
- Integración HTTP (`tests/online-enrollment.php`): sesión anónima 401, pago pendiente al matricular, registro sin configuración 409, Secretaría sin permiso 403, QR no imagen 422, código inválido/duplicado, bloqueo de turno/cursos/horario sin confirmación, confirmación con usuario y fecha, anulación, bitácora completa y detalle.
- Evidencia: `../evidencia/fase3a6-npm-test.txt`.

## Pendiente institucional

Importe, cuenta, titular y QR reales; norma interna que autorice el cobro; responsable(s) de la confirmación.
