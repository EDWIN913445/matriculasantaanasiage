# Correcciones de la auditoría del 2026-12-04

Fecha: 2026-12-05. Atiende los hallazgos de `INFORME-AUDITORIA-2026-12-04.txt`. Cada hallazgo tiene una regresión en `tests/audit-regressions.php` / `tests/audit-acceptance.php`. Los dos archivos se ejecutan con `npm test`, y el resumen final debe indicar `Hallazgos pendientes: 0`.

## Estado por hallazgo

| ID | Hallazgo | Corrección | Regresión |
| --- | --- | --- | --- |
| H05 | Horario descargable con matrícula no activa (RN05) | `enrollmentScheduleReport` exige matrícula **Activa** y pago confirmado en el servidor, para todas las variantes (PDF/XLSX/CSV, personal y del personal). | A-schedule-* y A-my-schedule-*: 4 estados × 2 estados de pago × 3 formatos, y pertenencia. |
| H06 | Migración fallaba con cuentas `estudiante` | `schema.sql` ya no reduce el ENUM de `local_users.role`: todas las modificaciones incluyen `estudiante`. | B-migración-con-estudiante: dos migraciones conservan las cuentas y sus vínculos. |
| H02/H04 | Duración y cobertura de horas | `ReglasHorario::exigirHorasPedagogicas` exige múltiplos de la hora pedagógica y no exceder el total. `ReglasInscripcion::disponibilidad` solo habilita ofertas con todas sus horas programadas. | C-diez-minutos, C-múltiplos-y-total-exacto, C-oferta-incompleta. |
| H07 | Vínculo arbitrario de cursos ambiguos | El `UPDATE` de la migración enlaza solo si hay **una** coincidencia (`HAVING COUNT(*)=1`). Si hay cero o varias, queda `NULL` y se reporta con sus candidatos. | D-candidatos-0/1/2. |
| H08 | Bloques nuevos sin curso | `ProgramarBloqueHorario` exige un curso válido para las altas. Los bloques antiguos se conservan y se reportan. | E-alta-sin-curso. |
| H01 | RN10 limitado a la sección | Catálogo institucional `course_catalog` con código único global sin distinguir mayúsculas. `courses` sigue siendo la oferta por sección. | G-código-global, G-catálogo-compartido-y-conservación, G-alta-sin-código-y-cambio-duplicado. |
| H04 (turno) | Inscripción sin elegir turno | Se registra la elección explícita (`shift_confirmed`); sin ella no se habilita la inscripción. Confirmar el mismo turno también cuenta como elección. | F-turno-provisional-no-confirmado, F-confirmar-mismo-turno-y-rollback, F-turno-concurrente-con-inscripción, F-última-vacante-dos-estudiantes. |
| H03 | Apoderado sin contacto (RN03) | Se exige teléfono **o** correo en altas y ediciones. Las fichas antiguas se conservan. | H-contacto-obligatorio, H-teléfono-o-correo-y-legado. |
| H09 | Rechazos sin evidencia (RF12) | `auditRejectedPayment` registra en `payment_events` (`result='RECHAZO'`, código HTTP y motivo controlado) y en la bitácora, después del rollback y sin datos de la solicitud. | I-rechazo-auditado y concurrencia de confirmaciones/anulaciones. |
| H10 | Vulnerabilidades en dependencias de desarrollo | Dependencias actualizadas: `npm audit` informa 0 vulnerabilidades. | `npm audit`. |

## Defecto adicional encontrado al verificar

**«Matrícula en línea» no mostraba la confirmación de guardado.** Después de guardar, la recarga de la configuración desmontaba el formulario y se perdía el aviso. El usuario guardaba sin ver ninguna confirmación, y `tests/browser-online.mjs` fallaba en el primer paso. Se corrigió en `src/pages/school/OnlineEnrollmentSettings.tsx`: el aviso ahora vive en el componente de la página y se limpia al volver a guardar o al cambiar de año.

## Segunda ronda (2026-12-05): cierre de la evaluación posterior

