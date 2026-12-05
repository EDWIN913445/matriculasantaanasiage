# Cambios de la Fase 8 — Informe de pruebas

Fecha de ejecución: 2026-12-04. Todas las pruebas usan **bases MariaDB exclusivas y nuevas** (`ie22627_test_*`, `ie22627_ui_*`, `ie22627_install_*`, `ie22627_test_carga_*`, `ie22627_restore_*`) en una instancia aislada (`127.0.0.1:3307`). No se tocó ninguna base de trabajo. Todos los datos son ficticios.

## Resumen

| Tipo | Comando | Resultado | Evidencia |
| --- | --- | --- | --- |
| Unitarias (sin navegador ni base) | `npm run test:unit` (incluido en `npm test`) | 148 correctas (19 + 60 + 69) | `../evidencia/final-npm-test.txt` |
| Integración (HTTP + MariaDB) | `npm test` → `tests/integration.php` | 174 correctas | `final-npm-test.txt` |
| Instalación | `npm test` → `tests/installation.php` | 7 correctas (instalación vacía, primer administrador por stdin, cuenta MariaDB restringida, cookies de producción) | `final-npm-test.txt` |
| Aceptación e interfaz (Edge, escritorio y móvil) | `npm run test:ui` | 41 de 41 grupos | `final-ui.txt` |
| Regresión | Las suites anteriores completas, después de cada cambio | Sin regresiones | `fase2-*`, `fase3a6-*`, `fase7-*`, `final-*` |
| Seguridad | Incluida en integración (`access-regressions.php`, `operational.php`, `online-enrollment.php`) | Sesión obligatoria, CSRF, permisos, ámbitos, revocación, límite de intentos, portal sin acceso ajeno | `final-npm-test.txt` |
| Calidad estática | `npm run lint`, `npx tsc -b`, `npm run build` | Código de salida 0 | `final-lint.txt`, `final-tsc.txt`, `final-build.txt` |
| Carga (20 usuarios) | `npm run test:load -- 300 20 600` | **Cumple**: 0 errores, p95 = 867 ms, 100 % < 3 s | `fase8-carga.txt`, `fase8-carga-resultado.json` |
| Respaldo y restauración | `php database/backup-check.php` | **Cumple**: 50 tablas y 30 561 filas idénticas | `fase8-respaldo.txt` |

## Resultados posteriores a las correcciones

Los registros `correcciones-*` en `evidencia/` corresponden a la verificación posterior del 5 de diciembre. `npm test` registró 426 comprobaciones (148 unitarias, 174 de integración, 7 de instalación, 71 de regresión y 26 de actualización). Son 267 más que las 159 registradas en la línea base. El encargo mencionaba 160. La interfaz registró 41 grupos y 20 comprobaciones adicionales de pagos y portal. La reapertura de PDF y XLSX pasó en esta verificación.

La repetición de carga con 20 usuarios y 600 estudiantes ficticios iniciales duró 302 s. Registró 4 354 solicitudes, cero errores, p95 de 232 ms y el 100 % de respuestas en menos de 3 s. El respaldo restaurado coincidió en 52 tablas y 31 190 filas. Las cifras de la tabla y los apartados siguientes corresponden a la corrida histórica del 4 de diciembre.

## Prueba de carga (RNF02)

