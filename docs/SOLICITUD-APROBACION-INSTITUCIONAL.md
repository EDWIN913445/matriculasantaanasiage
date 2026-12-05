# Solicitud de aprobación institucional — Sistema de matrícula

**Para:** Dirección de la I.E. Santa Ana, Chincha Alta
**Fecha:** 2026-12-05
**Asunto:** decisiones de reglas de matrícula que el sistema ya aplica y que la institución debe confirmar, y datos oficiales pendientes.

El sistema ya aplica y prueba automáticamente las reglas de la Parte A. Si la Dirección elige otra opción, se ajusta el sistema antes de ponerlo en servicio. Marque una opción en cada punto, firme al final y devuelva una copia para archivarla con la documentación del proyecto.

## Parte A — Reglas que requieren aprobación

### A1. Contacto del apoderado (RN03)
Hoy el sistema exige que cada apoderado tenga **teléfono o correo** (al menos uno). Las fichas antiguas que no tienen ninguno se conservan, pero deben completarse la próxima vez que se editen.

- [ ] **Aprobar como está**: basta teléfono **o** correo.
- [ ] Exigir siempre **teléfono**.
- [ ] Exigir siempre **correo**.
- [ ] Exigir **ambos**.

### A2. Código único de curso (RN10)
El LRPD pide un código de curso único. El sistema lo aplica **en toda la institución**, sin distinguir mayúsculas y minúsculas: un curso del catálogo (por ejemplo, «Comunicación», código COM-1) se ofrece en varias secciones con el mismo código. Cuando la base anterior tenía el mismo código en cursos distintos, el sistema no eligió uno al azar: dejó esos cursos sin código, guardó el código anterior y los lista en **Horario → Vínculo horario–curso** para que Administración les asigne un código.

- [ ] **Aprobar** el código único institucional y encargar a Administración la asignación de los códigos definitivos.
- [ ] Solicitar el código único **por sección**. Esta opción requiere modificar formalmente el requisito RN10 del LRPD.

### A3. Elección de turno antes de inscribir cursos (RF09, Fase 5)
Al matricularse, el estudiante queda en una sección provisional. Hoy el sistema exige que el estudiante (o Secretaría) **elija o confirme expresamente** su turno, con el pago confirmado, antes de inscribirse en cursos. Confirmar el turno provisional también cuenta como elección. Cada elección queda registrada con usuario y fecha.

- [ ] **Aprobar**: la elección o confirmación explícita es obligatoria.
- [ ] Considerar válido el turno provisional sin confirmarlo. Esta opción requiere modificar el flujo de matrícula en línea.

### A4. Oferta de cursos con horario completo (RF08/RN06)
Un curso solo se ofrece para inscripción cuando su horario semanal cubre **todas** sus horas pedagógicas. Además, cada bloque dura un múltiplo de la hora pedagógica configurada (por ejemplo, 45 o 90 minutos). Mientras Administración arma el horario, el curso aparece como incompleto y no se ofrece.

- [ ] **Aprobar**.
- [ ] Permitir inscribirse en cursos con horario incompleto. No se recomienda.

## Parte B — Datos oficiales pendientes (el sistema no inventa ninguno)

| Dato | Dónde se registra | Responsable | Entregado |
| --- | --- | --- | --- |
| Código modular, dirección, teléfono, correo y sedes | Administración → Institución | Dirección | [ ] |
| Escudo oficial y autorización de uso | Entregar el archivo a quien mantiene la identidad visual del sistema | Dirección | [ ] |
| Autorización normativa del cobro de matrícula (I.E. pública) | Documento firmado | Dirección / APAFA | [ ] |
| Importe, cuenta, titular y QR Yape/Plin oficiales | Administración → Matrícula en línea | Dirección / APAFA | [ ] |
| Cupos por grado y sección, turnos y horarios | Administración → Vacantes, Turnos | Coordinación | [ ] |
| Horas pedagógicas por curso y duración de la hora pedagógica | Administración → Grados (cursos) y plan anual | Coordinación | [ ] |
| Calendario escolar e inicio de clases | Administración → Años y plan anual | Dirección | [ ] |
| Códigos definitivos de cursos (si se aprueba A2) | Administración → Grados (cursos) | Administración | [ ] |

## Parte C — Verificaciones que solo pueden hacerse en el servidor real

| Verificación | Requisito | Responsable | Hecho |
| --- | --- | --- | --- |
| Certificado y HTTPS en el dominio definitivo | RNF01 | Soporte TI | [ ] |
| Copia diaria programada, cifrada y fuera del equipo; restauración de prueba | RNF03 | Soporte TI | [ ] |
| Disponibilidad observada durante el periodo de matrícula | RNF03 | Soporte TI | [ ] |
| Prueba de carga con 20 usuarios en la red de la institución | RNF02 | Soporte TI | [ ] |
| Prueba de uso con secretarias, docentes y apoderados representativos | RNF06 | Equipo del proyecto | [ ] |

---

Nombre y cargo: ______________________________  Firma: ______________  Fecha: ____/____/______
