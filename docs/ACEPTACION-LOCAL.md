# Aceptación local — 29/11/2026

Fuente: `E:\IE-22627`, revisión sobre `1d11862`, sin cambios posteriores al comenzar. Se conservaron las tecnologías y el diseño institucional. No hubo push ni sustitución de la instalación antigua. Las rutas de las tablas son relativas a `/ie-22627/` en el servidor de revisión aislado.

Se contrastaron las dos grabaciones recuperadas. Los tiempos son posiciones del archivo, no la hora del reloj visible en el video. Se revisaron panorámicas a intervalos y fotogramas de detalle en los puntos indicados. La columna «Referencia observable» describe lo que se ve; «Resultado local» corresponde a ejecución de esta aplicación. No se trasladaron nombres, documentos, credenciales, escudos o registros de la referencia a los fixtures ni a esta documentación.

## Parte 1 — grabación del 21/10/2026, 4:18

| Parte | Minuto | Función / referencia observable | Ruta del proyecto | Formato local | Resultado local comprobado |
| --- | --- | --- | --- | --- | --- |
| 1 | 00:10 | Listado de ambientes con código, ubicación, capacidad, área m², condición e impresión | `/administracion/ambientes`; `src/pages/school/AdministrationPages.tsx`, `api/administration.php` | Pantalla, impresión, PDF/XLSX/CSV | Alta, consulta, edición, desactivación, búsqueda, ubicación/m²/condición y vínculo con sección conservados tras recarga; guardado móvil. |
| 1 | 00:32 | Consulta de años y periodos que pueden llegar al año calendario siguiente | `/administracion/anios`; `api/data.php`, `api/planning.php` | Pantalla | Periodo real validado; noviembre/diciembre a enero/febrero se identifican por fecha. Se rechazan más de doce meses distintos y cambios que afecten asistencia. |
| 1 | 00:42 | Formulario del año con fechas, días de semana, turno y distribución de horas | `/administracion/anios`; `src/pages/school/YearPlan.tsx` | Pantalla | Días, minutos pedagógicos, configuración por año y total semanal persistidos en escritorio/móvil; 2027 no modifica 2026. |
| 1 | 00:48 | Distribución por turno, franjas de clase y recreo | Misma ruta; `api/planning.php` | Pantalla | Contigüidad independiente del orden recibido; cruces/fuera de turno rechazados; clases existentes protegidas. |
| 1 | ≈01:30 | Se abre el formulario de fase | `/administracion/fases`; `src/pages/CrudPages.tsx` | Pantalla | Flujo existente conservado; fases activas/fechas comprobadas por las regresiones de matrícula. No se atribuye un guardado exitoso al fotograma de referencia. |
| 1 | ≈01:50 | Listado de periodos de evaluación | `/administracion/periodos`; `src/pages/CrudPages.tsx` | Pantalla | Configuración anterior conservada; no se amplió Evaluación por aparecer su acceso en otros menús. |
| 1 | ≈02:10–02:50 | Listado y formulario de grados/secciones | `/administracion/grados`; `src/pages/AcademicPages.tsx` | Pantalla, impresión, PDF/XLSX/CSV | Aforo, cursos y asignación real de ambiente/turno; relación visible tras recarga y después de desactivar catálogo. Descargas reabiertas. |
| 1 | 03:10 | Formulario de vacantes de 2027 por grado, regulares y NEE | `/administracion/vacantes`; `src/pages/school/AnnualVacancies.tsx`, `api/planning.php` | Pantalla | Enteros no negativos, subtotales, persistencia y aislamiento de cifras 2026/2027; guardado móvil. |
| 1 | ≈03:30 | Identificación para registro de personal | `/administracion/personal`; `src/pages/StaffPages.tsx` | Pantalla | Registro existente conservado; docentes usados desde catálogos reales en el horario local. No se copiaron identificaciones de la referencia. |
| 1 | 03:58–04:04 | Selección de grado/personal y asignación de áreas | `/administracion/asignaciones`; `src/pages/StaffPages.tsx` | Pantalla | Asignaciones previas conservadas; las áreas de un bloque se validan contra la sección. |
| 1 | 04:07 | Cuadrícula semanal, turno/grado/sección, clase sobre varias franjas y recreo | `/administracion/asignaciones` → Horario, `/horario`; `src/pages/school/Schedule.tsx` | Pantalla | Clase de 90 minutos mostrada como un solo bloque sobre dos franjas. Docente/área, recreo y cinco filtros comprobados; guardado, recarga y edición móvil. Cambiar turno/calendario a un hueco se rechaza. |

La parte 1 también muestra accesos del menú y opciones de reportes al final; eso no demuestra el funcionamiento de módulos no abiertos. PDF/XLSX/CSV de ambientes y grados se completaron por el encargo actual. Excel no se atribuye a esta grabación.

## Parte 2 — grabación del 10/11/2026, 4:03

