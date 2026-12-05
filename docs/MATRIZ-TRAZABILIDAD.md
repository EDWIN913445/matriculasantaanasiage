# Matriz de trazabilidad

Fecha: 2026-12-05 (actualizada tras las correcciones de la auditoría, ver [CAMBIOS-CORRECCIONES-AUDITORIA.md](CAMBIOS-CORRECCIONES-AUDITORIA.md)). Relaciona cada requisito del LRPD (capítulo IV) con su caso de uso, su código y sus pruebas, más el resultado de la última ejecución (`../evidencia/final-*.txt`, `fase8-*.txt`).

Abreviaturas de los archivos de prueba:

- **U**: `tests/unit/*.php`.
- **I**: `tests/integration.php` y los archivos que incluye (`access-regressions`, `regressions`, `stage3`, `completion`, `operational`, `online-enrollment`).
- **A**: `tests/audit-regressions.php` y `tests/audit-acceptance.php` (regresiones H01–H09 de la auditoría del 2026-12-04).
- **Upg**: `tests/audit-upgrade.php` (actualización desde `tests/fixtures/schema-entrega-2026-12-04.sql` con datos existentes).
- **Inst**: `tests/installation.php`.
- **UI**: `tests/browser*.mjs`.
- **C**: `tests/load.mjs`.
- **R**: `database/backup-check.php`.

## Requerimientos funcionales

| Req. | CU | Pantalla / API | Código principal | Pruebas | Resultado |
| --- | --- | --- | --- | --- | --- |
| RF01 | CU01 | `/estudiantes` · `resource=students` | `Application/UseCases/GuardarEstudiante.php`, `Domain/Estudiante/ReglasEstudiante.php` | U (Estudiantes…), I (Alta transaccional, duplicados, edición obsoleta), UI (ficha y filtros) | OK |
| RF02 | CU02 | `/matricula/individual`, `/continuidad`, `/traslados` · `enrollments`, `transfers` | `CrearMatricula.php`, `RegistrarTraslado.php`, `ReglasMatricula.php` | U (19 CrearMatricula, traslados), I (Matrícula anual duplicada, traslado), UI | OK (anulación = retiro/traslado) |
| RF03 | CU03 | `/acceso`, `/administracion/seguridad` · `session`, `accounts` | `api/session.php`, `api/security.php` | I (acceso, revocación, inactividad, límite de intentos), Inst (cuenta inicial), UI (Seguridad) | OK |
| RF04 | CU07 | Panel, reportes, `/matricula/pagos`, Horario · `summary`, `exports`, `payments`, `schedule-links` | `api/report_queries.php`, `export_files.php`, `online_enrollment_report.php` | I (descargas PDF/XLSX/CSV, 101 filas, RF04 inscripciones por curso), UI (descargas) | OK |
| RF05 | — | MariaDB | `database/schema.sql`, `migrate.php`, `backup-check.php` | Inst (migración doble), Upg (actualización desde la entrega original con datos, dos veces), R (52 tablas iguales) | OK |
| RF06 | CU02 | `/administracion/anios` · `data.php` | `api/data.php`, `Domain/Shared/Anio` | U (año inactivo o cerrado), I (Año cerrado rechazado), UI (años 2026/2027) | OK |
| RF07 | CU04 | `/administracion/grados` (cursos), Personal · `data.php` | `api/data.php` (`courseCode`), `ReglasHorario.php` | I (RF07 código y estado, RN10, docente inactivo, curso inactivo) | OK |
| RF08 | CU04 | `/horario` · `schedule` | `ProgramarBloqueHorario.php`, `ReglasHorario.php` | U (horario, cruces, horas pedagógicas), I (Fase 6), UI (horario), A (C, E) | OK |
| RF09 | CU06 | Portal, Pagos → «Turno y cursos» · `portal-courses`, `course-registrations` | `InscribirCursos.php`, `ReglasInscripcion.php`, `ElegirTurno.php` | U (inscripción, turno), I (Fase 5), A (F: elección explícita, concurrencia, última vacante), UI (portal escritorio y móvil) | Implementado; **requiere aprobación** de la elección explícita de turno |
| RF10 | CU05 | Portal, `/matricula/pagos`, `/administracion/matricula-en-linea` · `payments`, `payment-confirm`, `payment-settings` | `RegistrarPago.php`, `ConfirmarPago.php`, `ConfigurarPagos.php`, `ReglasPago.php` | U (Pagos), I (Fase 3) | OK |
| RF11 | CU07 | Portal · `portal`, `exports&kind=my-schedule` | `MatriculaEnLineaController.php`, `ConsultarMatriculaEnLinea.php` | I (Fase 4 y 5: portal, PDF, 403 ajenos) | OK |
| RF12 | transversal | Seguridad → Bitácora; detalle de pago | `auditEvent` (`api/security.php`), `payment_events` | I (Fase 3 auditoría, Bitácora restringida), A (I: rechazo con `result='RECHAZO'`) | OK (éxitos y rechazos) |

## Requerimientos no funcionales

