# Puesta en servicio de IE 22627

Guía del 29/11/2026 (America/Lima). La aceptación se hizo sobre bases aisladas y una ruta servida desde `E:\IE-22627`; no se modificó `C:\xampp\htdocs\ie-22627` ni su base. El cambio de esa instalación debe hacerse como una operación de mantenimiento separada.

## Plataforma

| Componente | Comprobado localmente | Preparación de producción |
| --- | --- | --- |
| PHP | 8.2.12 de XAMPP | Preparar un parche actual de PHP 8.5, con PDO MySQL, mbstring, iconv, zlib y sesiones; repetir suites. PHP 8.2 termina soporte de seguridad el 31/12/2026. [Política PHP](https://www.php.net/supported-versions.php/). |
| MariaDB | 10.4.32, instancia nueva en 3307 | Usar una rama mantenida, por ejemplo 11.4 LTS con parche actual; mantenimiento comunitario hasta el 29/05/2029. La 10.4 terminó el 18/06/2024. [Política MariaDB](https://mariadb.org/about/#maintenance-policy). |
| Node | 26.13.1, compilación/pruebas | Node 26 LTS para construir. No se necesita Node en el servidor que sirve PHP/archivos compilados. [Ramas Node](https://nodejs.org/en/about/previous-releases). |
| Apache/TLS | XAMPP antiguo conservado; aceptación con PHP local separado | Apache mantenido con TLS, certificado válido y módulos de reescritura/entorno. Su configuración real todavía debe verificarse en el servidor elegido. |

La API usa sintaxis de migración propia de MariaDB, incluida `ADD COLUMN IF NOT EXISTS`. No se certificó compatibilidad con MySQL 8 ni con las versiones de producción propuestas. Los archivos se generan localmente en PHP: no se necesita Composer ni Excel en el servidor. tFPDF y DejaVu se distribuyen con licencias y métricas; no conceder escritura a PHP sobre `api/vendor`.

## Base y credenciales

Crear una base vacía con una cuenta de mantenimiento. Sustituir los marcadores por valores de entorno, sin incorporarlos al repositorio:

```sql
CREATE DATABASE ie22627_operativa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'ie22627_app'@'127.0.0.1' IDENTIFIED BY '<secreto-aleatorio-de-operacion>';
GRANT SELECT, INSERT, UPDATE, DELETE ON ie22627_operativa.* TO 'ie22627_app'@'127.0.0.1';
CREATE USER 'ie22627_migration'@'127.0.0.1' IDENTIFIED BY '<secreto-distinto-de-mantenimiento>';
GRANT SELECT, INSERT, UPDATE, CREATE, ALTER, INDEX, REFERENCES
  ON ie22627_operativa.* TO 'ie22627_migration'@'127.0.0.1';
```

Las cuentas no reciben privilegios globales ni acceso a otras bases. La cuenta operativa no crea tablas, no administra usuarios y no ejecuta migraciones. Esos permisos de operación se probaron mediante inicio de sesión y guardado administrativo, comprobando también que `CREATE TABLE` es denegado. Las cuentas de mantenimiento y respaldo se usan fuera del proceso web.

Variables del proceso PHP/servicio (ver [.env.example](../.env.example)):

| Variable | Uso |
| --- | --- |
| `IE22627_ENV` | `production` para exigir HTTPS y credenciales explícitas. |
| `IE22627_DB_HOST`, `IE22627_DB_PORT` | Host/puerto de MariaDB, restringido a la red necesaria. |
| `IE22627_DB_NAME` | Base elegida expresamente. |
| `IE22627_DB_USER`, `IE22627_DB_PASSWORD` | Cuenta operativa y secreto. Producción rechaza root y contraseña vacía. |
| `IE22627_TIMEZONE` | `America/Lima`. |

PHP no lee automáticamente `.env`. Definir las variables en el servicio/FastCGI o mediante una configuración Apache protegida fuera del directorio público. Un `SetEnv` de Apache configura el entorno de las peticiones, no el de una consola CLI; la migración debe recibir su propio entorno. Reiniciar o recargar el servicio al cambiar variables. No usar credenciales `VITE_*`, no publicar phpinfo y mantener `display_errors=Off`, `log_errors=On` con logs fuera del directorio público.

## Instalación nueva sin ejemplos

1. Crear la base y las cuentas anteriores. Desde una consola de mantenimiento, configurar la base explícita, usuario de migración, contraseña de entorno y `IE22627_ENV=production`.
2. Ejecutar `C:\xampp\php\php.exe database/migrate.php` usando el PHP correspondiente al servidor. El script usa la base del entorno y no ejecuta `CREATE DATABASE`/`USE` del encabezado histórico del SQL. Se probó dos veces sobre una base nueva: cero instituciones, alumnos o cuentas iniciales; sin ejemplos.
3. Crear el primer administrador por stdin con una contraseña elegida de forma segura. No existe contraseña fija. El siguiente ejemplo solicita la contraseña sin mostrarla y no la pasa en argumentos del proceso:

```powershell
$taskAdminUser=Read-Host 'Usuario del primer administrador'
$taskAdminName=Read-Host 'Nombre para mostrar'
$taskAdminSecret=Read-Host 'Contraseña (14 caracteres o más, hasta 72 bytes)' -AsSecureString
$taskAdminPlain=[System.Net.NetworkCredential]::new('', $taskAdminSecret).Password
@{username=$taskAdminUser;display_name=$taskAdminName;password=$taskAdminPlain} |
  ConvertTo-Json -Compress | & 'C:\xampp\php\php.exe' database/create-admin.php
$taskAdminPlain=$null
$taskAdminSecret=$null
```

4. El script se niega a crear otro administrador inicial si ya existe uno activo. Se probó contraseña aleatoria, hash verificable, rechazo de repetición y sesión HTTP real con CSRF. Para cuentas posteriores usar Administración → Seguridad.
5. Compilar con `npm ci` y `npm run build`. Copiar solo contenido de `dist`, carpeta `api` completa y `public/.htaccess` a una carpeta de versión nueva, fuera del repositorio. No copiar `database`, `tests`, `output`, `.git`, `.env` ni fuentes de desarrollo.
6. Configurar el proceso web con `ie22627_app`, acceder por HTTPS y registrar institución/sedes, años, fases, grados/secciones y personal. Crear cuentas y pares año/sección desde Seguridad. Una cuenta sin ámbitos no recibe registros escolares.

`database/local-access.php`, `database/seed-stage2.php` y `tests/catalog-fixture.php` son fixtures restringidos por entorno/nombre de base. No ejecutarlos ni desplegarlos sobre la operación escolar. En producción, la migración desactiva las cuentas históricas de ejemplo y revoca sus sesiones sin borrar registros.

## HTTPS y sesiones

Servir la aplicación en `/ie-22627/`, que es la base de Vite y `.htaccess`. Ejemplo para adaptar con el dominio, certificados y carpeta de versión reales:

```apache
<VirtualHost *:443>
    ServerName gestion.su-dominio
    SSLEngine on
    SSLCertificateFile "C:/servidor/certificados/fullchain.pem"
    SSLCertificateKeyFile "C:/servidor/certificados/privkey.pem"
    Alias /ie-22627/ "C:/servidor/releases/ie22627-actual/"
    <Directory "C:/servidor/releases/ie22627-actual/">
        Options -Indexes
        AllowOverride FileInfo
        Require all granted
    </Directory>
    SetEnv IE22627_ENV production
    # Variables MariaDB desde configuración protegida/entorno del servicio.
</VirtualHost>
```

Redirigir HTTP al dominio HTTPS, validar `httpd.exe -t` y comprobar que HTTPS se establece realmente en PHP. La aplicación no confía en una cabecera `X-Forwarded-Proto` enviada por el cliente. Si se usa un proxy TLS, el administrador debe configurar esa frontera de confianza en el servidor y bloquear acceso directo al backend.

Las cookies usan Secure bajo HTTPS, HttpOnly, SameSite=Strict y duración de sesión del navegador. El ID se regenera al ingresar. La inactividad se limita a 30 minutos; cierre y cambios de acceso invalidan sesiones anteriores. Se probaron los parámetros de cookie y el rechazo de HTTP en `production`. Falta verificar certificado, redirección y cookies extremo a extremo en el dominio real. Referencia: [configuración segura de sesiones PHP](https://www.php.net/manual/en/session.security.ini.php).

Conceder a la cuenta de Apache/PHP escritura solo en su almacén de sesiones y logs necesarios, fuera del directorio público. Mantener el código, fuentes PDF y métricas de solo lectura. Deshabilitar listado de directorios. El acceso público debe limitarse a archivos estáticos y a `api/data.php`/`api/school.php`; no copiar herramientas CLI al sitio.

## Respaldo y restauración comprobada

`database/backup-check.php` ejecuta el cliente MariaDB con `--single-transaction --skip-lock-tables --hex-blob`, UTF-8 y `--result-file`, evitando la recodificación de redirecciones PowerShell. La contraseña pasa en el entorno del subproceso, no en argumentos. Crea un destino aleatorio nuevo `ie22627_restore_*`; nunca restaura encima del origen ni de una base existente.

Ejecutar en una ventana sin escrituras, con credenciales de mantenimiento que puedan leer el origen y crear/restaurar la base de comprobación:

```powershell
# Variables de base y credenciales configuradas en el proceso CLI.
& 'C:\xampp\php\php.exe' database/backup-check.php
```

El script compara todas las filas y columnas de cada tabla, independientemente del orden; registra cantidades y SHA-256 del SQL en `output/backups/last-check.json`. El respaldo contiene el conjunto completo de datos, incluidas cuentas con hash: protegerlo mediante permisos, cifrado y acceso restringido. No publicarlo ni adjuntarlo a Git. Para una tarea de solo respaldo, usar una cuenta separada con SELECT/SHOW VIEW/TRIGGER sobre la base; la prueba de restauración necesita permisos adicionales de mantenimiento en un entorno separado.

La aceptación comprobó las **44 tablas** de la base ficticia completa; detalle y cantidad final en [ACEPTACION-LOCAL.md](ACEPTACION-LOCAL.md). Se conservaron respaldo y destino restaurado. No se respaldó ni restauró encima de la base de trabajo del usuario. Programación, copia cifrada fuera del servidor, retención y alertas de fallo dependen de la operación elegida y no se configuraron en esta máquina.

## Actualizar XAMPP y su base de trabajo, paso separado

1. Identificar el código y la base usados por la instalación antigua. Esta revisión observó que `C:\xampp\htdocs\ie-22627\index.html` sigue enlazando `index-BEgC8AhI.js`; no corresponde a la fuente nueva.
2. Detener ediciones durante el mantenimiento. Respaldar la base y la carpeta antigua, y comprobar una restauración en otro entorno. No sobrescribir respaldos previos.
3. Preparar una carpeta de versión separada con el nuevo `dist`, `api`/`vendor` y `.htaccess`. Verificarla primero contra una copia aislada, con plataforma mantenida y las suites completas.
4. Con credenciales de mantenimiento y base de trabajo elegida explícitamente, ejecutar la migración aditiva. No ejecutar fixtures. Confirmar cantidades de registros antes y después. Los cambios de esta revisión no requieren reinicializar tablas.
5. Configurar credenciales operativas/HTTPS, cambiar el Alias/carpeta de publicación de forma controlada y comprobar login, permisos, una operación escolar autorizada y exportaciones. Mantener la versión anterior y su respaldo.
6. Si hubiera que revertir, preservar primero las escrituras posteriores al cambio. Una migración aditiva no justifica restaurar un respaldo antiguo sobre registros nuevos. Preparar una reversión con mantenimiento y reconciliación de datos.

Esta guía no ejecuta esos pasos sobre la instalación existente. La entrega termina en la fuente local y su aceptación aislada; el despliegue necesita la configuración real y una ventana de operación escolar.

## Registro de aceptación en la institución

Completar el registro con evidencia fechada después de acordar el entorno, los responsables y la ventana de medición. Registrar la versión instalada, las fechas, los resultados y el responsable de cada comprobación. Mantener los datos estudiantiles y las credenciales fuera de los anexos de evaluación.

| Requisito | Comprobación en el entorno institucional | Evidencia de cierre |
| --- | --- | --- |
| RNF01 | Entrar por el dominio definitivo y verificar el certificado, la redirección desde HTTP y los atributos `Secure`, `HttpOnly` y `SameSite` de la cookie de sesión. | Fecha, dominio y resultado por control. |
| RNF02 | Ejecutar el escenario de 20 usuarios en una instalación de aceptación de la institución, con datos ficticios y condiciones equivalentes al entorno real. | Equipo, red, volumen, duración, errores y porcentaje de respuestas en 3 s o menos. Meta del 95 %. |
| RNF03, respaldo | Configurar una copia diaria fuera del directorio público, con cifrado, retención y alertas. Restaurar una copia en un destino aislado y comparar su contenido. | Hora de ejecución, registro de la tarea, resultado de restauración y responsable. |
| RNF03, disponibilidad | Medir el acceso al sistema desde la red de la institución durante el horario administrativo acordado. Dividir los minutos disponibles por los minutos previstos y multiplicar por 100. | Periodo, horario, incidencias y porcentaje observado. Meta del 99 %. |
| RNF06 | Observar a representantes de Secretaría, Docencia y Estudiantes realizando sus tareas con datos ficticios. Usar ficha y matrícula, hoja de asistencia y portal de pago, turno, cursos y horario según el perfil. | Éxitos, errores, tiempos por tarea, dificultades observadas y conformidad de la institución. |
