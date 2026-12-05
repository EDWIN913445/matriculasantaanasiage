# Continuación — Sistema de matrícula de la I.E. Santa Ana, Chincha Alta

Actualizado: 2026-12-05. Las fases 2 a 8 y las correcciones de la auditoría están implementadas y probadas. Antes de declarar la entrega terminada falta: (1) la aprobación de la Dirección en [SOLICITUD-APROBACION-INSTITUCIONAL.md](docs/SOLICITUD-APROBACION-INSTITUCIONAL.md); (2) los datos oficiales (importe, QR, cupos, horas y calendario); (3) HTTPS, copias diarias, disponibilidad, carga y usabilidad en el servidor real.

## Estado

| Fase | Resultado | Documento |
| --- | --- | --- |
| 2 | Línea base y migración de módulos a arquitectura hexagonal | [CAMBIOS-FASE-2](docs/CAMBIOS-FASE-2.md) |
| 3 | Pagos con QR: importe, QR y cuenta configurables (sin valores inventados), registro, confirmación manual, anulación y bitácora | [CAMBIOS-FASE-3](docs/CAMBIOS-FASE-3.md) |
| 4 | Portal del estudiante (rol `estudiante`, pertenencia verificada en el servidor) | [CAMBIOS-FASE-4](docs/CAMBIOS-FASE-4.md) |
| 5 | Elección de turno, inscripción atómica a cursos y horario personal | [CAMBIOS-FASE-5](docs/CAMBIOS-FASE-5.md) |
| 6 | Cursos vinculados a bloques horarios, horas pedagógicas y cruces | [CAMBIOS-FASE-6](docs/CAMBIOS-FASE-6.md) |
| 7 | Validación de RF01–RF12, RNF01–RNF07 y RN01–RN11, con correcciones | [CAMBIOS-FASE-7](docs/CAMBIOS-FASE-7.md) |
| 8 | Informe de pruebas, carga con 20 usuarios, respaldo y restauración, matriz | [CAMBIOS-FASE-8](docs/CAMBIOS-FASE-8.md), [MATRIZ](docs/MATRIZ-TRAZABILIDAD.md) |
| Auditoría | Corrección de H01–H10 del informe del 2026-12-04 y del aviso de guardado de «Matrícula en línea» | [CAMBIOS-CORRECCIONES-AUDITORIA](docs/CAMBIOS-CORRECCIONES-AUDITORIA.md) |

## Última verificación (2026-12-04; actualizada el 2026-12-05 en las filas indicadas)

| Comprobación | Resultado |
| --- | --- |
| `npm run lint` / `npx tsc -b` / `npm run build` | Código de salida 0 |
| Unitarias | 148 correctas |
| Integración | 174 correctas |
| Instalación | 7 correctas |
| Regresiones de la auditoría | 71 correctas, 0 hallazgos pendientes (2026-12-05) |
| Actualización desde la entrega original | 26 correctas: dos migraciones con datos, cuentas, permisos y ámbitos |
| Interfaz | 41 de 41 + 20 de pagos y portal (2026-12-05) |
| Carga (20 usuarios, 5 min) | 4 354 solicitudes, 0 errores, p95 232 ms, 100 % < 3 s (2026-12-05) |
| Respaldo y restauración | 52 tablas y 31 190 filas idénticas (2026-12-05) |

La evidencia está en la carpeta `evidencia/` de la entrega: `final-*.txt` y `fase8-*`.

La entrega consolidada conserva los registros de las 426 comprobaciones en `evidencia/correcciones-npm-test.txt`. En esta preparación se volvieron a ejecutar ESLint y la compilación con TypeScript. También se reabrieron con éxito los PDF, XLSX y CSV de las pruebas guardadas. La suite PHP queda respaldada por su registro previo. El XAMPP disponible en este equipo incluye PHP 8.0 y el código requiere al menos PHP 8.1.

## Cómo continuar

1. Leer [DECISIONES-Y-PENDIENTES.md](docs/DECISIONES-Y-PENDIENTES.md): los pendientes que quedan dependen de la institución (datos reales, importe y QR autorizados, cupos, calendario y RN03) o del servidor real (HTTPS, copias diarias, disponibilidad, carga en la red real).
2. Antes de cualquier cambio, ejecutar `npm test` y `npm run test:ui` contra un MariaDB de pruebas (variables `IE22627_DB_HOST`/`IE22627_DB_PORT`). No avanzar con pruebas fallidas.
3. Las pruebas crean bases `ie22627_test_*`, `ie22627_ui_*`, `ie22627_install_*`, `ie22627_test_carga_*` y `ie22627_restore_*`, y no las borran: eliminarlas manualmente cuando ya no se necesiten.
4. Para instalar o actualizar: [MANUAL-INSTALACION.md](docs/MANUAL-INSTALACION.md). Para los usuarios: [MANUAL-USUARIO.md](docs/MANUAL-USUARIO.md).
5. No volver a incorporar contraseñas predeterminadas, importes ni datos institucionales inventados.

## Documentos históricos

`docs/ETAPA-2-REQUISITOS.md`, `ETAPA-3-REQUISITOS.md`, `USO-REAL-REQUISITOS.md`, `VERIFICACION-ETAPA-3.md`, `ACEPTACION-LOCAL.md` y `PUESTA-EN-SERVICIO.md` conservan el contexto de etapas anteriores. Algunos mencionan el nombre técnico «IE 22627», que se mantiene en la ruta `/ie-22627/`, la base `ie_22627` y las variables `IE22627_*` por compatibilidad (ver la decisión 1).
