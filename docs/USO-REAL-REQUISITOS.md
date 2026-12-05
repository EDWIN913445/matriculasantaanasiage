TERMINA EL SISTEMA ESCOLAR IE 22627 PARA USO REAL

Trabaja directamente en E:\IE-22627. Inspecciona git status, README.md y CONTINUAR.md antes de editar. La última revisión se hizo sobre el commit 225730e. Conserva cualquier avance posterior y reutiliza los módulos existentes de React, TypeScript, PHP y MariaDB. Entrega la implementación funcionando y verificada.

Ya existen estudiantes y representantes, matrícula individual y por continuidad, traslados, cambios de sección, nóminas con envío interno, asistencia con cierre, reportes PDF y CSV, ambientes, turnos, fechas especiales y bloques de horario. Completa lo que falta y comprueba que los flujos anteriores sigan funcionando.

1. CORRIGE LA SEGURIDAD ANTES DE USAR DATOS REALES

El inicio de sesión, la caducidad y el cierre ya funcionan. El problema es que, fuera de nóminas, las API api/school.php y api/data.php conceden permisos demasiado amplios a cuentas autenticadas, incluida la cuenta de consulta.

Implementa permisos en PHP por acción y por registro. Administración gestiona configuración y cuentas. Secretaría gestiona matrícula, fichas y traslados en su ámbito. Los docentes acceden a la asistencia de sus secciones asignadas. El cierre mensual requiere un permiso específico. El emisor genera y envía las nóminas autorizadas y el receptor solo consulta las versiones recibidas que le corresponden. El perfil de consulta tiene acceso de lectura explícito y limitado.

Aplica esas reglas en listados, fichas, solicitudes directas a la API y exportaciones PDF y CSV. Restringe el guardado administrativo global y evita que una cuenta de lectura limitada reciba datos de personal o alumnos ajenos a su ámbito. Haz que los menús reflejen los permisos comprobados por el servidor.

Completa Administración IE → Seguridad para que un administrador autorizado pueda crear cuentas institucionales, asignar permisos, desactivarlas y restablecer contraseñas de forma segura. Revoca las sesiones afectadas al desactivar una cuenta o cambiar sus credenciales o permisos. Conserva el control CSRF, limita los intentos repetidos de inicio de sesión y configura HTTPS con cookies seguras para producción. Registra operaciones sensibles en una bitácora restringida, sin guardar contraseñas, tokens ni datos personales innecesarios.

Separa las cuentas y los datos de prueba del entorno real. Quita la carga automática de ejemplos y deshabilita la restauración demo en la API operativa. Proporciona un procedimiento seguro para crear el primer administrador real, sin contraseñas fijas en el código. Usa credenciales de entorno y una cuenta de MariaDB con permisos mínimos. Prepara una guía de puesta en servicio con versiones mantenidas, respaldo y restauración comprobada en un entorno separado. Conserva los registros existentes.

2. COMPLETA LOS CINCO PENDIENTES FUNCIONALES DE LOS VIDEOS

A. Año escolar. Permite elegir los días laborables y definir por día y turno las franjas de clase y recreo. Muestra el total de horas pedagógicas y rechaza cruces o franjas fuera del turno. Verifica que configuraciones distintas por año sobrevivan a una recarga.

B. Vacantes. Agrega un selector de año escolar. Guarda por año y grado las vacantes regulares y las destinadas a estudiantes con necesidades educativas especiales. Muestra subtotales, valida cantidades enteras no negativas y conserva los datos existentes. Comprueba que guardar en 2027 deja intacto lo registrado en 2026.

C. Ambientes. Añade ubicación dentro de la sede, superficie en m² y condición física Bueno, Regular o Malo. Conserva por separado el estado Activo o Inactivo. Incluye esos datos en el formulario, la consulta y el listado imprimible. Verifica que editar un ambiente conserva su vínculo con la sección.

D. Horario. Muestra una cuadrícula semanal con días, franjas y recreos. Permite filtrar por año, turno, grado y sección, y conserva la consulta por docente. Muestra cada clase con su área y docente, incluso si ocupa varias franjas. Reutiliza el guardado y la validación de cruces. Comprueba edición, recarga y uso desde móvil.

E. Asistencia. Al elegir año, grado y sección, muestra juntos todos los meses del periodo con su estado real. Usa Sin datos, Registro parcial, Pendiente de cierre y Cerrado. Permite abrir la hoja de cada mes desde el resumen. Actualiza el estado al guardar o cerrar. Si el periodo cruza diciembre, identifica también el año de cada mes. Los meses cerrados mantienen el acceso autorizado a su PDF.

3. QUITA LOS TEXTOS DE DEMOSTRACIÓN Y DE INFRAESTRUCTURA

Revisa el panel, menú, pie de página, inicio de sesión, formularios, mensajes y PDF. Retira «Sistema demostrativo», «Datos ficticios», «Base de datos activa», «Persistencia MariaDB activa», «Restaurar datos demo» y avisos similares. Usa textos del trabajo escolar, como «Cambios guardados» o «No se pudo guardar el registro». Los detalles técnicos quedan en la documentación y los registros internos. MariaDB sigue almacenando los datos.

Cambia «Gmail» por «Usuario o correo institucional». Usa el nombre de la institución, el año escolar y el usuario reales. Quita contadores de ejemplo. Identifica los PDF y las nóminas como documentos internos de IE 22627. El envío de nómina conserva su bandeja interna y su historial.

4. VERIFICA Y ENTREGA

Usa datos ficticios en una base aislada. Prueba cada rol, la denegación de acceso a otra sección, el cierre y vencimiento de sesión y la instalación sin cuentas de ejemplo. Recorre también ficha, matrícula individual y por continuidad, traslados, cambio de sección, nómina, asistencia, PDF y CSV. Comprueba los cinco flujos nuevos desde la interfaz, con guardado, recarga, escritorio y móvil.

Ejecuta npm run lint, npm run build, npm test, npm run test:ui, npm run test:pdf, npm audit --omit=dev y la validación de sintaxis de PHP. Actualiza README.md y CONTINUAR.md con la matriz de permisos y los resultados. Entrega una tabla de funciones completadas y pruebas ejecutadas. Distingue lo comprobado en local de lo que dependa del servidor de producción. Deja el trabajo en la copia local para revisión antes de publicar.