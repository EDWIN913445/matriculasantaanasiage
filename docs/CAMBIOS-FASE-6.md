# Cambios de la Fase 6 — Docentes, cursos y horarios

Implementación del 2026-12-04, actualizada con las correcciones del 2026-12-05.

## Alcance implementado

- `schedule_blocks.course_id` admite `NULL` para conservar el legado. La migración enlaza un bloque antiguo por sección y nombre de curso solo si existe un candidato activo. El informe conserva y distingue los casos sin coincidencia y los ambiguos.
- `course_catalog.code` es único en todo el catálogo institucional sin distinguir mayúsculas. `courses` conserva las ofertas por sección. Los códigos antiguos en conflicto quedan en `legacy_code` hasta que Administración los regularice.
- `ProgramarBloqueHorario`:
  - exige un curso de la sección con código institucional para altas y ediciones. Los clientes que envían `area_name` conservan compatibilidad cuando el nombre identifica un curso de la sección;
  - el curso debe pertenecer a la sección (422) y estar activo (409); un curso inactivo conserva su historial;
  - **horas pedagógicas**: cada bloque dura un múltiplo de la hora pedagógica. La programación puede completarse por etapas y la oferta solo admite inscripciones cuando la suma semanal alcanza exactamente `horas × minutos por hora pedagógica`;
  - evita cruces de **docente**, **sección** y **ambiente** (aula vinculada a la sección), respeta turno, días laborables, franjas y recreos (reglas existentes);
  - docente inactivo no recibe programación nueva (422); varios bloques por curso.
- El reporte `schedule-links` muestra cobertura de horas, bloques sin curso con sus posibles candidatos y cursos pendientes de código institucional. Está disponible en Horario y en `database/report-schedule-links.php`.
- Interfaz de Horario: selector de **Curso** (con horas y estado) junto al campo Área existente; elegir un área vincula su curso.

## Archivos

- `database/schema.sql` / `schema_mysql9.sql`; `api/Domain/Horario/ReglasHorario.php`; `api/Application/UseCases/ProgramarBloqueHorario.php`; `api/Infrastructure/Mysql/MysqlHorarioRepository.php`; `HorarioMemoria`; `api/online_enrollment.php` (`scheduleLinkReport`); `api/security.php` (`scheduleCatalogs` devuelve cursos); `src/pages/school/Schedule.tsx`.

## Pruebas

- Unitarias: vínculo por ID o nombre, varios bloques, exceso de horas, edición sin doble conteo, curso inactivo o ajeno, cruce de ambiente, docente inactivo y rechazo de un área sin curso.
- Regresiones de auditoría: duración pedagógica, oferta incompleta, migración con 0/1/2 candidatos, rechazo de un alta sin curso y regularización de códigos.
- Integración: lo anterior por HTTP, migración repetida sobre filas antiguas y reporte de cobertura.
- Interfaz: la prueba de horario de `npm run test:ui` sigue pasando con el nuevo campo.

## Otras correcciones hechas al cerrar las Fases 3 a 6

- **Asistencia**: guardar una hoja completa hacía dos consultas por celda (≈4,6 s para 2 200 celdas). Ahora lee los registros existentes en una consulta y escribe por lotes (≈0,8 s), con las mismas reglas.
- **Prueba de interfaz** (`tests/browser.mjs`, `tests/browser-completion.mjs`, `tests/browser-fixture.php`): fallaba desde la línea base (paso 5) porque asumía dos años activos editables a la vez, mientras la interfaz solo edita el año activo más reciente. Ahora activa 2027 solo en los pasos que lo modifican (`tests/set-year-status.php`, limitado a bases `ie22627_*` en modo prueba) y admite la página interna de descargas de Edge. Resultado: 41/41.

## Evidencia

La evidencia histórica usa el prefijo `fase3a6-`. Los resultados posteriores a las correcciones usan `correcciones-` en la carpeta `evidencia/` de la entrega.
