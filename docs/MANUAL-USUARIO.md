# Manual de usuario — Sistema de matrícula de la I.E. Santa Ana (Chincha Alta)

Ingrese en `https://<servidor>/ie-22627/` con el usuario y la contraseña que le entregó Administración. La sesión se cierra tras 30 minutos sin actividad. Después de 10 intentos fallidos se debe esperar 15 minutos.

Cada perfil ve solo los módulos y las secciones que tiene asignados.

## Administración

| Tarea | Dónde |
| --- | --- |
| Datos de la institución | Administración → Institución |
| Abrir o cerrar años escolares, días y franjas horarias | Administración → Años; Periodos; Fases; Fechas especiales |
| Grados, secciones, aforo y **cursos** (código y estado Activo/Inactivo) | Administración → Grados y secciones → «Cursos asociados». El código no puede repetirse en la sección, aunque cambien mayúsculas o minúsculas. Un curso inactivo conserva su historial, pero no admite programación ni inscripción nuevas. |
| Docentes y personal | Administración → Personal |
| Ambientes, turnos y vacantes | Administración → Ambientes; Turnos; Vacantes |
| Horario | Horario: elija sección, docente, día y hora; el campo **Curso** vincula el bloque al curso. El panel «Vínculo horario–curso» muestra los bloques sin curso, las horas pedagógicas incompletas y las **inscripciones activas por curso**. |
| Matrícula en línea | Administración → Matrícula en línea: importe, cuenta, QR, instrucciones y fecha de inicio de clases. Solo con valores autorizados por la dirección. |
| Cuentas y bitácora | Administración → Seguridad: crear cuentas, asignar ámbitos (año y sección), permiso de cierre de asistencia, permiso de confirmar pagos (Secretaría) y cuentas de **estudiante** (seleccione la ficha del estudiante). |

## Secretaría

1. **Estudiantes**: registre la ficha con al menos un apoderado (uno principal). Al guardar aparece el aviso con el código y el botón **Ver ficha**; la ficha también se encuentra buscando su código o nombre y figura como **«Sin matrícula»** hasta que se matricule (filtro *Estado → Sin matrícula*).
2. **Matrícula → Individual**: elija estudiante, año, grado, sección y fase. La matrícula nace con su pago **PENDIENTE**.
3. **Matrícula → Pagos**: lista de pagos con filtros y exportación.
   - **QR de pago del año**: el panel superior muestra el QR de Yape, el importe y la cuenta configurados.
   - **Registrar**: método (Yape, Plin, etc.), código de operación y **quién realizó el pago** (apoderado de la ficha, padre, madre, otro familiar, el estudiante u otra persona, con su nombre). Cada matrícula tiene una **referencia** `MAT-AAAA-XXXXXXXX` que la familia puede anotar en el mensaje del pago.
   - **Detalle**: separa lo **declarado** (pagador, canal y quién lo reportó) de lo **verificado**. Para **confirmar** (con permiso), revise la operación en la app o el estado de cuenta y anote el **nombre del pagador que aparece en la operación** y el **importe recibido**; si el importe no coincide con el de la matrícula, el sistema no confirma. **Anular** exige un motivo. El filtro *Verificación* distingue confirmaciones manuales y por pasarela.
   - **Turno y cursos**: con el pago confirmado, elige el turno y los cursos por el estudiante, y descarga su horario.
   - **Después de un cambio de sección** (Movimientos): los cursos de la sección anterior pasan al historial y se retiran, y el turno queda confirmado en el de la sección nueva. Abra **Turno y cursos** para reinscribir los cursos de la nueva sección; si falta la confirmación, use **«Confirmar turno … de la sección actual»**. Para otro turno se necesita un nuevo cambio de sección.
4. Continuidad, traslados, cambio de sección, reporte por sección y nómina: igual que en versiones anteriores.

## Docente

- **Asistencia**: abra el mes, marque A, F, T, FJ o TJ y guarde. El cierre del mes requiere un permiso específico.
- **Horario**: consulte sus bloques.

## Estudiante (portal)

Al ingresar se muestra solo su portal:

1. **Matrícula**: año, grado, sección y estado.
2. **Pago**: se muestran el QR de Yape, el importe, la cuenta y la **referencia de su matrícula**. Escanee el QR (o use **Descargar QR** y «Subir imagen» en Yape si paga desde el mismo celular), pague el importe exacto y registre el **código de operación** y **quién pagó**. El pago queda PENDIENTE hasta que el personal lo confirme. Un pago confirmado ya no se puede modificar.
3. **Turno**: con el pago confirmado y antes del inicio de clases, elija su turno. Si no hay vacantes, su sección no cambia.
4. **Cursos**: marque los cursos disponibles y guarde. Si un curso no es válido o hay un cruce de horario, no se guarda nada. Cambiar de turno reinicia la selección.
5. **Horario**: consulte y descargue su horario en PDF o Excel.

## Consulta, emisor y receptor

- **Consulta**: lectura reducida de sus secciones, sin datos sensibles.
- **Emisor**: genera y envía nóminas.
- **Receptor**: consulta las versiones recibidas.

## Mensajes frecuentes

| Mensaje | Qué hacer |
| --- | --- |
| «Inicie sesión para acceder al sistema.» | La sesión venció: ingrese de nuevo. |
| «No tiene acceso…» | El recurso no corresponde a su perfil o ámbito; consulte con Administración. |
| «…no está confirmado» | Espere a que el personal confirme el pago. |
| «Las clases ya iniciaron» | El turno ya no se cambia en línea; acuda a Secretaría. |
| «No hay vacantes…» | El turno elegido no tiene cupo. |
| «Demasiados intentos…» | Espere 15 minutos. |
