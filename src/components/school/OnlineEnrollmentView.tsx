import { useState } from 'react';
import { Field, PaymentStatusBadge } from '../ui';
import type { useAction } from './Shared';
import { ExportButtons } from './ExportButtons';
import { schoolApi } from '../../services/schoolApi';
import type { OnlineEnrollment, PayerDeclaration, PaymentMethod } from '../../types/online';
import { PayerFields, PaymentQrCard } from './PaymentParts';
import { channelLabel, initialPayer, payerPayload } from '../../services/payments';

const days = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
const hhmm = (t: string) => t.slice(0, 5);

// Vista compartida de la matrícula en línea (Fases 3 a 5). En modo "portal" opera sobre la matrícula
// de la cuenta del estudiante; en modo "staff" Secretaría opera sobre la matrícula indicada. El servidor
// valida pago confirmado, pertenencia, vacantes, cruces y fechas: la interfaz solo guía.
// El estado de la acción vive en el contenedor para conservar los avisos mientras se recarga la vista.
export type OnlineAction = ReturnType<typeof useAction>;
// El portal del estudiante muestra su propio resumen y horario (cuadrícula semanal): puede ocultar esos paneles.
export function OnlineEnrollmentView({ data, mode, onChanged, action, hide = [] }: { data: OnlineEnrollment; mode: 'portal' | 'staff'; onChanged: () => void; action: OnlineAction; hide?: ('summary' | 'schedule')[] }) {
  const e = data.enrollment, p = data.payment;
  const confirmed = p?.status === 'CONFIRMADO';
  const [payment, setPayment] = useState<{ method: PaymentMethod; operation_code: string }>({ method: (p?.method as PaymentMethod) || 'Yape', operation_code: '' });
  // Al corregir la operación se parte del pagador ya declarado, no del apoderado de la ficha.
  const [payer, setPayer] = useState<PayerDeclaration>(() => p?.payer_relationship
    ? { payer_relationship: p.payer_relationship as PayerDeclaration['payer_relationship'], payer_guardian_id: p.payer_guardian_id || '', payer_name: p.payer_name || '' }
    : initialPayer(data.guardians));
  // La selección local se reinicia cuando el servidor devuelve otra inscripción (p. ej., tras cambiar de turno).
  const registeredKey = data.registered.join('|');
  const [selection, setSelection] = useState({ key: registeredKey, ids: data.registered });
  const selected = selection.key === registeredKey ? selection.ids : data.registered;
  const setSelected = (ids: string[] | ((s: string[]) => string[])) => setSelection({ key: registeredKey, ids: typeof ids === 'function' ? ids(selected) : ids });
  const target = mode === 'portal' ? {} : { enrollment_id: e.id };
  const res = (portal: string, staff: string) => (mode === 'portal' ? portal : staff);
  const registerPayment = () => action.execute(async () => {
    await schoolApi(res('portal-payment', 'payments'), {}, { ...target, ...payment, ...payerPayload(payer) });
    setPayment({ ...payment, operation_code: '' });
    action.setNotice('Pago registrado. Queda PENDIENTE hasta que el personal autorizado lo confirme.');
    onChanged();
  });
  const chooseShift = (shift_id: string) => action.execute(async () => {
    const r = await schoolApi<{ changed: boolean }>(res('portal-shift', 'enrollment-shift'), {}, { ...target, shift_id });
    setSelected([]);
    action.setNotice(r.changed ? 'Turno actualizado. Vuelva a elegir sus cursos.' : 'Turno confirmado. Ya puede elegir sus cursos.');
    onChanged();
  });
  const registerCourses = () => action.execute(async () => {
    await schoolApi(res('portal-courses', 'course-registrations'), {}, { ...target, course_ids: selected });
    action.setNotice('Inscripción guardada. Su horario fue actualizado.');
    onChanged();
  });
  const toggle = (id: string) => setSelected(s => (s.includes(id) ? s.filter(x => x !== id) : [...s, id]));
  return <div className="online-enrollment">
    {!hide.includes('summary') && <section className="panel school-panel">
      <h2>Matrícula</h2>
      <dl className="detail-grid">
        <div><dt>Estudiante</dt><dd>{e.student_name} · {e.student_code}</dd></div>
        <div><dt>Matrícula</dt><dd>{e.number} · {e.status}</dd></div>
        <div><dt>Año escolar</dt><dd>{e.year_number}</dd></div>
        <div><dt>Grado y sección</dt><dd>{e.grade_name} · Sección {e.section_name}</dd></div>
        <div><dt>Turno</dt><dd>{data.shift ? `${data.shift.name} (${hhmm(data.shift.start_time)}–${hhmm(data.shift.end_time)})` : 'Por elegir'}</dd></div>
        <div><dt>Inicio de clases</dt><dd>{data.classes_start_date}</dd></div>
      </dl>
    </section>}

    <section className="panel school-panel" id="portal-pago">
      <h2>Pago de matrícula</h2>
      <p>Estado: <PaymentStatusBadge value={p?.status || 'PENDIENTE'} code />{p?.operation_code && <> · {p.method} · operación {p.operation_code}</>}{p?.amount && <> · S/ {p.amount}</>}</p>
      {p?.payer_name && <p className="muted">Pagador declarado: {p.payer_name} ({p.payer_relationship}) · reportado desde {channelLabel(p.reported_channel)}.</p>}
      {p?.status === 'FALLIDO' && p?.failure_reason && <p className="school-message error"><b>Pago rechazado:</b> {p.failure_reason}{p.failed_by_name ? ` (por ${p.failed_by_name})` : ''}</p>}
      {!data.settings.configured && <p className="muted">{data.settings.qr_image ? 'El QR institucional está cargado, pero Administración aún no publicó el importe de este año.' : 'Administración aún no publicó el importe ni el QR institucional de este año.'} Mientras tanto no se pueden registrar pagos.</p>}
      {data.settings.configured && (p?.status === 'PENDIENTE' || p?.status === 'FALLIDO') && <>
        {data.settings.qr_image && <PaymentQrCard qr={data.settings.qr_image} amount={data.settings.amount} reference={p?.reference} accountLabel={data.settings.account_label} instructions={data.settings.instructions} />}
        <form className="form-grid" onSubmit={ev => { ev.preventDefault(); registerPayment(); }}>
          <Field label="Método"><select value={payment.method} onChange={ev => setPayment({ ...payment, method: ev.target.value as PaymentMethod })}><option>Yape</option><option>Plin</option></select></Field>
          <Field label="Código de operación" hint="Entre 4 y 40 letras, números o guiones."><input required minLength={4} maxLength={40} pattern="[A-Za-z0-9\-]{4,40}" value={payment.operation_code} onChange={ev => setPayment({ ...payment, operation_code: ev.target.value })} /></Field>
          <PayerFields value={payer} onChange={setPayer} guardians={data.guardians} />
          <div className="school-inline"><button className="btn primary" disabled={action.busy}>{p?.status === 'FALLIDO' ? 'Registrar nueva operación' : p?.operation_code ? 'Corregir operación' : 'Registrar operación'}</button></div>
        </form>
      </>}
      {confirmed && <p className="muted">Confirmado{p?.verification_method === 'Pasarela' ? ' automáticamente por la pasarela de pagos' : p?.confirmed_by_name ? ` por ${p.confirmed_by_name}` : ''}{p?.confirmed_at ? ` el ${p.confirmed_at}` : ''}.</p>}
    </section>

    <section className="panel school-panel" id="portal-turno">
      <h2>Turno</h2>
      <p>{data.shift_confirmed ? 'Elección de turno confirmada.' : 'Confirme su elección, incluso si mantiene el turno provisional.'}</p>
      {mode === 'staff' && data.can_confirm_current_shift && data.shift && <div className="school-message">
        Esta matrícula tiene un cambio de sección registrado por Secretaría. Confirme el turno de la sección actual para volver a inscribir los cursos.
        <div className="school-inline"><button className="btn primary" disabled={action.busy} onClick={() => chooseShift(data.shift!.id)}>Confirmar turno {data.shift.name} de la sección actual</button></div>
      </div>}
      {!confirmed ? <p className="muted">Disponible cuando el pago esté confirmado.</p> : !data.can_choose_shift ? <p className="muted">El turno ya no se puede cambiar en línea (clases iniciadas o cambio registrado por Secretaría).</p> :
        <div className="school-inline">{data.shifts.map(s => <button key={s.id} className={`btn ${data.shift?.id === s.id ? 'primary' : 'secondary'}`} disabled={action.busy} onClick={() => chooseShift(s.id)}>{s.name} · {hhmm(s.start_time)}–{hhmm(s.end_time)}</button>)}</div>}
    </section>

    <section className="panel school-panel" id="portal-cursos">
      <h2>Cursos</h2>
      {!data.can_register_courses || !data.shift ? <p className="muted">Elija primero su turno con el pago confirmado.</p> : <>
        <div className="table-wrap"><table><thead><tr><th>Elegir</th><th>Curso</th><th>Horas</th><th>Horario</th><th>Disponibilidad</th></tr></thead><tbody>
          {data.offering.map(c => <tr key={c.id}><td><input type="checkbox" aria-label={`Elegir ${c.course_name}`} disabled={!c.available && !selected.includes(c.id)} checked={selected.includes(c.id)} onChange={() => toggle(c.id)} /></td><td>{c.course_name}{c.code ? ` (${c.code})` : ''}</td><td>{c.hours}</td><td>{c.blocks.map(b => `${days[b.weekday - 1]} ${hhmm(b.start_time)}–${hhmm(b.end_time)}`).join(' · ') || '—'}</td><td>{c.available ? 'Disponible' : c.reason}</td></tr>)}
        </tbody></table></div>
        <button className="btn primary" disabled={action.busy || !selected.length} onClick={registerCourses}>Guardar inscripción</button>
      </>}
    </section>

    {!hide.includes('schedule') && <section className="panel school-panel">
      <h2>Mi horario</h2>
      {data.schedule.length ? <div className="table-wrap"><table><thead><tr><th>Día</th><th>Horario</th><th>Curso</th><th>Docente</th></tr></thead><tbody>
        {data.schedule.map(b => <tr key={b.id}><td>{days[b.weekday - 1]}</td><td>{hhmm(b.start_time)}–{hhmm(b.end_time)}</td><td>{b.course_name}</td><td>{b.staff_name}</td></tr>)}
      </tbody></table></div> : <p className="muted">Aún no hay cursos inscritos con horario.</p>}
      {confirmed && e.status === 'Activo' && <ExportButtons kind={mode === 'portal' ? 'my-schedule' : 'schedule'} query={mode === 'portal' ? {} : { enrollment_id: e.id }} />}
    </section>}
  </div>;
}