| Parte | Minuto | Función / referencia observable | Ruta del proyecto | Formato local | Resultado local comprobado |
| --- | --- | --- | --- | --- | --- |
| 2 | ≈00:10 | Inicio de matrícula individual por identificación | `/matricula/individual`; `src/pages/school/EnrollmentPages.tsx`, `api/enrollments.php` | Pantalla | Cuatro pasos, representante, aforo y persistencia; duplicados, sección llena y carrera por última vacante rechazados. |
| 2 | ≈00:30 | Continuidad con selección de destino y listado | `/matricula/continuidad`; mismos archivos | Pantalla | Resultados por estudiante, no duplicación; una matrícula histórica autorizada no habilita una activa ajena. |
| 2 | ≈00:50 | Gestión de traslado de ingreso con listado | `/matricula/traslados`; `src/pages/school/MovementPages.tsx` | Pantalla | Ingreso/salida, búsqueda, documentos e historial. Regresión: salida 2026 conserva matrícula activa 2027. |
| 2 | ≈01:10 | Búsqueda de institución por nombre/ubicación, con resultados vacíos | Misma ruta; `api/enrollments.php` | Pantalla | Catálogo local de prueba, búsqueda/paginación y selección real. No se consultó un padrón externo ni se inventó un resultado de la referencia. |
| 2 | 01:30 | Estudiantes por sección, selección de grado/sección e impresión | `/matricula/reportes/estudiantes-seccion`; `src/pages/school/ReportsPages.tsx` | Pantalla, impresión, PDF/XLSX/CSV | Todas las páginas autorizadas; documentos de 1 y 101 estudiantes, filtros/orden/totales comprobados. |
| 2 | 01:50 | Formulario de generación de nómina con responsable, resolución y fecha | `/matricula/nomina`; `api/enrollments.php`, `api/access.php` | Pantalla, impresión, PDF/XLSX/CSV | Versiones persistidas, envío interno concurrente idempotente y bandeja. Se exporta V1 después de generar V2. |
| 2 | ≈02:10–02:30 | Apertura de pestaña/visor de PDF, con carga visible | Misma ruta; `api/export_files.php` | PDF | Se generaron y reabrieron PDF reales locales; la pantalla de carga del video no demuestra su contenido final. No se atribuyó a la referencia la gestión local de versiones o el formato Excel. |
| 2 | ≈03:10 | Identificación del estudiante y pestañas de ficha | `/estudiantes`; `src/pages/school/StudentsPage.tsx`, `api/students.php` | Pantalla | Ficha/representantes existentes conservados, estado e historial dentro del ámbito. Consulta muestra ficha breve sin formularios ni campos privados. |
| 2 | ≈03:30 | Cambio de sección y búsqueda de estudiante matriculado | `/matricula/cambio-seccion`; `src/pages/school/MovementPages.tsx`, `api/security.php` | Pantalla | Secretaría realiza cambio válido sin enviar año. PHP deriva el año de la matrícula y rechaza origen o destino ajenos. Historial persistido. |
| 2 | 03:54 | Resumen por grado/sección/mes, leyenda de cuatro estados, hoja cerrada y acceso PDF | `/asistencia`; `src/pages/school/AttendancePage.tsx`, `api/attendance.php` | Pantalla, impresión, PDF/XLSX/CSV | Los cuatro estados exactos y sus transiciones se comprobaron desde la interfaz. Un mes cerrado conserva PDF/Excel y bloquea edición; 101 filas completas. Reingreso y cruce diciembre/enero protegidos. |

Excel, reportes de cuentas/bitácora, filtros de Seguridad, matriz de perfiles y puesta en servicio son requisitos actuales del usuario; no se presentan como funciones observadas en el video. Evaluación, Materiales, Certificados, Talleres, Costos, Mensajería y otros nombres de menú no abiertos permanecen fuera de esta ampliación.

## Resultados ejecutados sobre la fuente final

| Comando / prueba | Resultado |
| --- | --- |
| `npm run lint` | Correcto. |
| `npm run build` | Correcto. `dist/index.html` enlaza `index-CR7KzUpg.js`; no se usa el bundle antiguo de Apache. |
| `npm test` | **133** comprobaciones HTTP/MariaDB y **7** de instalación, administrador inicial, DML mínimo y cookies; todas correctas. |
| `npm run test:ui` | **41** grupos de aceptación correctos, sin errores JavaScript. 1440×1000 y 390×844. |
| `npm run test:pdf` | **20 PDF**, **15 XLSX**, **10 CSV** descargados/reabiertos. Comparación de contenido, estructura OOXML, tipos de celda, versión, filtros y totales. |
| `npm audit --omit=dev` | **0 vulnerabilidades**. El motor PDF PHP está inventariado por separado con su procedencia/licencia. |
| `php -l` sobre `api`, `database`, `tests` | **37 archivos correctos**, incluidos motor PDF y métricas. |
| `database/backup-check.php` | Restauración en base nueva: **44 tablas y 1.509 filas idénticas** al origen aislado. |
| Instalación vacía | Dos migraciones sin ejemplos/cuentas, primer administrador con contraseña aleatoria por stdin, rechazo de segunda inicialización y sesión real con CSRF. |
| Usuario MariaDB mínimo | Inicio de sesión y guardado administrativo con solo SELECT/INSERT/UPDATE/DELETE; crear tablas rechazado. |
| Producción / cookies | Secure/HttpOnly/SameSite=Strict y cookie de sesión comprobados; HTTP rechazado en `production`. TLS/certificado reales quedan para el servidor elegido. |

