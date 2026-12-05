# Cambios de la Fase 5 — Elección de turno, inscripción a cursos y horario personal

Fecha: 2026-12-04.

## Elección de turno (`ElegirTurno`)

- La matrícula se registra en una **sección provisional**. Con el pago CONFIRMADO, el estudiante (portal) o Secretaría (`enrollment-shift`) elige uno de los turnos del grado.
- Destino: la sección actual si ya tiene ese turno; si no, la **sección provisional** si pertenece al turno y tiene vacante; si no, la primera sección activa del mismo grado con vacante (por nombre). Sin vacante → 409 y la matrícula no se mueve.
- Reutiliza las reglas del cambio de sección (matrícula activa, meses cerrados, asistencia posterior) y registra **un único** cambio de sección de origen `Turno`, fechado en la fecha de matrícula (no en la fecha de hoy), para que la hoja de asistencia lo interprete como un cambio normal. Volver a la sección provisional elimina ese cambio.
- Solo **antes del inicio de clases** (`school_year_settings.classes_start_date`, distinta de la fecha de matrícula; si no se configura, se usa el inicio del año). Si Secretaría registró un cambio manual, el turno ya no se cambia en línea.
- **Historial de asistencia protegido**: si el estudiante tiene asistencia desde la fecha de matrícula, el cambio se rechaza.
- Cambiar de turno **reinicia la selección de cursos**.

## Inscripción a cursos (`InscribirCursos`)

- Tabla `course_registrations (enrollment_id, course_id)`.
- Requiere matrícula ACTIVA, año abierto, pago CONFIRMADO y elección explícita de turno. Confirmar el turno provisional también cuenta como elección. Valida la oferta de la sección, turno y año, el estado del curso, el horario semanal completo y los docentes activos. Rechaza duplicados (409), cursos ajenos (409), selección vacía o mayor de 40 (422) y **cruces de horario** entre cursos elegidos (409).
- Registro **atómico**: la selección completa reemplaza a la anterior dentro de una transacción; un rechazo no guarda nada.

## Horario personal

- Construido con los bloques de los cursos inscritos. Las exportaciones `schedule` (Secretaría, por matrícula) y `my-schedule` (portal) usan el motor existente. El servidor exige matrícula ACTIVA y pago CONFIRMADO en todos los formatos.

## Archivos

- Dominio: `api/Domain/Turno/ReglasTurno.php`, `api/Domain/Inscripcion/ReglasInscripcion.php`.
- Puertos: `TurnoRepository`, `OfertaRepository`, `InscripcionRepository`.
- Adaptadores: `MysqlTurnoRepository`, `MysqlOfertaRepository`, `MysqlInscripcionRepository` y equivalentes en memoria.
- HTTP: `MatriculaEnLineaController`, `enrollmentScheduleReport` en `api/online_enrollment.php`.
- Interfaz: `OnlineEnrollmentView` (portal y diálogo «Turno y cursos» en Pagos de matrícula).

## Pruebas

- Unitarias: destino de sección, vacantes, provisional, mismo turno, inicio de clases, cambio manual, asistencia, disponibilidad, duplicados, cruces (incluido bloque contiguo que no cruza), atomicidad y reemplazo.
- Integración: reubicación a la sección de la tarde con fecha de matrícula, oferta excluye curso inactivo, inscripciones inválidas sin efectos, inscripción válida y horario, descarga del PDF, sin vacante, consulta de Secretaría, regreso a la sección provisional, bloqueo tras el inicio de clases.
- Nota: el cruce entre cursos de una misma sección no puede producirse por la API porque la Fase 6 impide bloques superpuestos en la sección; por eso se cubre con pruebas unitarias.
