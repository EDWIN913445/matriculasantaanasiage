# Correcciones del 2026-12-05

Sistema de matrícula de la I.E. Santa Ana, Chincha Alta. Cambios aditivos sobre la versión consolidada: no se borran datos, la migración es idempotente y los identificadores técnicos `IE22627`, `ie_22627` e `/ie-22627/` se conservan por compatibilidad. El ensamblaje sigue en `api/Composicion.php`. La migración hexagonal sigue siendo parcial: `students.php`, `administration.php` y `planning.php` conservan SQL directo.

## 1. Ficha recién guardada fácil de encontrar

**Causa.** El listado de Estudiantes recibe el año seleccionado desde `AcademicFilters`. En `listStudents()`, cualquier filtro de año exigía una matrícula en ese año, así que las fichas sin matrícula desaparecían con la configuración predeterminada. Además, una ficha sin ninguna matrícula mostraba `students.status` («Activo») en vez de «Sin matrícula».

**Corrección.**
- `api/students.php`: si solo hay año (sin grado, sección, condición ni búsqueda), se listan los matriculados del año más las fichas sin ninguna matrícula. Con texto de búsqueda, sin grado, sección ni condición, se buscan todas las fichas del ámbito. El estado se informa respecto del año consultado y es «Sin matrícula» cuando no hay matrícula. Los filtros «Estado» y «Condición» admiten «Sin matrícula».
- Los permisos y ámbitos no cambian (`studentScopeSql`). Administración ve todas las fichas. Secretaría y los demás perfiles con ámbito ven las fichas de sus secciones y las fichas sin matrícula que ellos mismos registraron (`student_owners`).
- `StudentsPage.tsx`: después de guardar aparece un aviso con el código y el botón **Ver ficha**, que abre la ficha con sus representantes. El listado se filtra por el código guardado.
- `AcademicFilters` (`Shared.tsx`): en modo «Todos», elegir «Todos» en el año ya no se revierte al año seleccionado.

## 2. Pago por QR de Yape y registro de quién pagó

### Hallazgo sobre la confirmación automática

El QR de la imagen recibida es un QR estático de Yape («Paga aquí con Yape»). Yape no ofrece una API pública ni notificaciones para un QR personal o de negocio. Según lo revisado, las empresas acceden a la confirmación automática con Yape a través de procesadores de pago o pasarelas: Culqi (webhooks documentados), Izipay, Niubiz, Mercado Pago (Checkout API con Yape), PagoEfectivo u otros. BBVA ofrece además «Cobro QR» con QR dinámicos para Yape y Plin. Ninguna de esas integraciones usa el QR estático: requieren un contrato comercial, credenciales y, en general, QR u órdenes dinámicas por cobro.

**Bloqueo:** el colegio aún no tiene un proveedor contratado, credenciales, importe oficial 2026 ni confirmación de que la cuenta del QR es institucional. Por eso:
- El flujo manual queda completo y es el flujo vigente.
- La confirmación automática se dejó implementada y probada con datos ficticios, pero **desactivada** hasta que exista la credencial (`IE22627_PAYMENT_WEBHOOK_SECRET`). Mientras no exista, el receptor responde 503.

### QR institucional

- El QR recibido está en `src/assets/pagos/qr-yape-institucional.jpg` y se publica con la compilación.
- **Administración → Matrícula en línea → «Usar el QR de Yape institucional»** lo carga en la configuración del año. Se guarda junto con el importe: el importe oficial es obligatorio y no tiene valor por defecto.
- El portal del estudiante muestra el QR a buen tamaño, el importe, la **referencia única de la matrícula**, el botón **Descargar QR** (para «Subir imagen» en Yape cuando se paga desde el mismo celular) y los pasos a seguir.
- **Matrícula → Pagos de matrícula** muestra el QR del año. Si falta el importe, lo indica.

### Datos guardados (declarado frente a verificado)

| Dato | Columna | Origen |
| --- | --- | --- |
| Alumno y matrícula | `payments.enrollment_id` → `enrollments` → `students` | Sistema |
| Referencia única | `payments.reference` (`MAT-AAAA-XXXXXXXX`, índice único) | Sistema |
| Quién pagó (declarado) | `payer_name`, `payer_relationship` (Apoderado de la ficha, Padre, Madre, Otro familiar, Estudiante, Otra persona), `payer_guardian_id` cuando es un apoderado de la ficha | Quien reporta |
| Quién reportó | `registered_by`, `registered_at`, `reported_channel` (Secretaría, Portal o Pasarela) | Sistema |
| Verificación | `verification_method` (Manual o Pasarela), `verified_payer_name`, `verified_amount`, `verification_note`, `confirmed_by`, `confirmed_at`, `provider`, `provider_payment_id` | Personal autorizado o pasarela |
| Bitácora | `payment_events` (incluye rechazos) y `payment_notifications` (cada notificación con su resultado y número de recepciones) | Sistema |

