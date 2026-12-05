Completa las funciones pendientes del sistema escolar IE 22627 en E:\IE-22627. Este mensaje contiene todo el encargo. Usa los requisitos y las pruebas de aceptación de abajo para implementar y verificar el trabajo. Entrega los cambios funcionando en el proyecto.

ESTADO DEL PROYECTO

La aplicación usa React, Vite, TypeScript, PHP y MariaDB. Ya existen y se probaron la ficha de estudiantes, la matrícula individual, la matrícula por continuidad, los traslados, el cambio de sección, el reporte por sección con CSV, la generación de nóminas con historial y la asistencia mensual con guardado y cierre.

Parte del avance está en archivos locales sin confirmar en Git. Empieza con git status y usa la copia actual de E:\IE-22627. Lee README.md y CONTINUAR.md si están presentes. Conserva los cambios existentes, reutiliza los módulos y componentes actuales y aplica migraciones compatibles con la base existente. Haz las pruebas de escritura en una base separada con datos ficticios.

1. AMBIENTES

Agrega un acceso «Ambientes» en Administración IE. Crea un listado con búsqueda y acciones para registrar, consultar, editar y desactivar ambientes. Cada ambiente debe tener código, nombre, tipo, sede, capacidad y estado. Valida código único por sede y capacidad válida.

En Grados y secciones, permite elegir un ambiente del catálogo como aula. Después de guardar, muestra el ambiente asignado al consultar la sección. Conserva las aulas que ya estaban registradas como texto y permite vincularlas al catálogo al editar. Si un ambiente tiene referencias, conserva esas referencias y muestra su estado.

Prueba de aceptación. Crea un aula, asígnala a una sección, recarga la página y comprueba que ambas pantallas muestran la relación.

2. REGISTRO DE TURNOS

Agrega un acceso «Registro de turnos» dentro de la configuración escolar. El usuario debe poder consultar turnos por año escolar y registrar, editar o desactivar un turno con nombre, hora de inicio, hora de fin y estado. Valida que el fin sea posterior al inicio y que el nombre sea único dentro del año.

Conecta el catálogo al selector de turnos de las secciones. Muestra opciones activas del año correspondiente y conserva los turnos que ya estén asignados. Respeta el historial al desactivar un turno.

Prueba de aceptación. Crea un turno, asígnalo a una sección y verifica la asignación al recargar. Comprueba que el sistema rechaza un horario con horas invertidas.

3. FECHAS ESPECIALES

Agrega una pantalla «Fechas especiales» en Administración IE. Permite elegir el año escolar y registrar, consultar, editar y retirar fechas con descripción, tipo y condición lectiva o no lectiva. Muestra un calendario o listado filtrable por año y respeta los límites del periodo lectivo.

Reutiliza la lógica existente de días no lectivos. Una fecha marcada como no lectiva debe verse en Asistencia mensual con su motivo y sus celdas bloqueadas para el año correspondiente. Para una fecha con asistencia ya registrada o en un mes cerrado, conserva la información existente y devuelve un mensaje claro si el cambio entra en conflicto.

Prueba de aceptación. Registra un día no lectivo en la pantalla administrativa, abre ese mes en asistencia y verifica que el día aparece bloqueado. Comprueba también el rechazo al intentar afectar un mes cerrado.

4. HORARIO REAL DEL PERSONAL

Completa la pestaña «Horario» de Asignación de personal. Hoy la grilla distribuye asignaciones de ejemplo en horas fijas. Haz que muestre los horarios guardados para el año escolar seleccionado.

Permite crear, editar y eliminar bloques con docente, área, grado, sección, día, hora de inicio y hora de fin. Usa los docentes, áreas y secciones existentes. Permite consultar el horario por docente o sección. Valida en el servidor el rango del turno y los cruces de horario para un mismo docente o una misma sección.

Prueba de aceptación. Registra un bloque, comprueba que sigue visible al recargar y verifica que una segunda asignación superpuesta se rechaza con un mensaje claro.

5. ENVÍO DE NÓMINA

