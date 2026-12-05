# Cambios de la Fase 7 — Validación de requisitos y reglas (LRPD, capítulo IV)

Fecha: 2026-12-04. Fuente de los requisitos: LRPD, capítulo IV, apartados 2.2 a 2.4 (RF01–RF12, RNF01–RNF07, RN01–RN11).

Cada fila se contrastó con el código y con una prueba automatizada que se ejecutó y pasó (`../evidencia/final-*.txt`). Estados posibles:

- **Cumple**: implementado y probado.
- **Cumple (adaptado)**: implementado con una diferencia justificada respecto del texto del LRPD.
- **Parcial**: falta una parte, que se documenta.
- **Requiere aprobación**: implementado y probado, pero la regla elegida debe aprobarla la institución ([SOLICITUD-APROBACION-INSTITUCIONAL.md](SOLICITUD-APROBACION-INSTITUCIONAL.md)).
- **Requiere operación real**: solo se puede medir con usuarios o servidores reales.

La matriz detallada (caso de uso → código → prueba) está en [MATRIZ-TRAZABILIDAD.md](MATRIZ-TRAZABILIDAD.md).

> **Actualización 2026-12-05.** Tras la auditoría independiente del 2026-12-04 se corrigieron RN03, RN05, RN10, RF08, RF09 y RF12 y la migración. Esta tabla y la matriz reflejan el estado posterior. Detalle y pruebas: [CAMBIOS-CORRECCIONES-AUDITORIA.md](CAMBIOS-CORRECCIONES-AUDITORIA.md).

## Correcciones hechas durante la validación

| Hallazgo | Corrección | Prueba nueva |
| --- | --- | --- |
| RF04: no existía un reporte de «inscripciones por oferta». | `scheduleLinkReport` (`api/online_enrollment_report.php`) devuelve `registrations` por curso: solo matrículas activas del año. Horario → panel «Vínculo horario–curso» muestra la tabla «Inscripciones activas por curso». | «RF04: el reporte informa las inscripciones por curso (oferta)» |
| RF07/RN10: `courses.code` y `courses.status` existían desde la Fase 6, pero Administración no podía editarlos. | `api/data.php` guarda código y estado. Un cliente anterior que no envía esas claves conserva los valores. El código repetido en la sección, sin distinguir mayúsculas, se rechaza con 409 y un mensaje claro; también lo impide el índice `uq_course_code`. En Grados y secciones → Cursos asociados hay campos «Código» y «Estado». | «RF07: Administración registra código y habilita o inhabilita cursos»; «RN10: el código de curso es único…» |
| RN01 (sección 11): la lista de continuidad mostraba como «Elegible» a un estudiante no ACTIVO, y aceptaba años invertidos o un destino no activo. | `continuityCandidates` (`api/enrollments.php`). | «RN01: la lista de continuidad excluye…», «RN01: el año de destino debe ser posterior…» |
| RNF01: la cuenta `estudiante` podía leer `api/data.php` (datos institucionales completos). | `requireRole` de `data.php` excluye el rol `estudiante`. | «Fase 4: el estudiante no accede… a los datos institucionales…» |
| RNF02 (encontrado en la prueba de carga): varios ingresos simultáneos desde la misma IP producían interbloqueos en `login_attempts` (409 «Otra operación está en curso»). | `api/session.php`: bloqueo exclusivo desde el inicio (`INSERT … ON DUPLICATE KEY UPDATE`), orden fijo de los registros y reintento acotado ante un interbloqueo residual. El límite de 10 intentos sigue vigente. | Prueba de carga (20 ingresos simultáneos, 0 errores) y «Intentos de ingreso repetidos quedan limitados por cuenta e IP». |

## Requerimientos funcionales