- **Herramienta**: `tests/load.mjs` (nuevo). Crea una base aislada con `tests/load-fixture.php` y levanta **Apache 2.4.58 + mod_php de XAMPP** en un puerto local propio, con su configuración en `output/carga/httpd-carga.conf`. Luego ejecuta usuarios virtuales con sesión, cookie y CSRF reales.
- **Equipo**: AMD Ryzen 7 5700U (8 núcleos, 16 hilos), 13,8 GB de RAM, Windows 11 Pro; PHP 8.1.25 ZTS, **opcache desactivado** (configuración de XAMPP por defecto); MariaDB 10.4 de XAMPP. El servidor, la base y el generador de carga corren en el **mismo equipo**.
- **Red**: interfaz local (127.0.0.1). No incluye la latencia de la red de la institución.
- **Volumen inicial** (ficticio): 600 estudiantes, 540 matrículas con pago, 21 060 registros de asistencia (marzo y abril, 5 secciones), 26 cuentas. **Final**: 999 estudiantes, 939 matrículas y pagos, porque la prueba registra estudiantes y matrículas.
- **Escenario**: 20 usuarios simultáneos (2 de Administración, 4 docentes, 14 de Secretaría), con llegada escalonada en 2 s y tiempo de lectura de 1 a 3 s entre acciones. Acciones:
  - panel;
  - listados y búsqueda de estudiantes, matrículas y pagos;
  - datos de Administración;
  - **alta de estudiante + matrícula**;
  - PDF de matrículas;
  - hoja de asistencia y **guardado de asistencia**;
  - cuentas, bitácora, reporte horario y vacantes.
- **Duración**: 302,7 s. **Solicitudes**: 3 852 (12,7 por segundo). **Errores**: 0.
- **Tiempos globales**: p50 85 ms, p95 867 ms, p99 1 241 ms, máximo 2 035 ms; **100 % por debajo de 3 s** (meta: 95 %).
- Las operaciones más lentas, todas por debajo de 3 s:

  | Operación | p95 | Máximo |
  | --- | --- | --- |
  | Guardar asistencia | 1 315 ms | 2 035 ms |
  | Ingreso (`password_hash`) | 1 500 ms | 1 554 ms |
  | PDF de matrículas | 1 259 ms | 1 328 ms |
  | Alta de estudiante | 847 ms | 1 719 ms |
  | Alta de matrícula | 708 ms | 1 349 ms |

- **Defecto encontrado y corregido**: con 20 ingresos simultáneos desde la misma IP, el control de intentos producía interbloqueos (409). Se corrigió en `api/session.php` (ver Fase 7). La corrida final se hizo con la corrección.

## Respaldo y restauración (RNF03)

`database/backup-check.php` se ejecutó sobre la base de la prueba de carga:

- `mysqldump` con `--single-transaction`; SQL de 4,27 MB con SHA-256 registrado;
- restauración en una base **nueva** (`ie22627_restore_…`);
- comparación de todas las filas de las **50 tablas** (30 561 filas): idénticas. Duración: 5,9 s.

Mejoras hechas al script:

- la variable `IE22627_BACKUP_DIR` permite guardar los respaldos **fuera del proyecto** (recomendado);
- el mensaje de error ahora muestra la causa que devuelve `mysqldump`;
- se corrigieron caracteres mal codificados en sus mensajes.

## Lo que requiere usuarios reales o mediciones prolongadas

1. **Usabilidad (RNF06)**: sesiones con secretarias, docentes y estudiantes representativos, registrando éxito, errores y tiempo por tarea.
2. **Disponibilidad del 99 % (RNF03)**: medir en el servidor real durante el horario administrativo acordado.
3. **Copias diarias**: programar la tarea, la copia cifrada fuera del servidor, la retención y las alertas.
4. **Carga en el entorno real**: repetir `npm run test:load` contra el servidor y la red de la institución, con opcache activado y HTTPS.
5. **HTTPS extremo a extremo**: certificado, redirección y cookies `Secure` en el dominio real.
6. **Pagos reales**: importe, QR y cuenta institucional; validación normativa y autorización de la dirección antes de habilitar cobros (Fase 3). Hoy no hay valores configurados.
7. **Datos institucionales**: código modular, dirección, teléfono, cupos y calendario de la I.E. Santa Ana; en los datos de prueba figuran como «Por confirmar».

## Archivos nuevos o modificados

`tests/load.mjs`, `tests/load-fixture.php`, `package.json` (`test:load`), `database/backup-check.php`, `api/session.php`, `tests/online-enrollment.php`.
