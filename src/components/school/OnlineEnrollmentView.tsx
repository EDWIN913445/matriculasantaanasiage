import { useState } from 'react';
import { Field, StatusBadge } from '../ui';
import type { useAction } from './Shared';
import { ExportButtons } from './ExportButtons';
import { schoolApi } from '../../services/schoolApi';
import type { OnlineEnrollment, PaymentMethod } from '../../types/online';

const days = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
const hhmm = (t: string) => t.slice(0, 5);

// Vista compartida de la matrícula en línea (Fases 3 a 5). En modo "portal" opera sobre la matrícula
// de la cuenta del estudiante; en modo "staff" Secretaría opera sobre la matrícula indicada. El servidor
// valida pago confirmado, pertenencia, vacantes, cruces y fechas: la interfaz solo guía.
// El estado de la acción vive en el contenedor para conservar los avisos mientras se recarga la vista.
export type OnlineAction = ReturnType<typeof useAction>;
export function OnlineEnrollmentView({ data, mode, onChanged, action }: { data: OnlineEnrollment; mode: 'portal' | 'staff'; onChanged: () => void; action: OnlineAction }) {
  const e = data.enrollment, p = data.payment;
  const confirmed = p?.status === 'CONFIRMADO';
  const [payment, setPayment] = useState<{ method: PaymentMethod; operation_code: string }>({ method: (p?.method as PaymentMethod) || 'Yape', operation_code: '' });
  // La selección local se reinicia cuando el servidor devuelve otra inscripción (p. ej., tras cambiar de turno).
  const registeredKey = data.registered.join('|');
  const [selection, setSelection] = useState({ key: registeredKey, ids: data.registered });
  const selected = selection.key === registeredKey ? selection.ids : data.registered;
  const setSelected = (ids: string[] | ((s: string[]) => string[])) => setSelection({ key: registeredKey, ids: typeof ids === 'function' ? ids(selected) : ids });
  const target = mode === 'portal' ? {} : { enrollment_id: e.id };
  const res = (portal: string, staff: string) => (mode === 'portal' ? portal : staff);
  const registerPayment = () => action.execute(async () => {
    await schoolApi(res('portal-payment', 'payments'), {}, { ...target, ...payment });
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
    <section className="panel school-panel">
      <h2>Matrícula</h2>
      <dl className="detail-grid">
        <div><dt>Estudiante</dt><dd>{e.student_name} · {e.student_code}</dd></div>
        <div><dt>Matrícula</dt><dd>{e.number} · {e.status}</dd></div>
        <div><dt>Año escolar</dt><dd>{e.year_number}</dd></div>
        <div><dt>Grado y sección</dt><dd>{e.grade_name} · Sección {e.section_name}</dd></div>
        <div><dt>Turno</dt><dd>{data.shift ? `${data.shift.name} (${hhmm(data.shift.start_time)}–${hhmm(data.shift.end_time)})` : 'Por elegir'}</dd></div>
        <div><dt>Inicio de clases</dt><dd>{data.classes_start_date}</dd></div>
      </dl>
    </section>

    <section className="panel school-panel">
      <h2>Pago de matrícula</h2>
      <p>Estado: <StatusBadge value={p?.status || 'PENDIENTE'} />{p?.operation_code && <> · {p.method} · operación {p.operation_code}</>}{p?.amount && <> · S/ {p.amount}</>}</p>
      {!data.settings.configured && <p className="muted">Administración aún no publicó el importe ni el QR institucional de este año.</p>}
      {data.settings.configured && !confirmed && <div className="qr-payment">
        {data.settings.qr_image && <img className="qr-image" src={data.settings.qr_image} alt="QR institucional para el pago con Yape o Plin" />}
        <div>
          <p><b>Importe: S/ {data.settings.amount}</b>{data.settings.account_label && <> · {data.settings.account_label}</>}</p>
          {data.settings.instructions && <p className="muted">{data.settings.instructions}</p>}
          <form className="form-grid" onSubmit={ev => { ev.preventDefault(); registerPayment(); }}>
            <Field label="Método"><select value={payment.method} onChange={ev => setPayment({ ...payment, method: ev.target.value as PaymentMethod })}><option>Yape</option><option>Plin</option></select></Field>
            <Field label="Código de operación" hint="Entre 4 y 40 letras, números o guiones."><input required minLength={4} maxLength={40} pattern="[A-Za-z0-9\-]{4,40}" value={payment.operation_code} onChange={ev => setPayment({ ...payment, operation_code: ev.target.value })} /></Field>
            <div className="school-inline"><button className="btn primary" disabled={action.busy}>{p?.operation_code ? 'Corregir operación' : 'Registrar operación'}</button></div>
          </form>
        </div>
      </div>}
      {confirmed && <p className="muted">Confirmado{p?.confirmed_by_name ? ` por ${p.confirmed_by_name}` : ''}{p?.confirmed_at ? ` el ${p.confirmed_at}` : ''}.</p>}
    </section>

    <section className="panel school-panel">
      <h2>Turno</h2>
      <p>{data.shift_confirmed ? 'Elección de turno confirmada.' : 'Confirme su elección, incluso si mantiene el turno provisional.'}</p>
      {!confirmed ? <p className="muted">Disponible cuando el pago esté confirmado.</p> : !data.can_choose_shift ? <p className="muted">El turno ya no se puede cambiar en línea (clases iniciadas o cambio registrado por Secretaría).</p> :
        <div className="school-inline">{data.shifts.map(s => <button key={s.id} className={`btn ${data.shift?.id === s.id ? 'primary' : 'secondary'}`} disabled={action.busy} onClick={() => chooseShift(s.id)}>{s.name} · {hhmm(s.start_time)}–{hhmm(s.end_time)}</button>)}</div>}
    </section>

    <section className="panel school-panel">
      <h2>Cursos</h2>
      {!data.can_register_courses || !data.shift ? <p className="muted">Elija primero su turno con el pago confirmado.</p> : <>
        <div className="table-wrap"><table><thead><tr><th>Elegir</th><th>Curso</th><th>Horas</th><th>Horario</th><th>Disponibilidad</th></tr></thead><tbody>
          {data.offering.map(c => <tr key={c.id}><td><input type="checkbox" aria-label={`Elegir ${c.course_name}`} disabled={!c.available && !selected.includes(c.id)} checked={selected.includes(c.id)} onChange={() => toggle(c.id)} /></td><td>{c.course_name}{c.code ? ` (${c.code})` : ''}</td><td>{c.hours}</td><td>{c.blocks.map(b => `${days[b.weekday - 1]} ${hhmm(b.start_time)}–${hhmm(b.end_time)}`).join(' · ') || '—'}</td><td>{c.available ? 'Disponible' : c.reason}</td></tr>)}
        </tbody></table></div>
        <button className="btn primary" disabled={action.busy || !selected.length} onClick={registerCourses}>Guardar inscripción</button>
      </>}
    </section>

    <section className="panel school-panel">
      <h2>Mi horario</h2>
      {data.schedule.length ? <div className="table-wrap"><table><thead><tr><th>Día</th><th>Horario</th><th>Curso</th><th>Docente</th></tr></thead><tbody>
        {data.schedule.map(b => <tr key={b.id}><td>{days[b.weekday - 1]}</td><td>{hhmm(b.start_time)}–{hhmm(b.end_time)}</td><td>{b.course_name}</td><td>{b.staff_name}</td></tr>)}
      </tbody></table></div> : <p className="muted">Aún no hay cursos inscritos con horario.</p>}
      {confirmed && e.status === 'Activo' && <ExportButtons kind={mode === 'portal' ? 'my-schedule' : 'schedule'} query={mode === 'portal' ? {} : { enrollment_id: e.id }} />}
    </section>
  </div>;
}
