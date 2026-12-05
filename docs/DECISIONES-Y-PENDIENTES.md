# Decisiones tomadas y pendientes reales

Fecha: 2026-12-04. Este documento cubre la sección 11 de las instrucciones y las decisiones tomadas de forma autónoma durante las fases 2 a 8.

## Sección 11 — correcciones

| Punto | Hecho |
| --- | --- |
| RN01 en candidatos de continuidad | `continuityCandidates` valida que existan ambos años (404) y que el destino sea posterior (422). Un destino no activo marca a todos como «Año de destino no activo»; un estudiante no ACTIVO aparece como «Estudiante Retirado/Trasladado/Fallecido»; «Ya matriculado» se calcula sin filtro de ámbito. Con pruebas. |
| Referencias a la institución anterior e insignia | Se eliminó `public/insignia.jpeg`. Ícono nuevo `public/favicon.svg` («SA»), referenciado con `%BASE_URL%`. Las descargas se llaman `santa-ana-<tipo>.<formato>`. Los datos de prueba usan «I.E. Santa Ana, Chincha Alta» con datos «Por confirmar». README y CONTINUAR reescritos. |
| Contraseñas predeterminadas | No hay ninguna en el código de producción. El primer administrador se crea por stdin (`database/create-admin.php`). Las cuentas de prueba (`database/local-access.php`, `tests/*`) solo se crean en bases `ie22627_(test\|ui\|restore)_*` con `IE22627_ENV=test`. Las cuentas de la prueba de carga usan una contraseña aleatoria por ejecución. |

### Revisión de seguridad

| Tema | Resultado |
| --- | --- |
| Sesiones | Cookie HttpOnly, SameSite=Strict y Secure bajo HTTPS. ID regenerado al ingresar. Inactividad de 30 min. `auth_version` revoca sesiones al cambiar contraseña, rol, ámbitos o estado. En `production` se rechaza HTTP. |
| Permisos | `authorizeSchoolRequest` comprueba permiso y ámbito por recurso, incluido `enrollment_id` en la consulta. **Corregido**: el rol `estudiante` ya no puede leer `api/data.php`. El portal resuelve la matrícula desde la cuenta (403 para otra). |
| Inyección SQL | Consultas preparadas (`ATTR_EMULATE_PREPARES=false`). Lo poco que se interpola son identificadores fijos del código o valores con `$db->quote`. |
| XSS | React escapa la salida; no hay `dangerouslySetInnerHTML`. El QR se valida en el servidor como `data:image/png\|jpeg\|webp` de hasta 500 KB. |
| CSRF | Todas las escrituras exigen `X-CSRF-Token` igual al de la sesión, también en el portal (nueva prueba). |
| Fuerza bruta | 10 intentos por cuenta y por IP en 15 min. **Corregido**: interbloqueo con ingresos simultáneos desde la misma IP. |

## Decisiones técnicas

1. **Identificadores técnicos heredados**. Se conservan `/ie-22627/` (Vite y `.htaccess`), la base `ie_22627`, las variables `IE22627_*`, el espacio de nombres PHP `IE22627\`, el paquete `ie-22627-admin`, claves de `localStorage` y el evento `ie22627:session-expired`. Su conservación mantiene las rutas y la compatibilidad con las instalaciones y configuraciones existentes. El código modular oficial se registra por separado.
2. **Anulación de matrícula = retiro o traslado con historial** (RF02 y RN09): no se borran registros ni se añade un estado nuevo, para no romper la asistencia, las nóminas y los reportes existentes.
3. **Código de curso único en el catálogo institucional** (RN10): `course_catalog` identifica el curso institucional y `courses` conserva la oferta por sección enlazada a él. El código es único en todo el catálogo sin distinguir mayúsculas (corrección H01 de la auditoría).
4. **Sección provisional y turno**: la matrícula nace en una sección del grado. Con el pago confirmado, el turno elegido la reubica (cambio con origen `Turno`, fechado en la matrícula), solo antes del inicio de clases.
5. **Pago externo con confirmación manual**: no hay integración con Yape, Plin ni bancos, ni cobros automáticos. Administración configura el importe, el QR y la etiqueta de la cuenta; sin esa configuración no se registran pagos.
6. **Solo el año activo más reciente es editable** en la interfaz (comportamiento previo conservado). Las pruebas de interfaz activan 2027 solo en los pasos que lo modifican.
7. **Asistencia por lotes**: la lectura y escritura de una hoja completa se hace en pocas consultas (de unos 4,6 s a 0,8 s), con las mismas reglas.
8. **Respaldos fuera del proyecto** con `IE22627_BACKUP_DIR`.

## Pendientes reales (requieren a la institución o al entorno real)

| Pendiente | Responsable | Detalle |
| --- | --- | --- |
| Datos institucionales | Dirección | Código modular, dirección, teléfono, correo y sedes de la I.E. Santa Ana; registrarlos en Administración. No se inventaron. |
| Importe, QR y cuenta de pago | Dirección / APAFA | Valores oficiales, **validación normativa** (cobros en IE pública) y autorización por escrito antes de habilitar pagos. |
| Cupos, turnos, secciones, horas por curso y calendario | Dirección / coordinación | Los valores de prueba son ficticios (RN11). |
| Contacto del apoderado (RN03) | Dirección | Ya se exige teléfono **o** correo en altas y ediciones; las fichas antiguas sin contacto se conservan. Confirmar si la institución prefiere exigir uno en particular. |
| Servidor, HTTPS y dominio | Soporte TI | Ver [MANUAL-INSTALACION.md](MANUAL-INSTALACION.md) y [PUESTA-EN-SERVICIO.md](PUESTA-EN-SERVICIO.md). |
| Copias diarias y disponibilidad | Soporte TI | Tarea programada de `backup-check.php`, copia cifrada externa, retención y monitoreo del 99 %. |
| Prueba de usabilidad (RNF06) | Equipo del proyecto | Con usuarios representativos: éxito, errores y tiempo por tarea. |
| Carga en el entorno real | Soporte TI | `npm run test:load` contra el servidor real, con opcache activado. |
| Actualizar la instalación XAMPP existente | Soporte TI | Procedimiento en PUESTA-EN-SERVICIO.md; no se ejecutó sobre la instalación del usuario. |
