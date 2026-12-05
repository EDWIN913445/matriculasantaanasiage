# Sistema de matrícula — I.E. Santa Ana, Chincha Alta

Gestión escolar y matrícula en línea con React, TypeScript y Vite en la interfaz, y PHP 8.1 o posterior, PDO y MariaDB en el servidor. La migración a arquitectura hexagonal es parcial. Las funciones de las fases 2 a 8 cuentan con evidencia de laboratorio y las correcciones de auditoría están documentadas en [CAMBIOS-CORRECCIONES-AUDITORIA.md](docs/CAMBIOS-CORRECCIONES-AUDITORIA.md). **No está listo para declararse terminado**. Faltan las aprobaciones de las reglas pendientes, los datos oficiales, la autorización y revisión normativa de cobros, y las verificaciones con usuarios y en el servidor institucional. [Solicitud de aprobación](docs/SOLICITUD-APROBACION-INSTITUCIONAL.md)

- Instalación: [docs/MANUAL-INSTALACION.md](docs/MANUAL-INSTALACION.md) · seguridad del servidor: [docs/PUESTA-EN-SERVICIO.md](docs/PUESTA-EN-SERVICIO.md)
- Uso: [docs/MANUAL-USUARIO.md](docs/MANUAL-USUARIO.md)
- Estado y continuación: [CONTINUAR.md](CONTINUAR.md)
- Correcciones del 2026-12-05 (ficha sin matrícula, pago por QR con pagador y verificación, cambio de sección, aulas y hora pedagógica): [docs/CAMBIOS-CORRECCIONES-2026-12-05.md](docs/CAMBIOS-CORRECCIONES-2026-12-05.md)
- Cambios por fase: [0](docs/CAMBIOS-FASE-0.md) · [1](docs/CAMBIOS-FASE-1.md) · [2](docs/CAMBIOS-FASE-2.md) · [3](docs/CAMBIOS-FASE-3.md) · [4](docs/CAMBIOS-FASE-4.md) · [5](docs/CAMBIOS-FASE-5.md) · [6](docs/CAMBIOS-FASE-6.md) · [7](docs/CAMBIOS-FASE-7.md) · [8](docs/CAMBIOS-FASE-8.md)
- [Matriz de trazabilidad](docs/MATRIZ-TRAZABILIDAD.md) · [Diagramas](docs/DIAGRAMAS.md) · [Aprobaciones pendientes](docs/SOLICITUD-APROBACION-INSTITUCIONAL.md) · [Decisiones y pendientes](docs/DECISIONES-Y-PENDIENTES.md) · Propuesta de corrección del LRPD: `docs/PROPUESTA-CORRECCION-LRPD-CAP4.docx`

El código modular, la dirección, los cupos y el calendario oficiales siguen pendientes de confirmar. Para 2026, el formulario de pagos propone S/ 50.00 y el QR de Yape suministrado. Administración publica ambos al guardar.

`matriculazip2264.zip` reúne la versión consolidada, el LRPD corregido, los documentos de las fases 0–8 y la evidencia seleccionada. Incluye `ie_22627.sql` como esquema instalable para XAMPP. Los respaldos, registros, capturas de trabajo y cuentas locales se conservan fuera de la entrega. Las versiones intermedias de código por fase se mantienen como pendientes de evidencia histórica.

El informe completo revisado está en [Word](docs/LRPD_Arquitectura_Santa_Ana-Corregido.docx) y [PDF](docs/LRPD_Arquitectura_Santa_Ana-Corregido.pdf).

## Inicio rápido (desarrollo)

```powershell
npm ci
npm run dev
```

## Pruebas

Las pruebas usan un MariaDB de pruebas y crean bases nuevas; nunca modifican la base de trabajo:

```powershell
$env:IE22627_DB_HOST='127.0.0.1'; $env:IE22627_DB_PORT='3307'
npm test
```