| ID | Estado | Implementación | Evidencia |
| --- | --- | --- | --- |
| RF01 | Cumple | `GuardarEstudiante` + `ReglasEstudiante`; ficha y apoderados en una transacción con versión de edición. | Unidad F2 «Estudiantes: alta…»; integración «Alta transaccional de estudiante y representante», «Edición obsoleta de ficha rechazada». |
| RF02 | Cumple (adaptado) | `CrearMatricula` guarda grado y sección. La «anulación» se implementa como **retiro o traslado** con historial (`enrollment_status_history`): el registro no se borra, conforme a RN09. No existe un estado «Anulada» separado. | Unidad «Matrícula válida queda ACTIVA», «RN09: baja aplicada…»; integración «Traslado de salida persiste estado…». |
| RF03 | Cumple | Seguridad: cuentas, roles, ámbitos, desactivación, cambio de contraseña, inicio y cierre de sesión. Rol nuevo `estudiante` (Fase 4). | Integración «Acceso local verifica contraseña…», «Cerrar sesión invalida la cookie…», «Desactivar cuenta revoca…». |
| RF04 | Cumple | Panel, reportes por año, grado, sección y estado (PDF/XLSX/CSV); pagos (Fase 3); **inscripciones por curso (nuevo)**. | «Descargas reales PDF/XLSX/CSV autorizadas: enrollments», «RF04: el reporte informa las inscripciones por curso». |
| RF05 | Cumple | MariaDB con migraciones aditivas; prueba de respaldo y restauración. | Instalación «Dos migraciones crean instalación vacía…»; `../evidencia/fase8-respaldo.txt` (50 tablas iguales). |
| RF06 | Cumple | Administración → Años: apertura y cierre. Solo un año activo editable; un año cerrado o no activo rechaza matrículas e inscripciones (`Anio::exigir`). | Unidad «Rechazo conflicto: inactivo o cerrado»; integración «Año cerrado rechazado por guard de seguridad». |
| RF07 | Cumple | Personal (docentes) con estado Activo/Retirado. Cursos con código único y estado Activo/Inactivo (**edición nueva**). | «RF07: Administración registra código…», «Fase 6: un docente inactivo no recibe programación nueva». |
| RF08 | Cumple | `ProgramarBloqueHorario`: docente, ambiente, grado, sección, **curso obligatorio en altas**, día y hora; cruces, turno, recreos; duración múltiplo de la hora pedagógica y sin exceder las horas del curso. Una oferta solo es inscribible con todas sus horas programadas. | Unidad «Horarios…», «Rechazo conflicto: Cruce de ambiente»; integración «Fase 6: la sección no admite bloques superpuestos». |
| RF09 | Requiere aprobación | `InscribirCursos`: la misma regla para el portal y para Secretaría. Exige **elección explícita de turno** registrada en `enrollment_shift_choices` (confirmar el turno provisional también cuenta como elección). | «Fase 5: inscripciones inválidas… no guardan nada», «Fase 5: la inscripción atómica genera el horario personal». |
| RF10 | Cumple | `RegistrarPago`/`ConfirmarPago`: QR e importe configurados por Administración, método, código de operación, estado y usuario confirmador. **Sin importes ni QR predeterminados.** | «Fase 3: sin importe ni QR configurados no se registran pagos», «Fase 3: el personal autorizado confirma…». |
| RF11 | Cumple | Portal: matrícula, pago, turno, cursos y descarga del horario solo con el pago confirmado. | «Fase 4: el portal muestra matrícula, pago…», «Fase 5: el estudiante descarga su horario en PDF…». |
| RF12 | Cumple | `security_audit` (modificaciones, cuentas, sesiones, exportaciones) y `payment_events` (creación, registro, modificación con valor anterior, confirmación, anulación con motivo). Los **intentos rechazados** quedan con `result='RECHAZO'`, usuario, matrícula, operación, fecha y motivo HTTP controlado. | «Fase 3: creación, registro, modificación, confirmación y anulación quedan auditadas», «Bitácora restringida registra acciones…». |

## Requerimientos no funcionales