| Req. | Verificación | Pruebas / evidencia | Resultado |
| --- | --- | --- | --- |
| RNF01 | Sesión, rol, permiso, ámbito, CSRF y hash de contraseñas | I (`access-regressions`, `operational`, Fase 4 y seguridad del portal), Inst (cookies) | OK; falta HTTPS real |
| RNF02 | 20 usuarios, 95 % < 3 s | C: p95 232 ms, 100 % < 3 s, 0 errores (`correcciones-carga.txt`, 2026-12-05) | OK en laboratorio |
| RNF03 | Restauración, copias diarias y disponibilidad | R (`correcciones-respaldo.txt`), [protocolo de puesta en servicio](PUESTA-EN-SERVICIO.md#registro-de-aceptación-en-la-institución) | Restauración aprobada en laboratorio. Copias diarias y disponibilidad pendientes de medir en el servidor real |
| RNF04 | Matrícula activa única, relaciones, sin parciales | I (duplicado, carrera de vacantes), U (atomicidad de inscripción) | OK |
| RNF05 | Casos de uso sin navegador ni BD | U: 148 pruebas con repositorios en memoria | OK |
| RNF06 | Campos obligatorios y mensajes | UI (formularios y validación 422) | Parcial: falta prueba con usuarios |
| RNF07 | Mismo contrato en memoria y en MySQL | `Application/Ports/*`, `Infrastructure/InMemory`, `Infrastructure/Mysql`; U + I | OK |

## Reglas de negocio

| Regla | Caso de uso | Archivo | Pruebas | Resultado |
| --- | --- | --- | --- | --- |
| RN01 | CU02, matrícula y continuidad | `api/Domain/Matricula/ReglasMatricula.php`, `api/enrollments.php` | U (no activo, ya matriculado), I (RN01 continuidad) | OK |
| RN02 | CU02, matrícula y cambio de sección | `api/Domain/Matricula/ReglasMatricula.php`, `api/Application/UseCases/CambiarSeccion.php` | U (RN02 conserva grado y sección), I (cambio con historial) | OK |
| RN03 | CU01 y CU02, ficha y matrícula | `api/Domain/Estudiante/ReglasEstudiante.php`, `api/Domain/Matricula/ReglasMatricula.php` | U (entre uno y diez, un principal, ajeno, correo), A (H: teléfono o correo obligatorio y conservación de fichas antiguas) | Implementado. Pendiente de aprobación del requisito de contacto |
| RN04 | CU05, confirmar pago | `api/Application/UseCases/ConfirmarPago.php`, `api/security.php` | U, I (Secretaría sin permiso, confirmación con usuario) | OK |
| RN05 | CU06 y CU07, turno, inscripción y horario | `api/Domain/Pago/ReglasPago.php`, `api/online_enrollment.php` | U, I (bloqueo sin pago confirmado), A (A: retirado, trasladado y fallecido en PDF/XLSX/CSV y portal) | OK |
| RN06 | CU06, inscribir cursos | `api/Application/UseCases/InscribirCursos.php`, `api/Domain/Inscripcion/ReglasInscripcion.php` | U, I (oferta excluye inactivos), A (C: oferta incompleta no inscribible) | OK |
| RN07 | CU06, guardar selección de cursos | `api/Application/UseCases/InscribirCursos.php` | U (sin parciales), I (inválidas no guardan nada) | OK |
| RN08 | CU04, programar bloques | `api/Domain/Horario/ReglasHorario.php`, `api/Infrastructure/Mysql/MysqlHorarioRepository.php` | U (cruces de docente, sección y ambiente), I | OK |
| RN09 | CU01 y CU02, baja con historial | `api/students.php`, `api/Application/UseCases/GuardarEstudiante.php` | U (RN09 baja con historial) | OK |
| RN10 | CU04 y CU06, catálogos, horario e inscripción | `api/data.php`, `database/schema.sql`, `api/Domain/Inscripcion/ReglasInscripcion.php` | I (RN10, sin distinguir mayúsculas), A (G: código global), Upg (duplicados antiguos conservados y reportados) | Unicidad global implementada. Pendiente de aprobación y códigos definitivos |
| RN11 | CU05, configurar pagos | `api/Application/UseCases/ConfigurarPagos.php`, `api/Application/UseCases/RegistrarPago.php` | I (sin importe ni QR no hay pagos) | OK |

## Requisitos de las instrucciones de continuidad

| Requisito | Dónde | Resultado |
| --- | --- | --- |
| Fase 3: pagos QR sin importes ni cuentas inventados | [CAMBIOS-FASE-3.md](CAMBIOS-FASE-3.md) | OK |
| Fase 4: portal del estudiante | [CAMBIOS-FASE-4.md](CAMBIOS-FASE-4.md) | OK |
| Fase 5: turno y cursos | [CAMBIOS-FASE-5.md](CAMBIOS-FASE-5.md) | OK |
| Fase 6: docentes, cursos y horarios | [CAMBIOS-FASE-6.md](CAMBIOS-FASE-6.md) | OK |
| Fase 7: validación RF/RNF/RN | [CAMBIOS-FASE-7.md](CAMBIOS-FASE-7.md) | OK; RN03, RN10 y RF09 requieren aprobación institucional |
| Fase 8: pruebas, carga, respaldo, matriz | [CAMBIOS-FASE-8.md](CAMBIOS-FASE-8.md) | OK |
| Sección 11: RN01, marca anterior, seguridad, README/CONTINUAR | [DECISIONES-Y-PENDIENTES.md](DECISIONES-Y-PENDIENTES.md), `README.md`, `CONTINUAR.md` | OK |
| Sección 12: propuesta de corrección del LRPD | `docs/PROPUESTA-CORRECCION-LRPD-CAP4.docx` y su PDF | PDF regenerado a partir del DOCX. Diagramas formales en [DIAGRAMAS.md](DIAGRAMAS.md) |
| Empaquetado | `matriculazip2264.zip` y `docs/CAMBIOS-FASE-0.md` a `docs/CAMBIOS-FASE-8.md` | Entrega consolidada con el LRPD corregido y el esquema para XAMPP. Los ZIP históricos por fase quedan sin acreditar |
| Diagramas ER, componentes y despliegue | [DIAGRAMAS.md](DIAGRAMAS.md) | OK |
