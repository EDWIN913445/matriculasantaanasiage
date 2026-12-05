# Verificación de entrega — 27 de noviembre de 2026

Verificación inicial de la etapa 3 en `E:\IE-22627`. Se conservó la base escolar. La aplicación local está disponible en `http://localhost/ie-22627/`. Consulta [CONTINUAR.md](../CONTINUAR.md) para la revisión adicional y las diferencias con las grabaciones.

## Ocho puntos

Las rutas son relativas a `/ie-22627/`.

| Punto | Ruta normal | Resultado comprobado |
| --- | --- | --- |
| 1. Ambientes | `/administracion/ambientes` y `/administracion/grados` | Alta, consulta, edición, búsqueda y desactivación. Aula vinculada a sección, visible en ambas pantallas tras recargar. Código único por sede, capacidad entera/positiva y referencias preservadas con su estado. |
| 2. Turnos | `/administracion/turnos`, acceso también en `/administracion/anios`; asignación en `/administracion/grados` | Turno anual creado, editado y asignado. Horas invertidas rechazadas con mensaje. Desactivar conserva relación y estado. Nombre anual único. |
| 3. Fechas especiales | `/administracion/fechas-especiales` → `/asistencia` | Día no lectivo con motivo, bloqueado en marzo de 2026. Edición y retirada persistidas. Crear/editar/mover/retirar afectando un mes cerrado o asistencias devuelve conflicto sin alterar información. |
| 4. Horario real | `/administracion/asignaciones` → Horario | Guardado, recarga, edición, filtros por docente/sección y eliminación. Cruces de docente o sección, horas fuera del turno, docente/área no válidos rechazados por el servidor. |
| 5. Envío de nómina | `/acceso`, `/matricula/nomina`, `/matricula/nominas-recibidas` | Versión 1 generada/consultada/confirmada desde dos sesiones; una sola recepción. Actor y fecha de sesión. V1 sigue consultable tras generar V2. Anónimo, rol consulta, receptor que intenta enviar y petición sin token rechazados por API. |
| 6. Reingreso | `/matricula/individual`, `/matricula/traslados`, `/estudiantes`, `/asistencia` | 9 de marzo editable, 13 TR, 17 editable, 23 RE; una fila. Igual con intervalos inversos. Asistencias históricas válidas conservadas y cierre protegido. |
| 7. Matrícula futura | `/matricula/continuidad`, `/matricula/traslados`, `/estudiantes`, `/asistencia`, reporte por sección | Matrículas 2026 y 2027 simultáneas; salida solo de 2026. Año 2027 Activo en ficha/filtros/reporte y asistencia editable; 2026 Trasladado. |
| 8. PDF | `/matricula/reportes/estudiantes-seccion`, `/matricula/nomina`, `/asistencia` | Seis PDF reales, reabiertos, renderizados e inspeccionados. Cortos: 1 página; con 80 estudiantes: 5 páginas. Sin hojas vacías ni filas omitidas/repetidas/partidas; 31 días y leyenda visibles. |

## Pruebas repetibles

```powershell
npm run lint
npm run build
npm test
npm run test:ui
npm run test:pdf
Get-ChildItem api,database,tests -Filter *.php -Recurse | ForEach-Object {
  & 'C:\xampp\php\php.exe' -l $_.FullName
  if ($LASTEXITCODE -ne 0) { throw "PHP inválido: $($_.FullName)" }
}
```

- Lint y compilación: correctos.
- HTTP/MariaDB: **83 comprobaciones**, incluidas reglas, regresiones, permisos, última vacante y primer envío concurrentes. Base conservada: `ie22627_test_20261127_185202_e50c`.
- Playwright/Chrome: **31 grupos de aceptación**, controles reales, guardado y recarga; sin errores JavaScript. Base conservada: `ie22627_ui_20261127_185553_3eaf`.
- PHP: **22 archivos correctos**.
- CSV: descargas de 1 y 80 registros reabiertas y comprobadas completas.
- Interfaz: capturas con contenido cargado a 1440×1000 y 390×844. Formularios, tablas con desplazamiento horizontal y bandeja móvil revisados; edición móvil comprobada tras recarga.