| ID | Estado | Resultado |
| --- | --- | --- |
| RNF01 | Cumple (falta HTTPS real) | Cada recurso valida sesión, rol, permiso y ámbito en PHP. CSRF en todas las escrituras. Contraseñas con `password_hash`, mínimo 14 caracteres. Cookies HttpOnly/SameSite=Strict/Secure bajo HTTPS, y en `production` se rechaza HTTP. **Pendiente**: comprobar el certificado y HTTPS en el dominio real. |
| RNF02 | Cumple (en laboratorio) | 20 usuarios simultáneos, 302 s, 4 354 solicitudes, 0 errores; p95 = 232 ms; 100 % por debajo de 3 s (repetida el 2026-12-05 tras las correcciones; la de la Fase 8 dio p95 = 867 ms). Equipo, red (local), volumen y duración en [CAMBIOS-FASE-8.md](CAMBIOS-FASE-8.md). Falta repetirla en el servidor y la red de la institución. |
| RNF03 | Parcial / requiere operación real | La prueba de restauración se documentó (base nueva idéntica). **No medido**: la disponibilidad del 99 % y las copias diarias programadas dependen del servidor real (tarea programada, copia cifrada fuera del equipo). |
| RNF04 | Cumple | Matrícula activa única por estudiante y año (columna generada `active_student` + índice único), carreras de vacantes con dos conexiones, inscripciones atómicas sin cambios parciales. |
| RNF05 | Cumple en los casos de uso migrados | El dominio y los casos de uso migrados se prueban sin PDO ni HTTP. Hay 148 comprobaciones unitarias con repositorios en memoria. Seguridad, cuentas, administración, planificación y reportes conservan funciones procedurales. |
| RNF06 | Parcial / requiere usuarios reales | Formularios con campos obligatorios y mensajes comprensibles (422/409 con texto). **No medido**: éxito, errores y tiempo por tarea con usuarios representativos. No se asume satisfacción. |
| RNF07 | Cumple | Los casos de uso usan puertos con adaptadores `InMemory` y `Mysql`. Las mismas reglas se prueban con ambos (unidad e integración). |

## Reglas de negocio

| ID | Estado | Implementación y prueba |
| --- | --- | --- |
| RN01 | Cumple | Estudiante ACTIVO, año activo y una sola matrícula activa (`ReglasMatricula`). Continuidad corregida. Pruebas: «Rechazo conflicto: no está activo», «ya tiene matrícula activa», «RN01: la lista de continuidad…». |
| RN02 | Cumple | «RN02 conserva grado y sección al crear». Los cambios de sección quedan en el historial (`section_changes`). |
| RN03 | Requiere aprobación | Se exigen al menos un apoderado, exactamente uno principal, nombre, parentesco y **teléfono o correo** (correo válido si se indica). Las fichas antiguas sin contacto se conservan y deben completarse al editarlas. Falta que la institución confirme si basta uno de los dos o exige uno en particular. |
| RN04 | Cumple | Confirmación solo con el permiso `payments.confirm` (asignable a Secretaría desde Seguridad) o por Administración; estados PENDIENTE/CONFIRMADO; usuario y fecha. «Fase 3: Secretaría sin permiso asignado no confirma pagos…». |
| RN05 | Cumple | Turno, inscripción y horario exigen matrícula ACTIVA y pago CONFIRMADO (`ReglasCambioSeccion::exigirActiva`, `ReglasPago::exigirConfirmado`), también en todas las descargas PDF/XLSX/CSV del personal y del portal. |
| RN06 | Cumple | Curso activo, de la sección, turno y año de la matrícula, con docente activo; año abierto. «Fase 5: la oferta corresponde a la sección y turno, y excluye cursos inactivos». |
| RN07 | Cumple | Duplicados y cursos ajenos → 409, y la operación entera se rechaza. «Inscripción: una selección rechazada no guarda inscripciones parciales». |
| RN08 | Cumple | Sin cruces de docente, ambiente ni sección; hora final posterior a la inicial. «Cruces rechazan misma sección con otro docente…», «Rechazo conflicto: Cruce de ambiente». |
| RN09 | Cumple | No existe eliminación de estudiantes. La baja conserva el historial; la anulación de un pago no borra su bitácora. |
| RN10 | Requiere aprobación | El código es único **en el catálogo institucional** (`course_catalog`), sin distinguir mayúsculas; `courses` es la oferta por sección enlazada al catálogo. Los códigos antiguos repetidos no se adoptan: quedan en `legacy_code` y se listan para regularizar. Inhabilitar un curso o docente impide programación e inscripción nuevas y conserva lo existente. Implementa el texto del LRPD; la institución debe asignar los códigos definitivos. |
| RN11 | Cumple | No se inventaron cupos, importes ni calendario: el importe, el QR y la fecha de inicio de clases los configura Administración; sin ellos no se registran pagos. Las horas por curso de los datos de prueba son ficticias. |
