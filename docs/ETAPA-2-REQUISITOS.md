# PROMPT PARA CODEX — ETAPA 2 DE IE 22627

Trabaja directamente y de forma autónoma en la carpeta abierta `E:\IE-22627`.

Tu tarea es continuar el sistema escolar **IE 22627** desde el estado actual e implementar una segunda etapa funcional centrada en **Estudiantes, Matrícula, Nómina, Traslados, Cambio de sección y Asistencia mensual**. La grabación de SIAGIE revisada sirve únicamente como referencia de flujos, densidad de información y comportamiento. No copies logotipos, escudos, textos institucionales que sugieran oficialidad, nombres reales, DNI reales ni datos personales visibles en la referencia.

## 1. Inspección obligatoria antes de modificar

Antes de escribir código:

1. Revisa `git status`, `git log`, `README.md`, `package.json`, `src/App.tsx`, `src/types.ts`, `src/context/DemoContext.tsx`, `src/services/demoRepository.ts`, `api/config.php`, `api/data.php` y `database/schema.sql`.
2. Ejecuta la línea base:
   - `npm run lint`
   - `npm run build`
   - Usa `C:\xampp\php\php.exe -l` para validar los archivos PHP si `php` no está en PATH.
3. Conserva todo lo que ya funciona. No reinicialices el proyecto, no cambies React/Vite/TypeScript/PHP/MariaDB por otra tecnología y no rehagas el diseño completo.
4. No borres la base de datos ni ejecutes operaciones destructivas. Toda ampliación del esquema debe ser compatible con una instalación existente.
5. Si encuentras cambios del usuario sin confirmar, consérvalos y trabaja alrededor de ellos.

## 2. Estado actual verificado

El proyecto ya tiene:

- React, Vite, TypeScript, React Router y Lucide.
- Diseño responsive propio de IE 22627 con navegación lateral, cabecera, tablas, formularios y modales.
- API PHP con PDO y MariaDB/MySQL para XAMPP.
- CRUD y persistencia para institución, años escolares, fases, periodos de evaluación, grados, secciones, cursos, vacantes, personal y asignaciones.
- Datos ficticios de demostración y restauración de datos.
- `npm run lint` y `npm run build` funcionando correctamente.
- PHP válido sintácticamente en `api/config.php` y `api/data.php`.

Actualmente `Estudiantes`, `Matrícula`, `Asistencia`, `Evaluación`, `Materiales` y `Mi Certificado` solo abren `PlaceholderPage`. Tampoco existen todavía tipos, tablas ni API para estudiantes, apoderados, matrículas, traslados, cambios de sección, nóminas o asistencia.

La API actual guarda el objeto completo mediante `PUT` y reemplaza todas las colecciones. No uses ese mecanismo para los nuevos módulos porque puede sobrescribir datos concurrentes. Conserva compatibilidad con la administración existente, pero crea operaciones de API específicas para los nuevos recursos.

## 3. Alcance exacto de esta etapa

Implementa completamente los siguientes módulos y flujos. Los botones deben ejecutar acciones reales y persistentes; no dejes maquetas, enlaces rotos ni botones decorativos.

### A. Estudiantes

Crea `/estudiantes` con:

- Listado paginado con búsqueda por nombres, apellidos, DNI, otro documento o código del estudiante.
- Filtros por estado, grado, sección y condición de matrícula.
- Alta, consulta y edición de estudiantes.
- Identificación inicial mediante una de estas opciones:
  - DNI.
  - Documento distinto del DNI.
  - Código de estudiante.
- Validación de documento único cuando corresponda.
- Formulario organizado en pestañas inspiradas en el flujo observado: Identificación, Datos personales, Domicilio, Discapacidad, Datos laborales, Información complementaria y Representante legal.
- Guardado parcial seguro entre pestañas o un único guardado transaccional al final; el usuario no debe perder lo ingresado al navegar.
- Relación con uno o más apoderados/representantes, indicando parentesco y representante principal.
- Estados como Activo, Retirado, Trasladado y Fallecido, centralizados en tipos o constantes.
- Solo datos ficticios en los seeders.

### B. Panel de Matrícula

Reemplaza el placeholder `/matricula` por un panel con accesos reales a:

- Matrícula individual.
- Matrícula por continuidad.
- Gestión de traslados.
- Reporte de estudiantes por sección.
- Generación de nómina de matrícula.
- Cambio de sección por estudiante.

Usa rutas claras, por ejemplo:

- `/matricula/individual`
- `/matricula/continuidad`
- `/matricula/traslados`
- `/matricula/reportes/estudiantes-seccion`
- `/matricula/nomina`
- `/matricula/cambio-seccion`

### C. Matrícula individual

Implementa un flujo por pasos:

