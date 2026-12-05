Trabaja sobre esta versión del sistema de matrícula de la I.E. Santa Ana, Chincha Alta, para seguir perfeccionándolo **sin perder datos ni romper lo que ya funciona**.

## Contexto

- **Stack:** React + TypeScript (Vite), PHP ≥ 8.1 y MariaDB.
- **Ruta base fija:** `/ie-22627/`. Conserva los identificadores técnicos `IE22627`, `ie_22627` e `ie22627:*`.
- **Arquitectura hexagonal parcial:**
  - Capas: `api/Domain` (reglas), `api/Application/UseCases` y `Ports`, `api/Infrastructure/Mysql` e `InMemory`, y `api/Http` (controladores).
  - El ensamblaje está en `api/Composicion.php`.
  - Todavía usan SQL directo: `students.php`, `administration.php`, `planning.php`, `security.php`, `data.php` y los reportes.
- **Base de datos:** `database/schema.sql` (idéntico a `ie_22627.sql`) y `database/schema_mysql9.sql`. Las migraciones son aditivas e idempotentes y se aplican con `database/migrate.php`.
- **Antes de empezar, lee:**
  - `README.md` y `CONTINUAR.md`
  - `docs/CAMBIOS-CORRECCIONES-2026-12-05.md`
  - `docs/DECISIONES-Y-PENDIENTES.md`
  - `docs/MANUAL-INSTALACION.md`
  - `docs/LRPD_Arquitectura_Santa_Ana-Corregido.docx`
- **Pagos:**
  - El QR de Yape institucional es estático, está en `src/assets/pagos/qr-yape-institucional.jpg` y no tiene API.
  - Flujo vigente: la familia o Secretaría declara la operación y quién pagó; el personal autorizado verifica el nombre y el importe y confirma.
  - Hay un receptor firmado, `api/payment_webhook.php`, **desactivado** hasta que exista un proveedor y la variable `IE22627_PAYMENT_WEBHOOK_SECRET`.
  - El importe oficial 2026 **no está definido**. No lo inventes.

## Reglas de trabajo

1. **Estado inicial:** antes de cambiar nada, ejecuta `npm test`, `npm run lint`, `npx tsc -b`, `npm run build` y `npm run test:ui` contra un MariaDB **aislado**.
   - Por ejemplo: `IE22627_DB_HOST=127.0.0.1` e `IE22627_DB_PORT=3307`, con `mysqld --defaults-file` y un directorio de datos temporal.
   - No uses la base de trabajo. El MariaDB de XAMPP en el puerto 3306 puede tener tablas del sistema dañadas.
   - Anota el estado inicial. No avances con pruebas fallidas sin explicar la causa.
2. **Datos:** usa solo datos ficticios. No incluyas credenciales, datos reales, volcados ni logs en el código, las pruebas o la entrega.
3. **Cambios de esquema:** aditivos e idempotentes, en `schema.sql`, `ie_22627.sql` y `schema_mysql9.sql`. Verifica que el esquema se aplica dos veces sin error y amplía `tests/audit-upgrade.php` cuando migres datos existentes.
4. **Reglas de negocio:** van en `Domain` y se usan desde un caso de uso con puertos. Añade una prueba unitaria con adaptadores en memoria y una de integración. Los errores llegan al usuario con mensajes claros en español.
5. **Interfaz:** cada flujo visible necesita una prueba de interfaz a 1440 y 390 px (`tests/browser.mjs` o `tests/browser-online.mjs`) y una captura revisada. Prueba el flujo exactamente como lo haría el usuario: sin pasos previos que oculten errores, como subir un archivo antes de usar un botón.
6. **Permisos:** respeta los roles, los ámbitos por año y sección, CSRF y la titularidad de los recursos. Las rutas nuevas también se prueban con un perfil sin permiso.
7. **Documentación:** mantén consistentes con el código el LRPD, la matriz de trazabilidad, los manuales y `DECISIONES-Y-PENDIENTES.md`. Si no puedes regenerar el PDF del LRPD, indícalo.

## Tareas, por prioridad

1. **Deuda de verificación:** vuelve a ejecutar `npm test` y `tests/browser.mjs` completos. Los últimos cambios de la configuración de pagos y del CSS del QR solo se verificaron con `browser-online.mjs`.
2. **CSS:** revisa `src/school.css` para eliminar reglas duplicadas que se anulan entre sí. Una regla `.qr-payment` posterior anulaba la versión móvil. Comprueba todas las pantallas a 390 px.
3. **Migración hexagonal:** continúa con `students.php` (listado, alta y edición de fichas) y luego con `planning.php` y `administration.php`, empezando por `saveYearPlan`, `saveSectionCatalogs` y sus validaciones. No cambies el contrato HTTP ni el comportamiento: las pruebas existentes deben seguir pasando sin modificarse.
4. **Pagos:**
   - **Conciliación asistida:** importar un reporte de movimientos (CSV o Excel) exportado por la cuenta del colegio. El sistema sugiere coincidencias por código de operación e importe, pero **la confirmación sigue siendo humana**. Diseña primero el formato con datos ficticios.
   - **Lista de pendientes antiguos y aviso:** pagos pendientes con más de N días.
   - **Adaptador del proveedor:** dejarlo preparado como interfaz (puerto) para cuando el colegio contrate uno (Culqi, Izipay, Niubiz, Mercado Pago o BBVA Cobro QR), sin credenciales.
5. **Ambiente por año:** si la Dirección lo decide, versiona `section_rooms` por año escolar con migración y pruebas de cruces.
6. **Accesibilidad y usabilidad:** etiquetas, foco en los diálogos, contraste y navegación con teclado. Prepara un guion para la prueba de usabilidad (RNF06) con tareas, métricas y criterios.
7. **Operación:**
   - Un script que liste y elimine bases `ie22627_test_*`, `ie22627_ui_*` e `ie22627_install_*` antiguas, pidiendo confirmación.
   - Revisar la guía de respaldo diario.

## Entrega

- Un informe en español con:
  - qué cambió y por qué, con archivo y línea;
  - resultados de cada comando, con conteos y códigos de salida;
  - qué quedó pendiente;
  - qué requiere aprobación o configuración del colegio: importe oficial, titularidad del QR, proveedor de pagos, datos institucionales.
- Evidencia en `evidencia/` y la actualización de `CONTINUAR.md`.
- Un ZIP limpio con una sola carpeta raíz que incluya el código, `dist/`, el esquema SQL, la documentación y la evidencia. Excluye `node_modules/`, `output/`, logs, `.env` y volcados.