| Punto de la evaluación | Qué se hizo |
| --- | --- |
| H06: actualización con datos existentes y segunda ejecución | Nueva prueba `tests/audit-upgrade.php`. Parte de una base con la estructura **exacta** de la entrega original (`tests/fixtures/schema-entrega-2026-12-04.sql`, comparada columna a columna con `information_schema`), con cuentas `estudiante`, permisos, ámbitos, matrícula, pago y bitácora. Ejecuta el `database/migrate.php` real dos veces y comprueba que todo se conserva. |
| H07: vínculo inequívoco y ambigüedad declarada | La prueba verifica 0, 1 y 2 candidatos: solo se vincula con un candidato, y los demás quedan `NULL` y aparecen en el reporte con el motivo y los candidatos. La consulta automática que sigue en `schema.sql` lleva `HAVING COUNT(*)=1`, así que nunca elige entre varios. |
| RN10: unicidad global sin perder datos | **Defecto encontrado y corregido.** Los códigos antiguos repetidos quedaban en `NULL` en el catálogo y el siguiente guardado los borraba de `courses` sin dejar rastro. Ahora se conservan en `course_catalog.legacy_code`, la migración sincroniza el espejo `courses.code` y la lista «Cursos sin código institucional» aparece en Horario → Vínculo horario–curso y en `database/report-schedule-links.php`. `api/data.php` rechaza con 409 y un mensaje claro dos cursos distintos con el mismo código en un mismo guardado; antes fallaba con un error genérico de la base. |
| RN03, RN10, H04 (turno), oferta completa | Implementados y probados. La decisión formal corresponde a la Dirección: [SOLICITUD-APROBACION-INSTITUCIONAL.md](SOLICITUD-APROBACION-INSTITUCIONAL.md). La matriz y CAMBIOS-FASE-7 los marcan como «requiere aprobación», no como cerrados. |
| H09: rechazo y concurrencia | Ya cubiertos: I-rechazo-auditado, I-confirmaciones-simultáneas, I-anulaciones-simultáneas, I-confirmación-frente-anulación e I-operación-duplicada-concurrente, con conexiones independientes. |
| H10: dependencias | `npm audit` **completo**, no solo `--omit=dev`: 0 vulnerabilidades (`evidencia/correcciones-npm-audit.*`). Las 13 dependencias declaradas como `latest` se fijaron a la versión que instala el lock, para que una instalación futura no cambie de versión sin revisión. |
| Diagramas formales | [DIAGRAMAS.md](DIAGRAMAS.md): entidad-relación con cardinalidades y todas las claves foráneas, componentes y despliegue. |
| Matriz y documentos de fase | Se actualizaron las referencias y cifras de verificación. El PDF de la propuesta del LRPD se regeneró desde el DOCX incluido. |
| ZIP | `matriculazip2264.zip` reúne la fuente, el LRPD corregido, la compilación, el esquema instalable, los documentos por fase y la evidencia seleccionada. La historia disponible solo conserva la entrega original (commit `e93eb64`) y el estado corregido. |

## Verificación final (2026-12-05, MariaDB 10.4.32 aislado en el puerto 3317; evidencia en `../evidencia/correcciones-*`)

| Comprobación | Resultado |
| --- | --- |
| `npm test` | 148 unitarias, 174 de integración, 7 de instalación, 71 regresiones de auditoría y 26 de actualización correctas |
| `npm run test:ui` | 41 grupos + 20 de pagos y portal (1440 px y 390 px), sin errores JavaScript |
| `npm run test:pdf` | Salida 0 |
| `npm run lint`, `npx tsc -b`, `npm run build` | Salida 0 |
| `npm audit` (completo) | 0 vulnerabilidades |
| `npm run test:load -- 300 20 600` | 20 usuarios, 302 s: 4 354 solicitudes, 0 errores; p95 232 ms; 100 % < 3 s (`correcciones-carga.txt`). El script de carga se corrigió para registrar el teléfono del apoderado, que RN03 ahora exige: la primera corrida, sin teléfono, tuvo 428 rechazos 422 correctos de esa regla. |
| `database/backup-check.php` | 52 tablas y 31 190 filas idénticas tras restaurar en una base nueva (`correcciones-respaldo.txt`) |

## Pendientes que no son defectos de código

Siguen vigentes los pendientes institucionales y de entorno de [DECISIONES-Y-PENDIENTES.md](DECISIONES-Y-PENDIENTES.md): datos reales, importe y QR autorizados, cupos y calendario oficiales, HTTPS, copias diarias, prueba con usuarios (RNF06) y carga en el servidor real.

## Revisión final de arquitectura y contenido del ZIP

- La migración es parcial. El LRPD y los diagramas delimitan los casos de uso migrados y los módulos que aún usan SQL directo.
- `Composicion.php` ensambla los repositorios para resolver la cuenta del portal y consultar la configuración, el detalle y la auditoría de pagos. Se conservan rutas, validaciones y formatos de respuesta.
- Los identificadores técnicos heredados se mantienen por compatibilidad.
- `output/` y `tests/http-test.log` ya estaban excluidos por `.gitignore`. El ZIP se armó a partir de archivos de entrega seleccionados. Se excluyó el volcado cuyo encabezado identifica una base aislada de interfaz `ie22627_ui_*`. Se conserva el esquema histórico sin filas de usuarios de `tests/fixtures/`, necesario para la prueba de actualización.
- En la revisión final pasaron ESLint, TypeScript, la compilación y la comprobación de sintaxis de los cuatro archivos PHP editados. El PHP 8.0 de XAMPP detuvo la suite unitaria al cargar una propiedad `readonly`. La repetición de las suites PHP requiere una versión compatible (8.1 o posterior). Las 426 comprobaciones corresponden a la ejecución previa conservada en `evidencia/`.