1. Identificar estudiante por DNI, otro documento o código.
2. Seleccionar año escolar, grado, sección, fase, fecha y tipo de matrícula.
3. Registrar observaciones o exoneraciones si corresponde.
4. Confirmar matrícula y actualizar/seleccionar representante legal.

Reglas obligatorias:

- No permitir dos matrículas activas del mismo estudiante en el mismo año escolar.
- No permitir matrícula en año, grado o sección inactivos/cerrados.
- Verificar capacidad y vacantes en el servidor, dentro de una transacción.
- Mostrar claramente las vacantes antes de confirmar.
- Generar un número o código interno de matrícula.
- Registrar historial de cambios de estado.

### D. Matrícula por continuidad

Implementa:

- Selección de año de origen y año de destino.
- Selección de grado y sección de destino.
- Tabla paginada de estudiantes elegibles con selección individual y selección múltiple.
- Indicadores de estudiantes ya matriculados, retirados o no elegibles.
- Confirmación antes de procesar.
- Matrícula masiva transaccional con resultado por estudiante; un error individual debe quedar explicado y no debe producir registros duplicados.

### E. Gestión de traslados

Implementa listado, filtros, alta y consulta de traslados.

El formulario debe permitir:

- Buscar una institución de origen o destino ficticia por código modular o nombre.
- Filtrar la búsqueda por departamento y mostrar resultados paginados.
- Seleccionar la institución encontrada.
- Registrar tipo de traslado, estudiante, fecha, resolución, observación y documentos presentados.
- Incluir como opciones de documentos: DNI, ficha única de matrícula, certificado de estudios y otro.
- Conservar historial y estado del traslado.

Crea un pequeño catálogo local de instituciones ficticias para la búsqueda. No consultes servicios reales del MINEDU.

### F. Reporte de estudiantes por sección

Implementa filtros por año escolar, grado, sección y estado de matrícula. Muestra una tabla con datos necesarios y no sensibles. Añade:

- Conteo de estudiantes.
- Estado vacío y carga.
- Vista imprimible.
- Exportación funcional a CSV.
- Generación real de PDF o una vista de impresión correctamente preparada para “Guardar como PDF”. No muestres un botón PDF que no haga nada.

### G. Generación de nómina de matrícula

Implementa:

- Selección de año, grado, sección y tipo de nómina.
- Datos de aprobación: responsable, resolución institucional y fecha.
- Validación previa de que la sección tenga matrículas activas.
- Generación de una nómina persistida con número, fecha, estado y detalle de estudiantes.
- Vista previa imprimible/PDF.
- Historial de nóminas generadas para evitar duplicados silenciosos.
- Si se regenera una nómina, solicita confirmación y registra una nueva versión o historial.

### H. Cambio de sección por estudiante

Implementa:

- Listado de cambios y botón Agregar.
- Búsqueda de un estudiante con matrícula activa por apellidos/nombres, documento o código.
- Visualización de grado y sección actuales.
- Selección de una sección de destino compatible con el mismo año y grado.
- Verificación de vacantes en el servidor.
- Campos de resolución, fecha de cambio y observación.
- Transacción que actualice la matrícula y guarde el historial con sección anterior y nueva.
- Impedir cambios a la misma sección, a secciones cerradas o sin capacidad.

### I. Asistencia mensual

Reemplaza `/asistencia` por una pantalla funcional similar al flujo observado, manteniendo la identidad visual propia del proyecto.

Debe incluir:

- Selección de año escolar, grado, sección y mes.
- Estados visuales del mes: sin datos, registro parcial, pendiente de cierre y cerrado.
- Tabla con estudiantes matriculados activos y columnas por día del mes.
- Fines de semana y días no lectivos diferenciados y bloqueados cuando corresponda.
- Registro por estudiante y día mediante estados centralizados:
  - Asistió.
  - Faltó.
  - Tardanza.
  - Falta justificada.
  - Tardanza justificada.
  - Día no académico.
  - Sin matrícula.
  - Trasladado.
  - Retirado.
  - Fallecido.
- Leyenda clara de colores/códigos.
- Acción “Completar asistencias hasta el día” sin sobrescribir estados ya registrados o especiales.
- Limpiar, guardar, cancelar, cerrar mes y generar reporte/PDF.
- Un mes cerrado debe quedar en solo lectura; reabrirlo no forma parte de esta etapa.
- Guardado eficiente por cambios, sin reenviar todo el estado global.

## 4. Modelo de datos y base de datos

Amplía `database/schema.sql` de forma idempotente y sin `DROP DATABASE`, `TRUNCATE` ni borrado de tablas existentes. Añade, como mínimo, tablas normalizadas equivalentes a:

- `students`
- `student_addresses` o campos de domicilio bien estructurados
- `guardians`
- `student_guardians`
- `enrollments`
- `enrollment_status_history`
- `external_institutions`
- `transfers`
- `transfer_documents`
- `section_changes`
- `payrolls`
- `payroll_students`
- `attendance_months`
- `attendance_records`