El frontend del resumen también se actualiza al guardar/cerrar; cada mes autorizado puede abrirse desde su tarjeta. Se realizaron escrituras y recargas de los cinco flujos en escritorio y móvil emulado. Desde Seguridad se creó una cuenta, se restableció su contraseña, se comprobó la revocación y se desactivó la cuenta. Consulta se verificó también con una segunda sesión móvil y sin accesos de Administración en el menú.

La API cubre los seis perfiles, solicitudes directas, CSRF, inactividad, cierre, revocación por contraseña/estado/ámbitos, receptor limitado y límites de ingreso. Las regresiones de matrícula, traslado, reingreso, cambio y nómina permanecen activas. Se comprobó enero de 2029 dentro de un periodo iniciado en noviembre de 2028: su cierre protege movimientos desde diciembre, pero no impide una matrícula posterior válida de febrero.

## Documentos

| Grupo | Filas | Páginas comprobadas |
| --- | ---: | ---: |
| Impresión: estudiantes/nómina/asistencia cortos | 1 cada uno | 1 cada uno |
| Impresión: estudiantes/nómina/asistencia largos | 101 cada uno | 6 cada uno |
| Descarga PHP: estudiantes por sección / nómina V1 | 101 cada uno | 5 cada uno |
| Descarga PHP: asistencia cerrada corta / asistencia larga | 1 / 101 | 1 / 4 |
| Descarga PHP: grados / ambiente filtrado / cuenta filtrada | 5 / 1 / 1 | 1 cada uno |
| Descarga PHP: bitácora filtrada | 101 | 5 |
| Descargas por controles UI: estudiantes/nómina/asistencia cerrada | 101 cada uno | 5 / 5 / 4 |
| Descargas por controles UI: ambiente, grados, bitácora filtrada | Listado filtrado completo | 1 cada uno |

Los PDF se abrieron con PyMuPDF, se renderizaron todas las páginas y se revisaron visualmente las pantallas/representaciones relevantes. Sin páginas vacías; códigos y nombres de la misma fila permanecen juntos; no faltan ni se repiten registros; todos los días y leyenda de asistencia se conservan. La verificación de descargas PHP comprueba además que los límites de texto están dentro de cada página.

Los XLSX se abrieron con openpyxl y también se inspeccionó su ZIP/XML: hoja/estilos, cadenas/números/fechas, ausencia de fórmulas, las 101 filas y contenido exacto respecto de los datos autorizados. `0000123` conserva ceros y `=2+3` se mantiene como cadena literal. Los CSV fueron reabiertos con el lector CSV y se verificaron prefijos neutralizados. Los documentos de Seguridad no contienen contraseñas, hashes, CSRF, tokens ni `auth_version`. El receptor pudo descargar solo la versión efectivamente recibida.

## Evidencia local y separación de instalaciones

- API final: `ie22627_test_20261129_200440_5614`; log `output/api-final.log`.
- Instalación final: `ie22627_install_20261129_200453_b457c3`.
- Interfaz final: `ie22627_ui_20261129_200959_b290`; manifiesto `output/qa/resultado.json`, log `output/ui-final.log`.
- Restauración: `ie22627_restore_20261129_200634_a8a1f1`; manifiesto `output/backups/last-check.json`, SHA-256 `be1e5f4e97db041b491e3f666eab1bc57c34aed961df7738338ef418ea293b6d`.
- PDFs de impresión: `output/pdf`; capturas y descargas UI: `output/qa`; descargas API, renderizados y comparación: `output/exports/manifest.json` y `verified.json`.
- Grabaciones/fotogramas: referencias recuperadas de Downloads, examinadas localmente; los fotogramas temporales se descartaron después de la inspección para no conservar copias de datos personales. Los videos originales se conservaron.
- MariaDB de aceptación: instancia nueva `127.0.0.1:3307`, datos en `output/mariadb-local`. No se tocó el directorio de datos de XAMPP.
- Apache antiguo: `C:\xampp\htdocs\ie-22627\index.html` conserva `index-BEgC8AhI.js`. Fuente nueva: `E:\IE-22627\dist` más `api`, servida por un PHP local independiente. `npm run review` deja la ruta de revisión separada y registra su URL/base en `output/review.json`.

Los nombres exactos identifican datos ficticios de aceptación. Las suites no eliminan esas bases. Los artefactos `output` están ignorados por Git y no se despliegan.

## Límites de producción

La aceptación local no actualiza la plataforma antigua ni valida un certificado real. Hace falta preparar PHP/MariaDB mantenidos, repetir comprobaciones allí, configurar credenciales, dominio/TLS, sesiones y copias fuera del servidor; luego actualizar XAMPP/base en una ventana separada. Procedimiento en [PUESTA-EN-SERVICIO.md](PUESTA-EN-SERVICIO.md). Móvil emulado en Chrome; sin dispositivo físico, otros motores, impresora o Excel de escritorio. No se creó una cuenta real ni se publicaron cambios.
