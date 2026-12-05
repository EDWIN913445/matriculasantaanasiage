# Fase 2 — Arquitectura hexagonal

## Estructura en `api/`
- `Domain/` — reglas puras sin PDO ni HTTP.
  - `Shared/`: `ReglaNegocioError` (tipos VALIDACION, NO_ENCONTRADO, CONFLICTO y PROHIBIDO), `Validacion` (requerido, opcional, opción, fecha, hora, rango horario; mismos mensajes que `domain.php`) y `Anio` (año existente y abierto, fecha de inicio de clases).
  - `Matricula/`: `ReglasMatricula` (RN01, RN02, RN03), `ReglasSeccion` (sección compatible y cupo) y `ReglasCambioSeccion`.
  - Un archivo de reglas por módulo: `Estudiante/ReglasEstudiante`, `Traslado/ReglasTraslado`, `Asistencia/ReglasAsistencia` (incluye el algoritmo de intervalos de la hoja mensual), `Nomina/ReglasNomina` y `Horario/ReglasHorario`.
- `Application/Ports/` — puertos de repositorio (matrícula, estudiante, año, sección, fase, asistencia, traslado, nómina, horario, pago, oferta, inscripción), `AutorizacionPort` (ámbito año/sección), `AuditoriaPort` y `UnidadDeTrabajo`.
- `Application/UseCases/` — `CrearMatricula`, `GuardarEstudiante`, `CambiarSeccion`, `RegistrarTraslado`, `GuardarAsistencia`, `GenerarNomina`, `EnviarNomina` y `ProgramarBloqueHorario`. Ninguno abre transacciones: la capa HTTP los ejecuta dentro de `UnidadDeTrabajo`.
- `Infrastructure/Mysql/` — adaptadores PDO con el mismo SQL anterior, incluidos los `FOR UPDATE`, el orden de bloqueo (años antes que estudiante), `ON DUPLICATE KEY` y la restricción `uq_active_enrollment`. `MysqlAutorizacion` envuelve `assertScope`, `assertStudentScope` y `scopeSql`; `MysqlAuditoria` envuelve `auditEvent`.
- `Infrastructure/InMemory/RepositoriosMemoria.php` — implementaciones en memoria de todos los puertos, para pruebas unitarias.
- `Http/` — controladores delgados (`MatriculasController`, `EstudiantesController`, `AsistenciaController`, `NominasController`, `HorarioController`). `ErroresHttp` traduce los errores de dominio a los códigos que la API ya usaba (422, 404, 409, 403).
- `Composicion.php` — único lugar donde se eligen los adaptadores (`componer*`).

## Compatibilidad
- Rutas, recursos de `school.php`, formato de respuestas y mensajes sin cambios.
- `createEnrollment`, `saveStudent`, `changeSection`, `createTransfer`, `saveAttendance`, `attendanceStudents`, `createPayroll`, `sendPayroll` y `saveSchedule` quedan como envoltorios de una línea que delegan en el controlador o en el dominio. Se conservan porque los usan `school.php`, la continuidad y las cargas de prueba.
- `sendPayroll` sigue validando el permiso `payroll.write` (con CSRF) antes de abrir la transacción, como antes.
- Las consultas de solo lectura (listados, hoja de asistencia, ficha, detalle de nómina, plan semanal) siguen en los archivos anteriores; los adaptadores las reutilizan como modelo de lectura.

## Orden de migración y pruebas por módulo
Se ejecutó `npm test` completo después de cada módulo. Todas las ejecuciones terminaron en verde:

| Módulo | Resultado de `npm test` |
| --- | --- |
| Estudiantes | 19 unitarias + 133 integración + 7 instalación |
| Cambio de sección | 19 + 133 + 7 |
| Traslados | 19 + 133 + 7 |
| Asistencia | 19 + 133 + 7 |
| Nóminas | 19 + 133 + 7 |
| Horarios | 19 + 133 + 7 |

## Pruebas unitarias nuevas
`tests/unit/modulos-fase2.php`: 60 comprobaciones con repositorios en memoria, sin base de datos.
- Estudiantes: alta con apoderado principal y propietario; DNI; fecha de nacimiento; número de apoderados; un solo principal; apoderado ajeno; correo inválido; versión concurrente; estudiante inexistente; baja con historial (RN09); mes cerrado; fecha anterior a la matrícula; reingreso por ficha.
- Cambio de sección: caso feliz con historial; misma sección; otro grado; sin vacantes; fecha; mes cerrado; asistencia posterior; ámbito ajeno (403); matrícula inexistente.
- Traslados: salida aplicada con documentos sin duplicar; ingreso que reactiva la ficha; estudiante fallecido; ficha compartida fuera del ámbito; matrícula no activa; fecha fuera de la matrícula; sin documentos; institución inexistente.
- Asistencia: intervalos con días bloqueados tras una salida; estudiante de otra sección; guardado con versión; versión concurrente; cierre incompleto; cierre completo; mes cerrado de solo lectura; día no lectivo; estado no válido; celda ajena; registro en otra sección.
- Nóminas: V1 con instantánea y número; nueva versión sin confirmar; sección sin matrículas; tipo no válido; envío idempotente y auditado; versión distinta; nómina inexistente.
- Horarios: bloque en franjas consecutivas; cruce de sección y de docente; retiro; recreo; día no laborable; fuera del turno; sin turno; docente inactivo; área ajena; día no válido; bloque inexistente.

## Verificación de cierre de fase
Evidencias en `../evidencia/fase2-*.txt`:
- `npm test`: 19 + 60 unitarias, 133 de integración y 7 de instalación (219 comprobaciones), todo en verde.
- `npm run lint`, `npx tsc -b` y `npm run build`: sin errores.

## Cambios de comportamiento
| Regla | Cambio |
| --- | --- |
| RN01 | Al matricular, antes solo se rechazaba al estudiante fallecido. Ahora se rechaza a todo estudiante que no esté ACTIVO. El reingreso se hace por traslado de ingreso, que reactiva la ficha. |
| RN03 | Si no hay apoderado principal, ahora se acepta cualquier apoderado vinculado (antes se rechazaba). Sin ningún apoderado vinculado, se rechaza. |

Los demás módulos se migraron sin cambiar su comportamiento.