| Comando | Qué ejecuta |
| --- | --- |
| `npm test` | 171 unitarias, 208 de integración, 7 de instalación, 71 regresiones de la auditoría (H01–H09) y 28 de actualización desde la entrega original. |
| `npm run test:ui` | 41 grupos de interfaz y 26 de pagos, QR, portal y ficha nueva (escritorio y móvil). Requiere `npm run build` y Chrome o Edge (`CHROME_BINARY`). |
| `npm run test:load -- 300 20 600` | Carga con 20 usuarios: p95 232 ms y 0 errores en el equipo de prueba (2026-12-05). |
| `npm run lint`, `npm run build` | Análisis estático y compilación. |

## Arquitectura (`api/`)

Los casos de uso de matrícula, estudiantes, cambio de sección, traslados, asistencia, nóminas, bloques de horario, pagos, turnos e inscripción se migraron a puertos y adaptadores. Seguridad y cuentas (`security.php`), administración institucional (`administration.php`), catálogos (`data.php`), planificación (`planning.php`) y reportes aún usan funciones procedurales y SQL directo. Los identificadores técnicos heredados `IE22627`, `IE22627_*`, `ie_22627`, `ie-22627-admin` y `/ie-22627/` preservan compatibilidad con la instalación y la configuración existentes.

```
Domain/          reglas puras (Matricula, Pago, Turno, Inscripcion, Horario, Asistencia, ...)
Application/     Ports/ (contratos de repositorio) y UseCases/ (casos de uso, sin PDO ni HTTP)
Infrastructure/  Mysql/ (adaptadores PDO) e InMemory/ (adaptadores para pruebas)
Http/            controladores delgados; ErroresHttp traduce reglas a 422/404/409/403
Composicion.php  ensambla casos de uso con sus adaptadores
school.php       enrutador ?resource=..., sesión, permisos, ámbitos y CSRF
```

## Funciones y rutas

| Ruta | Función |
| --- | --- |
| `/acceso` | Ingreso, límite de intentos y cierre de sesión. |
| `/estudiantes` | Ficha y apoderados, búsqueda y filtros. |
| `/matricula/individual`, `/continuidad`, `/traslados`, `/cambio-seccion` | Matrícula y movimientos con aforo e historial. |
| `/matricula/pagos` | **Fase 3**: pagos de matrícula. Registro, confirmación o anulación con bitácora, y diálogo «Turno y cursos». |
| `/matricula/reportes/estudiantes-seccion`, `/matricula/nomina`, `/matricula/nominas-recibidas` | Reportes PDF/XLSX/CSV y nóminas versionadas. |
| `/administracion/*` | Institución, años, periodos, fases, grados y cursos (código y estado), personal, ambientes, turnos, vacantes, fechas especiales, asignaciones y seguridad. |
| `/administracion/matricula-en-linea` | **Fase 3**: importe, cuenta, QR, instrucciones e inicio de clases. Si 2026 aún no tiene configuración, el formulario propone S/ 50.00 y el QR de Yape incluido. Se publican al guardar. |
| `/horario` | **Fase 6**: bloques vinculados a cursos, horas pedagógicas, cruces, e informe de vínculo e inscripciones por curso. |
| `/asistencia` | Hoja mensual, guardado por lotes y cierre. |
| Portal del estudiante | **Fases 4 y 5**: matrícula, pago con QR, turno, cursos y horario descargable. |

## Perfiles

| Perfil | Alcance |
| --- | --- |
| administrador | Toda la institución; configuración, cuentas, pagos y bitácora. |
| secretaria | Fichas, matrícula, pagos (registro; confirmación con el permiso `payments.confirm`), turno y cursos asistidos, en sus ámbitos. |
| docente | Asistencia y horario de sus secciones (cierre con un permiso aparte). |
| consulta, emisor, receptor | Lectura reducida, envío de nóminas y bandeja de nóminas recibidas. |
| estudiante | Solo su portal; la API rechaza cualquier otro recurso (403). |

## Seguridad

- Sesión obligatoria y CSRF en todas las escrituras.
- Permisos y ámbitos comprobados en PHP.
- Contraseñas con `password_hash` (mínimo 14 caracteres) y **ninguna contraseña predeterminada**.
- Cookies HttpOnly/SameSite=Strict/Secure; HTTPS obligatorio en `production`.
- Revisión completa en [docs/DECISIONES-Y-PENDIENTES.md](docs/DECISIONES-Y-PENDIENTES.md).