Usa claves foráneas hacia años, grados y secciones. Agrega índices y restricciones únicas para documento/código, matrícula anual, asistencia por estudiante y fecha, y nóminas. Los nombres exactos pueden variar si una alternativa mejora la integridad.

No almacenes grados o secciones solo como texto cuando ya existen IDs relacionales. Mantén `created_at` y `updated_at` en los nuevos recursos y usa transacciones para matrícula, continuidad, cambio de sección, cierre de asistencia y generación de nómina.

Actualiza los datos iniciales con un conjunto pequeño de estudiantes, representantes, matrículas, instituciones externas y asistencias completamente ficticios.

## 5. API PHP

Conserva PDO, consultas preparadas y respuestas JSON. Crea endpoints o un enrutamiento por recurso/acción que permita operaciones específicas. No uses el `PUT` global de `DemoData` para los módulos nuevos.

Requisitos:

- Validación completa del lado del servidor.
- Códigos HTTP correctos: 200/201, 400, 404, 409 y 422 según corresponda.
- Transacciones y rollback ante errores.
- Paginación, filtros y búsqueda desde el servidor cuando la lista lo requiera.
- Errores útiles en español sin exponer consultas, rutas internas ni trazas.
- No confiar en IDs, capacidad, vacantes ni estados enviados por el navegador.
- No integrar RENIEC, MINEDU, SIAGIE ni APIs externas.
- Mantener compatibilidad con la API actual de Administración IE.

La autenticación, roles reales y auditoría completa siguen siendo deuda de una etapa posterior. No simules seguridad con controles puramente visuales. Documenta esta limitación claramente en el README.

## 6. Frontend y experiencia de uso

- Reutiliza `Layout`, `PageHeader`, `Modal`, `Field`, `Loading`, `Empty`, `Confirm`, estilos y patrones existentes.
- Divide las nuevas pantallas en archivos y componentes mantenibles; no conviertas `App.tsx` ni `DemoContext.tsx` en archivos gigantes.
- Crea tipos de dominio específicos en `src/types.ts` o archivos de tipos por módulo.
- Crea servicios separados para estudiantes, matrículas, nóminas y asistencia.
- No acoples las pantallas nuevas al guardado global de `DemoData`.
- Mantén textos en español, diseño responsive y accesibilidad básica: labels, foco, teclado, estados de carga, errores y confirmaciones.
- Los contadores del panel deben calcularse desde datos reales, no permanecer como números fijos.
- Mantén visible el aviso de sistema demostrativo y evita cualquier apariencia de portal oficial.
- En tablas grandes aplica paginación y evita renderizados innecesarios.

## 7. Lo que no debes desarrollar todavía

No amplíes esta etapa hacia Evaluación, Materiales, Certificados, Talleres, Costos, Mensajería o Seguridad. Conserva sus placeholders. Tampoco implementes servicios oficiales, biometría, firma digital, envío real de mensajes o autenticación externa.

## 8. Pruebas y verificación

Añade pruebas útiles para las reglas críticas, sin limitarte a comprobar que un componente renderiza. Cubre como mínimo:

- Documento o código de estudiante duplicado.
- Matrícula anual duplicada.
- Sección sin vacantes.
- Continuidad sin duplicar matrículas.
- Cambio a la misma sección o a una sección llena.
- Mes de asistencia cerrado en solo lectura.
- Cálculo correcto de días del mes y días no lectivos.

Antes de finalizar:

1. Ejecuta `npm run lint`.
2. Ejecuta `npm run build`.
3. Ejecuta las pruebas añadidas.
4. Valida todos los PHP con `C:\xampp\php\php.exe -l`.
5. Si Apache/MySQL están disponibles, importa o actualiza el esquema de forma segura y realiza pruebas HTTP reales de los endpoints principales.
6. Recorre manualmente todas las rutas nuevas en escritorio y móvil.
7. Verifica que ningún botón principal quede inactivo o sea decorativo.
8. Actualiza `README.md` con instalación, actualización de una base ya existente, rutas, flujos terminados, pruebas y pendientes reales.

## 9. Forma de entrega

Trabaja hasta dejar esta etapa ejecutable. No te limites a explicar ni a generar un plan. Al finalizar informa:

- Qué módulos y rutas implementaste.
- Qué tablas y endpoints añadiste.
- Qué reglas de negocio validaste.
- Resultados exactos de lint, build, pruebas y validación PHP.
- Qué comprobaste realmente con Apache/MySQL y qué no pudiste comprobar.
- Riesgos o pendientes concretos para la siguiente etapa.

No afirmes que algo funciona si no fue ejecutado o comprobado. No hagas `git push`. Si realizas commits locales, usa mensajes claros y separados por bloques funcionales.
