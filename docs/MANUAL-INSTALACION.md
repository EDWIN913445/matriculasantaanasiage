# Manual de instalación — Sistema de matrícula de la I.E. Santa Ana (Chincha Alta)

Para el detalle de seguridad del servidor, ver también [PUESTA-EN-SERVICIO.md](PUESTA-EN-SERVICIO.md).

## 1. Requisitos

| Componente | Versión probada |
| --- | --- |
| Apache con PHP (mod_php o FastCGI) | Prueba de carga previa: Apache 2.4.58 y PHP 8.1.25. El código requiere PHP 8.1 o posterior. Habilitar `pdo_mysql`, `mbstring` y `curl` para las pruebas HTTP. |
| MariaDB / MySQL | MariaDB 10.4 (XAMPP). `database/schema_mysql9.sql` es la variante para MySQL 9. |
| Node.js (solo para compilar y probar) | Vite exige `^20.19.0 || >=22.12.0`. La compilación de la entrega consolidada pasó con Node 24.19.0. |
| Navegador | Chrome, Edge o Firefox actuales; también en móvil. |

## 2. Base de datos

1. Crear una base y dos cuentas: una operativa (SELECT, INSERT, UPDATE, DELETE) y otra de migración (con permisos para crear y modificar tablas). Hay un ejemplo SQL en PUESTA-EN-SERVICIO.md.
2. En una consola de mantenimiento, definir las variables:

```powershell
$env:IE22627_ENV='production'
$env:IE22627_DB_HOST='127.0.0.1'
$env:IE22627_DB_PORT='3306'
$env:IE22627_DB_NAME='ie22627_operativa'
$env:IE22627_DB_USER='ie22627_migration'
$env:IE22627_DB_PASSWORD='<secreto de mantenimiento>'
```

3. Ejecutar la migración. Es aditiva y repetible, y no carga datos de ejemplo:

```powershell
& 'C:\xampp\php\php.exe' database/migrate.php
```

4. Crear el primer administrador. La contraseña se pide sin mostrarla y no se pasa como argumento (procedimiento completo en PUESTA-EN-SERVICIO.md, paso 3). **No existe ninguna contraseña predeterminada.**

## 3. Compilar y publicar

```powershell
npm ci
npm run build
```

Copiar a una carpeta de versión nueva, fuera del repositorio:

- el contenido de `dist/`;
- la carpeta `api/` completa;
- `public/.htaccess`.

No copiar `database/`, `tests/`, `output/` ni fuentes de desarrollo.

Publicar esa carpeta como `/ie-22627/`, la ruta base fija de la aplicación. Configurar las variables `IE22627_*` con la cuenta **operativa** en el entorno del servicio o con `SetEnv` en una configuración protegida de Apache. Detalle en PUESTA-EN-SERVICIO.md → «HTTPS y sesiones».

En `production` el sistema exige HTTPS, usuario distinto de root y contraseña de base de datos.

## 4. Configuración inicial (Administración)

1. **Institución**: nombre, código modular y datos de contacto reales.
2. **Años escolares**: fechas, días laborables, minutos pedagógicos y franjas. Solo un año activo a la vez.
3. **Grados y secciones**: aforo, cursos con código único y estado Activo/Inactivo; turno y ambiente.
4. **Personal**: docentes y su estado. **Horario**: programar bloques vinculados a cursos.
5. **Matrícula en línea** (`/administracion/matricula-en-linea`): importe, cuenta, QR (PNG/JPEG/WEBP, hasta 500 KB; el botón «Usar el QR de Yape institucional» carga el QR incluido), instrucciones e inicio de clases. **Configurar solo con valores autorizados por la dirección y validados normativamente.** Sin esta configuración no se registran pagos.
6. **Seguridad**: crear cuentas de secretaría, docente, consulta, emisor y receptor con sus ámbitos (año y sección); asignar a Secretaría el permiso de confirmar pagos si corresponde; crear cuentas de estudiante vinculadas a su ficha.

## 5. Respaldos

```powershell
$env:IE22627_BACKUP_DIR='D:\respaldos\ie22627'
& 'C:\xampp\php\php.exe' database/backup-check.php
```

El script hace un respaldo con `mysqldump`, lo restaura en una base **nueva** `ie22627_restore_*` y compara todas las filas. El resultado queda en `last-check.json`.

Programar el respaldo diario con el Programador de tareas de Windows, copiar los archivos cifrados fuera del servidor y definir la retención. Las bases `ie22627_restore_*` de comprobación pueden eliminarse manualmente después de revisarlas.

## 6. Pruebas (entorno de desarrollo)

Las pruebas crean bases nuevas, nunca modifican una existente y necesitan un MariaDB de pruebas:

```powershell
$env:IE22627_DB_HOST='127.0.0.1'; $env:IE22627_DB_PORT='3307'
npm test
```

| Comando | Qué prueba |
| --- | --- |
| `npm test` | Unitarias, integración, instalación, regresiones de auditoría y actualización. En Windows, definir `PHP_BINARY` si el PHP de XAMPP es inferior a 8.1. |
| `npm run test:ui` | Interfaz en el navegador. Requiere `npm run build`; con Edge, usar `$env:CHROME_BINARY`. |
| `npm run test:load -- 300 20 600` | Carga: segundos, usuarios y estudiantes ficticios. Usa Apache de XAMPP. |
| `npm run test:pdf` | Reapertura de PDF y XLSX. Requiere Python. |

## 7. Actualizar una instalación existente

Seguir PUESTA-EN-SERVICIO.md → «Actualizar XAMPP y su base de trabajo»:

1. Respaldar y comprobar la restauración.
2. Ejecutar la migración aditiva.
3. Publicar la carpeta nueva y verificar el ingreso, los permisos y las exportaciones.

Las migraciones de las fases 3 a 6 añaden tablas y columnas (`payments`, `payment_settings`, `payment_events`, `student_accounts`, `course_registrations`, `schedule_blocks.course_id`, `courses.code` y `courses.status`) sin borrar datos. Las correcciones del 2026-12-05 añaden en `payments` la referencia única, los datos del pagador declarado y de la verificación, y las tablas `payment_notifications` y `course_registration_history`; además, regularizan las inscripciones y los turnos que quedaron en una sección anterior.

## 8. Confirmación automática de pagos (opcional)

Queda desactivada mientras no exista contrato con un proveedor de pagos. Para activarla, con HTTPS:

```powershell
$env:IE22627_PAYMENT_WEBHOOK_SECRET='<secreto compartido de al menos 32 caracteres>'
$env:IE22627_PAYMENT_PROVIDER='<nombre del proveedor>'
```

El proveedor (o su adaptador) envía `POST /ie-22627/api/payment_webhook.php` con las cabeceras `X-Webhook-Timestamp` (Unix) y `X-Webhook-Signature` (HMAC-SHA256 hexadecimal de `timestamp.cuerpo`). Sin el secreto, el receptor responde 503.