Del pagador solo se registran su nombre y su relación con el estudiante. No se piden documento, teléfono ni número de cuenta. El apoderado de la ficha puede ser una persona distinta del pagador. Al confirmar manualmente, el personal anota el nombre y el importe que ve en la app o en el estado de cuenta; si el importe no coincide con el del pago, la confirmación se rechaza. La anulación borra la verificación y exige un motivo.

### Confirmación automática (preparada, desactivada)

- `POST /ie-22627/api/payment_webhook.php`. No usa sesión ni CSRF.
- **Autenticidad:** HMAC-SHA256 en hexadecimal de `"<timestamp>.<cuerpo>"` en `X-Webhook-Signature`, con la hora Unix en `X-Webhook-Timestamp` y un desfase máximo de 300 s. En producción exige HTTPS y el cuerpo no puede superar 64 KB. Las firmas no válidas responden 401 y se registran en `security_audit`.
- **Correspondencia:** la referencia debe pertenecer a un pago de una matrícula activa, la moneda debe ser PEN y el importe debe ser el del pago o el configurado. Además, el código de operación no puede pertenecer a otro pago.
- **Idempotencia:** hay un índice único `(provider, event_id)`. Una repetición responde `DUPLICADO`, incrementa `times_received` y no modifica el pago.
- **Diseño:** `ProcesarNotificacionPago` (caso de uso), `NotificacionesPagoController` (adaptador HTTP y firma) y `componerProcesarNotificacionPago()` en `Composicion.php`.
- El formato del cuerpo es el normalizado del sistema (`event_id`, `type=payment.succeeded`, `reference`, `amount`, `currency`, `operation_code`, `payer_name`, `provider_payment_id`, `method`). Cuando se elija el proveedor, falta escribir su adaptador: traducir su evento y validar su firma según su documentación.
- La referencia es única por matrícula. Si el proveedor exige un identificador por intento, se puede usar `reference` más un sufijo de intento sin cambiar el modelo.

## 3. Cambio de sección coherente con turno y cursos

**Causa.** `CambiarSeccion` movía la matrícula pero dejaba `course_registrations` con cursos de la sección anterior y `enrollment_shift_choices` apuntando a ella. `InscribirCursos` exige un turno confirmado para la sección vigente y `ElegirTurno` bloqueaba toda elección después de un cambio manual, así que el alumno quedaba sin forma de reinscribirse.

**Corrección.**
- `CambiarSeccion`: copia los cursos inscritos a `course_registration_history` (con motivo, actor y fecha) y los retira. La confirmación de turno pasa al turno de la sección nueva, registrada por el personal que hace el cambio; si esa sección no tiene turno, se elimina y se informa que Administración debe asignarlo. La respuesta indica los cursos retirados y el siguiente paso.
- `ElegirTurno`: después de un cambio manual, el portal sigue bloqueado. El **personal autorizado** puede confirmar el turno de la sección vigente sin reubicar al alumno, también después del inicio de clases. Para otro turno se necesita un nuevo cambio de sección con resolución. La reubicación por turno también archiva los cursos en el historial.
- Reinscripción autorizada: **Matrícula → Pagos de matrícula → Turno y cursos**. Si falta la confirmación, aparece el botón «Confirmar turno … de la sección actual».
- Se conservan `section_changes`, `enrollment_status_history` y la asistencia, porque el cambio sigue exigiendo que no haya asistencia posterior ni meses cerrados.
- **Migración:** regulariza los datos existentes. Los cursos de una sección anterior pasan al historial y la confirmación de turno se traslada al turno de la sección vigente cuando hubo un cambio manual hacia ella; en los demás casos se elimina.

## 4. Reasignación de aulas con cruces

`saveSectionCatalogs()` llama a `assertRoomFreeForSection()` al cambiar el ambiente. La función compara los bloques de la sección con los de otras secciones que ya usan ese ambiente, en **todos los años**, porque `section_rooms` no depende del año. El mensaje indica la sección, el día, la hora y el año del cruce. Volver a guardar el mismo vínculo no se rechaza.

**Efecto sobre otros años:** reasignar el ambiente de una sección cambia el ambiente de todos sus años, incluidos los cerrados. Por eso la validación los incluye. Si la institución necesita conservar el aula histórica por año, habría que versionar `section_rooms` por año; queda como pendiente de decisión.

## 5. Cambio de duración de la hora pedagógica