Conserva la generación, las versiones, la vista previa y el historial que ya existen. Completa el paso siguiente dentro del sistema local. La secuencia debe ser generar la nómina, consultarla, elegir la versión y confirmar el envío.

Agrega la acción «Enviar nómina» y una confirmación que muestre año, grado, sección, número y versión. Al confirmar, guarda quién la envió, la fecha, la versión exacta y el estado Enviada. Esa versión debe aparecer en una bandeja interna de nóminas recibidas. Desde la bandeja debe poder consultarse la misma versión que se envió. Usa control de acceso en el servidor para el envío y la consulta. Si aún no existen sesiones, implementa el acceso local mínimo para distinguir al emisor y al responsable de la bandeja.

Conserva las versiones enviadas cuando se genere una versión posterior. Repetir el envío de la misma versión, incluso con un doble clic o desde dos sesiones, debe dejar un solo registro. El envío se realiza íntegramente dentro de IE 22627, con cuentas ficticias y sin depender de servicios externos.

Prueba de aceptación. Envía la versión 1, abre la bandeja con el usuario autorizado, verifica su contenido y comprueba que sigue disponible después de generar la versión 2. Prueba el envío repetido y el rechazo de acciones sin permiso.

6. CORREGIR ASISTENCIA DESPUÉS DE UN REINGRESO

Corrige el caso en que un estudiante sale por traslado, vuelve a matricularse en el mismo año y luego se retira. La asistencia mensual debe calcular el estado por fecha efectiva y combinar los intervalos de matrícula en una sola fila por estudiante en la sección consultada.

Caso de regresión para marzo de 2026. El estudiante se matricula el 9, sale por traslado el 13, reingresa el 17 y se retira el 23. El día 9 debe ser editable, el 13 debe figurar Trasladado, el 17 debe volver a ser editable y el 23 debe figurar Retirado. El resultado debe ser el mismo aunque las matrículas se recuperen de la base en otro orden. Conserva las asistencias históricas válidas y el bloqueo de los meses cerrados.

7. CORREGIR TRASLADOS CON MATRÍCULA FUTURA

Reproduce el caso de un estudiante con matrícula en 2026 y una matrícula posterior válida en 2027. Registra una salida seleccionando únicamente la matrícula de 2026. La matrícula de 2026 debe quedar Trasladada desde la fecha efectiva y la de 2027 debe seguir Activa.

Usa el estado de la matrícula correspondiente cuando se consulta un año en la ficha del estudiante, los filtros, la asistencia y los reportes. Evita que un estado general del estudiante invalide la matrícula futura o lo muestre como trasladado al consultar 2027. Agrega una prueba de regresión con los dos años.

8. CORREGIR LOS PDF

En Estudiantes por sección, Nómina y Asistencia mensual, el botón «Imprimir / Guardar como PDF» genera una página final vacía. Corrige el diseño de impresión de los tres reportes. Con pocos registros, el documento debe ocupar una sola página. Con más registros, debe paginar sin recortar filas ni agregar hojas vacías. En asistencia, verifica que queden visibles todos los días del mes, los nombres y la leyenda.

Genera y abre un PDF real de cada reporte para comprobar el resultado. Prueba también un reporte con suficientes filas para ocupar varias páginas.

VERIFICACIÓN Y ENTREGA

Implementa estas tareas sobre las rutas normales del sistema, con guardado real en MariaDB. Prueba cada recorrido desde la interfaz y confirma que los datos siguen disponibles al recargar. Revisa las pantallas nuevas en escritorio y móvil. Vuelve a probar los flujos existentes de matrícula individual, continuidad, traslados, cambio de sección, nómina, exportación CSV y cierre mensual.

Ejecuta npm run lint, npm run build, npm test y la validación de sintaxis de todos los PHP. Agrega pruebas automatizadas para los casos de regresión y las reglas nuevas de persistencia y permisos.

Actualiza README.md y CONTINUAR.md. Al terminar, entrega una tabla con cada uno de los ocho puntos, la ruta donde se prueba y el resultado. Incluye los comandos ejecutados y cualquier limitación que hayas comprobado. Deja los cambios en la copia local de E:\IE-22627. La publicación en GitHub queda para una instrucción aparte.