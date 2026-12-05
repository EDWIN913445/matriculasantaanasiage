# Fase 1 — Institución, nivel y datos de ejemplo

Alcance: nombre visible, datos de ejemplo, paso de primaria a secundaria y línea base de pruebas.

## Línea base (antes de los cambios)
- `npm run lint`, `npm run build`: correctos.
- `npm test`: fallaba al sembrar datos. Corregido (ver "Correcciones").

## Cambios
- Nombre visible: "I.E. Santa Ana, Chincha Alta" en login, barra superior, pantallas, encabezados de reportes y documentos internos.
- Datos de ejemplo: código modular, dirección y teléfono marcados como "Por confirmar" / "POR-CONFIRMAR". No se inventan datos reales.
- Distrito de ejemplo: Chincha Alta (antes Vista Alegre).
- Grados: 1.º a 5.º de secundaria (`g-1`..`g-5`, `v-1`..`v-5`). Los identificadores internos no cambian.
- Áreas: lista única CNEB de secundaria en `src/data/areas.ts`, usada en docentes y cursos asociados.
- Login y barra: el escudo oficial de la I.E.P. 22627 ya no se muestra; se usa un marcador "SA" hasta cargar el escudo real.
- Fixtures de pruebas y contraseñas de prueba renombradas (`...SantaAna!`).

## Correcciones
- `api/data.php`: los años escolares se cargan en orden cronológico. Antes, el año 2026 (Activo) se insertaba antes que el 2025 (Cerrado) y la validación lo rechazaba.
- `tests/integration.php`: el caso "año cerrado" esperaba 409; el guard de seguridad responde 403 antes de la validación de dominio. Ambos rechazan la operación; se actualizó la expectativa.

## Pendiente de la fase
- Horas por curso de secundaria son valores de ejemplo (RN11): validar con la institución.
- La Dirección debe proporcionar el código modular, la dirección, el teléfono, el correo y el escudo oficial.

## Estado en la entrega consolidada

- Se conservan los identificadores técnicos `IE22627_*`, `ie_22627` y las claves de almacenamiento por compatibilidad. Las descargas usan el prefijo `santa-ana-`.
- Se retiró `database/crear_todos_los_roles.php`. El primer administrador se crea con `database/create-admin.php`, que recibe por entrada estándar una contraseña elegida durante la instalación.