`saveYearPlan()` llama a `assertPedagogicalMinutesChange()` cuando cambian los minutos. Rechaza el cambio (409) si algún curso programado del año quedaría con bloques que no contienen horas pedagógicas enteras, con más minutos de los requeridos, o si estaba completo con la duración anterior y dejaría de estarlo. También revisa los bloques sin curso. El mensaje lista los cursos afectados y pide reprogramarlos en «Horario» antes de volver a guardar.

## Verificación

Se usó PHP 8.2.12 de XAMPP (cumple el requisito de PHP 8.1 o posterior) y un MariaDB 10.4 **aislado** en el puerto 3307, con directorio de datos temporal. El MariaDB de XAMPP del equipo tiene dañada una tabla de sistema (`Read page with wrong checksum` al ejecutar `GRANT`) y no se modificó.

| Comprobación | Resultado |
| --- | --- |
| ESLint, `tsc -b`, `vite build` | Código de salida 0 |
| Unitarias | 171 (19 + 63 + 89), incluye pagador, verificación, pasarela, turno tras cambio manual y cambio de sección |
| Integración | 208, con las nuevas de `tests/corrections.php` (ficha sin matrícula y ámbito, cruces de aula entre años, hora pedagógica, pagador declarado y verificado, cambio de sección y reinscripción, regularización por migración y receptor firmado: 503, 401, importe distinto, confirmación y duplicado) |
| Instalación / regresiones de auditoría / actualización | 7 / 71 (0 hallazgos pendientes) / 28 (referencia y verificación manual en pagos anteriores) |
| Interfaz (Chrome, 1440 y 390 px) | `browser.mjs` 41 de 41 y `browser-online.mjs` 26 de 26 |

Registros: `evidencia/correcciones-20261205-{lint,tsc,build,npm-test,ui,ui-pagos}.txt`.

### Prueba de pago con QR e importe ficticio (S/ 50.00)

Se hizo en una base aislada con datos ficticios. **No es el importe oficial.** Pasaron los 10 pasos (`evidencia/prueba-pago-qr-20261205.json`):
1. Sin importe, el registro se rechaza.
2. Administración guarda el importe y el QR, que queda idéntico byte a byte al recibido.
3. En el portal móvil aparecen el QR, el importe y la referencia, y la descarga entrega la misma imagen.
4. El estudiante declara la operación y quién pagó; el pago queda PENDIENTE.
5. El mismo código de operación se rechaza en otra matrícula.
6. Un importe verificado distinto se rechaza.
7. Secretaría confirma, y lo declarado y lo verificado aparecen separados.
8. Se desbloquean el turno, los cursos y el horario PDF.
9. La exportación CSV incluye las columnas nuevas.
10. No hubo errores de JavaScript.

Esta prueba encontró y corrigió dos defectos:
- El campo de archivo del QR seguía siendo obligatorio después de usar «Usar el QR de Yape institucional», y el navegador impedía guardar. Ahora `tests/browser-online.mjs` usa solo el botón.
- En móvil, los pasos quedaban en una columna angosta junto al QR. Ahora se apilan debajo.

Se conservan las correcciones anteriores: el selector de alumno al crear su cuenta (prueba de interfaz «Cuenta opcional del estudiante…») y el filtro que consultaba turnos sin año (`shifts` exige `year_id`).

## Pendiente de aprobación o configuración del colegio

1. **Importe oficial 2026** y autorización de cobro, con su revisión normativa. Sin importe no se registran ni verifican pagos.
2. **Confirmar que el QR de Yape incorporado corresponde a la cuenta del colegio** (titular y uso autorizado) y quién tiene acceso a esa app para verificar las operaciones.
3. Si se quiere confirmación automática: elegir y contratar un proveedor (Culqi, Izipay, Niubiz, Mercado Pago, BBVA Cobro QR u otro), obtener credenciales y un entorno de pruebas, escribir su adaptador y configurar `IE22627_PAYMENT_WEBHOOK_SECRET` e `IE22627_PAYMENT_PROVIDER` en el servidor con HTTPS.
4. Decidir si el vínculo sección–ambiente debe versionarse por año (ver el punto 4).
5. **LRPD:** se actualizó el `.docx` (alcance, RF10, RN04, RN08, CU05, CU06, modelo de datos, puertos y adaptadores, decisiones de pago y trazabilidad). El **PDF debe volver a exportarse desde Word**: en este equipo no hay Word ni LibreOffice, así que `LRPD_Arquitectura_Santa_Ana-Corregido.pdf` conserva el texto anterior en esas secciones.
6. Base de trabajo real: este equipo no tiene la base `ie_22627`. Para aplicar los cambios sobre los datos existentes, respaldar y ejecutar `php database/migrate.php` con PHP 8.1 o posterior.