También se verificaron matrícula individual por cuatro pasos, continuidad 2026–2027, traslado con documentos, cambio de sección e historial, nómina versionada, CSV y completar/guardar/cancelar/limpiar/cerrar asistencia.

Compilar antes de `test:ui`, que usa el `dist` existente. Requiere Chrome instalado (`CHROME_BINARY` permite elegirlo), PHP de `PHP_BINARY` o XAMPP, MariaDB y permiso para crear bases ficticias. `test:pdf` requiere Python/PyMuPDF. Los servidores temporales se cierran; las bases se conservan y no se usan para Apache.

## PDF y evidencias locales

| Archivo en `output/pdf/` | Estudiantes | Páginas | Hojas vacías |
| --- | ---: | ---: | ---: |
| `estudiantes-corto.pdf` | 1 | 1 | 0 |
| `nomina-corta.pdf` | 1 | 1 | 0 |
| `asistencia-corta.pdf` | 1 | 1 | 0 |
| `estudiantes-largo.pdf` | 80 | 5 | 0 |
| `nomina-larga.pdf` | 80 | 5 | 0 |
| `asistencia-larga.pdf` | 80 | 5 | 0 |

Los scripts comprueban el conjunto exacto de códigos y que cada nombre y código permanezcan en la misma página. En asistencia verifican los días 1–31 en cada cabecera y la leyenda. Todas las páginas se renderizan a PNG. Resultado: `output/qa/pdfs.json`; recorrido UI: `output/qa/resultado.json`. Capturas y CSV: `output/qa/`. Son artefactos locales ignorados por Git.

## Migración y Apache

Respaldo previo con `mysqldump --single-transaction`: `output/backups/antes-etapa3.sql`. Se ejecutó dos veces, correctamente:

```powershell
& 'C:\xampp\php\php.exe' database/migrate.php
```

La ampliación crea tablas/relaciones, conserva textos y copia los días no lectivos al catálogo; no borra datos escolares. Usuarios ficticios mediante `INSERT IGNORE`, con hash de contraseña.

Se validó `httpd.exe -t`, se iniciaron Apache/MariaDB de XAMPP y se copiaron `dist`, `api/*.php` y `public/.htaccess` a `C:\xampp\htdocs\ie-22627`, sin tests ni scripts de base. Inicio y recursos de catálogos, ambientes, turnos, vínculos, fechas, horario y sesión devolvieron HTTP 200. No se cargaron fixtures escolares en la base de trabajo.

## Límites comprobados

- Móvil emulado en Chrome a 390px; sin teléfono físico, Firefox o Safari.
- PDF creados con los estilos reales de Chromium y abiertos/renderizados con PyMuPDF; sin impresora física. El botón sigue usando el diálogo del navegador.
- Todos los módulos y ambas API requieren sesión; las escrituras requieren CSRF. La matriz específica por rol sigue limitada a nóminas/bandeja. Sin gestión/recuperación de cuentas.
- Los turnos de texto no se convierten a horas inventadas: para crear horarios hay que vincular un turno del catálogo. Las aulas de texto se conservan.
- Sin reapertura de meses cerrados. Las fechas que afectan registros/cierres devuelven un conflicto claro.
- Sin envío externo, firma digital ni servicios oficiales. Los módulos excluidos no se desarrollaron.

## Corrección posterior: ingreso obligatorio y diseño solicitado

Se comprobó que abrir Inicio, Estudiantes, Administración, matrícula, reportes, asistencia o una ruta desconocida sin sesión termina en el login. No se muestra Layout ni se solicitan datos de módulos. Login inválido no concede acceso; login válido permite continuar en la ruta solicitada. Cerrar sesión retira el sistema de todas las pestañas; Atrás y recargar no lo recuperan. Una respuesta 401 por sesión vencida elimina los datos de pantalla y redirige al ingreso. Las pruebas HTTP verifican todas las lecturas/escrituras de recursos y la API administrativa, cookies anteriores, cuenta desactivada y vencimiento de 30 minutos.

El login fue adaptado a la imagen de referencia con panel verde institucional y formulario blanco, iconos de correo/contraseña y botón Ingresar. Se revisaron capturas de escritorio y móvil (`output/qa/ingreso-desktop.png`, `output/qa/ingreso-movil.png`). Las cuentas previas siguen funcionando y no se imprimen sus contraseñas en la pantalla pública.
