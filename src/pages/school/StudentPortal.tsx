import { useMemo, useState } from 'react';
import { BookOpen, CalendarDays, Check, Clock, CreditCard, GraduationCap, LayoutGrid, List, LogOut, MapPin, Printer, User, Users } from 'lucide-react';
import { useAccess } from '../../context/AccessContext';
import { Loading, PaymentStatusBadge } from '../../components/ui';
import { Feedback, useAction, useRemote } from '../../components/school/Shared';
import { OnlineEnrollmentView } from '../../components/school/OnlineEnrollmentView';
import { ExportButtons } from '../../components/school/ExportButtons';
import { schoolApi } from '../../services/schoolApi';
import type { PortalContext, PortalData, PortalSlot } from '../../types/online';

const dayNames = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
const hhmm = (t: string) => t.slice(0, 5);
const toMinutes = (t: string) => Number(t.slice(0, 2)) * 60 + Number(t.slice(3, 5));
// Colores suaves por curso (texto oscuro sobre fondo claro: contraste AA).
const palette = ['#e3f2fd', '#e8f5e9', '#fff3e0', '#f3e5f5', '#e0f7fa', '#fce4ec', '#f1f8e9', '#ede7f6', '#fffde7', '#e0f2f1', '#fbe9e7', '#eceff1'];
const accent = ['#1565c0', '#2e7d32', '#e65100', '#6a1b9a', '#00838f', '#ad1457', '#558b2f', '#4527a0', '#f9a825', '#00695c', '#d84315', '#455a64'];
const formatDate = (iso: string) => new Date(`${iso}T12:00:00`).toLocaleDateString('es-PE', { weekday: 'long', day: 'numeric', month: 'long' });
const isoWeekday = (iso: string) => ((new Date(`${iso}T12:00:00`).getDay() + 6) % 7) + 1;

type Block = PortalData['schedule'][number];

// Portal del estudiante. Se muestra en un marco propio, sin los módulos del personal: la cuenta solo tiene
// el permiso "portal" y el servidor resuelve su matrícula. Reúne en una sola página su resumen, el avance
// de la matrícula, el horario semanal (con descarga en PDF/Excel e impresión), sus cursos y docentes y su ficha.
export function StudentPortal() {
  const { user, logout } = useAccess();
  const portal = useRemote(() => schoolApi<PortalData>('portal'), []);
  const action = useAction();
  const data = portal.data;
  const nav = [['portal-inicio', 'Inicio'], ['portal-horario', 'Mi horario'], ['portal-docentes', 'Cursos y docentes'], ['portal-matricula', 'Matrícula'], ['portal-ficha', 'Mi ficha']];
  return <div className="app-shell portal-shell">
    <header className="topbar portal-topbar no-print">
      <span className="brand"><span className="brand-mark brand-mark-text" aria-hidden="true">SA</span><span><b>I.E. Santa Ana</b><small>Chincha Alta · Portal del estudiante</small></span></span>
      <nav className="portal-nav" aria-label="Secciones del portal">{nav.map(([id, label]) => <a key={id} href={`#${id}`}>{label}</a>)}</nav>
      <div className="account-wrap"><button className="account" onClick={() => void logout().catch(() => {})}><span className="avatar">{user?.display_name.slice(0, 2).toUpperCase()}</span><span><b>{user?.display_name}</b><small>Cerrar sesión</small></span><LogOut size={15} /></button></div>
    </header>
    <main className="content portal-content">
      <Feedback error={portal.error || action.error} notice={action.notice} />
      {portal.loading && !data ? <Loading /> : data && <PortalBody data={data} reload={portal.reload} action={action} />}
    </main>
    <footer className="no-print">I.E. Santa Ana, Chincha Alta · Portal del estudiante</footer>
  </div>;
}

function PortalBody({ data, reload, action }: { data: PortalData; reload: () => void; action: ReturnType<typeof useAction> }) {
  const ctx = data.context;
  const e = data.enrollment, p = data.payment;
  const confirmed = p?.status === 'CONFIRMADO';
  const firstName = (ctx?.student?.first_name || e.student_name).split(' ')[0];
  const courseColor = useMemo(() => {
    const names = [...new Set(data.offering.map(c => c.course_name))];
    return (name: string) => { const i = Math.max(0, names.indexOf(name)) % palette.length; return { background: palette[i], borderColor: accent[i] }; };
  }, [data.offering]);
  const courses = useMemo(() => {
    const byName = new Map<string, { name: string; code: string | null; hours: number; teachers: Set<string>; days: Set<number>; minutes: number }>();
    for (const b of data.schedule) {
      const offer = data.offering.find(c => c.id === b.course_id);
      const c = byName.get(b.course_name) ?? { name: b.course_name, code: offer?.code ?? null, hours: offer?.hours ?? 0, teachers: new Set<string>(), days: new Set<number>(), minutes: 0 };
      c.teachers.add(b.staff_name); c.days.add(b.weekday); c.minutes += toMinutes(b.end_time) - toMinutes(b.start_time);
      byName.set(b.course_name, c);
    }
    return [...byName.values()].sort((a, b) => b.hours - a.hours || a.name.localeCompare(b.name));
  }, [data.schedule, data.offering]);
  const teachers = new Set(data.schedule.map(b => b.staff_name));
  const weeklyHours = courses.reduce((n, c) => n + c.hours, 0);
  const steps = [
    { label: 'Pago confirmado', done: confirmed, anchor: 'portal-pago', hint: p?.status === 'FALLIDO' ? 'Fue rechazado; registre una nueva operación' : p?.operation_code && !confirmed ? 'En verificación por el colegio' : confirmed ? `S/ ${p?.amount ?? ''}` : 'Pague con el QR y registre la operación' },
    { label: 'Turno elegido', done: data.shift_confirmed, anchor: 'portal-turno', hint: data.shift_confirmed && data.shift ? `${data.shift.name} · ${hhmm(data.shift.start_time)}–${hhmm(data.shift.end_time)}` : p?.status === 'FALLIDO' ? 'Disponible con el pago confirmado (después de registrar nueva operación)' : confirmed ? 'Elija mañana o tarde antes del inicio de clases' : 'Disponible con el pago confirmado' },
    { label: 'Cursos inscritos', done: data.registered.length > 0, anchor: 'portal-cursos', hint: data.registered.length ? `${data.registered.length} de ${data.offering.length} cursos` : 'Elija sus cursos' },
    { label: 'Horario listo', done: data.schedule.length > 0, anchor: 'portal-horario', hint: data.schedule.length ? `${weeklyHours} horas por semana` : 'Se genera al inscribir cursos' },
  ];
  const next = steps.find(s => !s.done);
  const doneCount = steps.filter(s => s.done).length;

  return <div className="portal-page">
    <section id="portal-inicio" className="portal-hero no-print">
      <div className="portal-hero-main">
        <span className="portal-kicker">Año escolar {e.year_number} · {ctx?.institution?.name ?? 'I.E. Santa Ana'}</span>
        <h1>¡Hola, {firstName}!</h1>
        <p>{e.grade_name} · Sección {e.section_name}{data.shift ? ` · Turno ${data.shift.name.toLowerCase()}${data.shift_confirmed ? '' : ' (provisional)'}` : ''} · Código {e.student_code}</p>
        <div className="portal-hero-chips">
          {ctx?.section?.room && <span><MapPin size={14} />{ctx.section.room}{ctx.section.room_location ? ` · ${ctx.section.room_location}` : ''}</span>}
          {ctx?.section?.tutor && <span><GraduationCap size={14} />Tutor(a): {ctx.section.tutor}</span>}
          <span><CalendarDays size={14} />Inicio de clases: {data.classes_start_date ? formatDate(data.classes_start_date) : 'por definir'}</span>
        </div>
      </div>
      <dl className="portal-stats">
        <div><dt>Cursos</dt><dd>{data.registered.length}</dd></div>
        <div><dt>Horas/semana</dt><dd>{weeklyHours}</dd></div>
        <div><dt>Docentes</dt><dd>{teachers.size}</dd></div>
        <div><dt>Compañeros</dt><dd>{ctx?.section?.classmates ?? '—'}</dd></div>
      </dl>
    </section>

    <section className="panel portal-progress no-print" aria-label="Avance de mi matrícula">
      <div className="portal-progress-head">
        <div><h2>Avance de mi matrícula</h2><p className="muted">{next ? <>Siguiente paso: <b>{next.label.toLowerCase()}</b>. {next.hint}.</> : 'Su matrícula en línea está completa. Revise su horario y descárguelo.'}</p></div>
        <div className="portal-progress-actions">{next && !(next.anchor === 'portal-pago' && p?.operation_code) && <a className="btn primary" href={`#${next.anchor}`}>{next.anchor === 'portal-pago' ? 'Ir a pagar' : next.anchor === 'portal-turno' ? 'Elegir turno' : next.anchor === 'portal-cursos' ? 'Inscribir cursos' : 'Ver horario'}</a>}<span className="portal-progress-count">{doneCount}/4</span></div>
      </div>
      <div className="portal-progress-bar" role="progressbar" aria-valuemin={0} aria-valuemax={4} aria-valuenow={doneCount} aria-label="Pasos completados"><span style={{ width: `${doneCount * 25}%` }} /></div>
      <ol className="portal-steps">
        {steps.map((s, i) => <li key={s.label} className={s.done ? 'done' : s === next ? 'current' : ''}>
          <span className="portal-step-dot">{s.done ? <Check size={14} /> : i + 1}</span>
          <span><b>{s.label}</b><small>{s.hint}</small></span>
        </li>)}
      </ol>
    </section>

    <div className="portal-columns no-print">
      <TodayCard data={data} ctx={ctx} color={courseColor} />
      <section className="panel portal-card">
        <h2><CalendarDays size={18} />Próximas fechas</h2>
        {ctx?.upcoming_dates.length ? <ul className="portal-dates">{ctx.upcoming_dates.map(d => <li key={d.date}>
          <span className="portal-date-badge"><b>{new Date(`${d.date}T12:00:00`).getDate()}</b>{new Date(`${d.date}T12:00:00`).toLocaleDateString('es-PE', { month: 'short' })}</span>
          <span><b>{d.description}</b><small>{d.teaching ? d.type : 'No hay clases'}</small></span>
        </li>)}</ul> : <p className="muted">No hay fechas especiales próximas en el calendario.</p>}
      </section>
    </div>

    <ScheduleSection data={data} ctx={ctx} color={courseColor} confirmed={confirmed} />

    <section id="portal-docentes" className="panel school-panel no-print">
      <div className="portal-section-head"><h2><BookOpen size={20} />Mis cursos y docentes</h2><span className="count">{courses.length} cursos · {teachers.size} docentes</span></div>
      {courses.length ? <div className="portal-course-grid">{courses.map(c => <article key={c.name} className="portal-course" style={{ borderLeftColor: courseColor(c.name).borderColor }}>
        <header><b>{c.name}</b>{c.code && <span className="portal-code">{c.code}</span>}</header>
        <p><User size={14} />{[...c.teachers].join(', ')}</p>
        <p><Clock size={14} />{c.hours} h pedagógicas · {c.minutes} min por semana</p>
        <div className="portal-days">{[1, 2, 3, 4, 5].map(d => <span key={d} className={c.days.has(d) ? 'on' : ''} title={dayNames[d - 1]}>{dayNames[d - 1].slice(0, 2)}</span>)}</div>
      </article>)}</div> : <p className="muted">Cuando inscriba sus cursos aparecerán aquí con sus docentes y días de clase.</p>}
    </section>

    <section id="portal-matricula" className="portal-matricula no-print">
      <div className="portal-section-head"><h2><CreditCard size={20} />Matrícula en línea</h2>{p && <span className="portal-pay-state">Pago: <PaymentStatusBadge value={p.status} /></span>}</div>
      <OnlineEnrollmentView data={data} mode="portal" onChanged={reload} action={action} hide={['summary', 'schedule']} />
    </section>

    <ProfileSection data={data} ctx={ctx} />
  </div>;
}

function TodayCard({ data, ctx, color }: { data: PortalData; ctx?: PortalContext; color: (n: string) => { background: string; borderColor: string } }) {
  const today = ctx?.today ?? new Date().toISOString().slice(0, 10);
  const weekday = isoWeekday(today);
  const workDays = new Set((ctx?.slots ?? []).map(s => s.weekday));
  const classDays = workDays.size ? workDays : new Set([1, 2, 3, 4, 5]);
  // Si hoy no hay clases, se muestra el siguiente día lectivo de la semana.
  let show = weekday, label = 'Hoy';
  if (!classDays.has(weekday) || !data.schedule.some(b => b.weekday === weekday)) {
    const nextDay = [1, 2, 3, 4, 5, 6, 7].map(n => ((weekday - 1 + n) % 7) + 1).find(d => data.schedule.some(b => b.weekday === d));
    if (nextDay) { show = nextDay; label = `Próximo día de clases: ${dayNames[nextDay - 1].toLowerCase()}`; }
  }
  const blocks = data.schedule.filter(b => b.weekday === show).sort((a, b) => a.start_time.localeCompare(b.start_time));
  return <section className="panel portal-card">
    <h2><Clock size={18} />{label === 'Hoy' ? `Hoy, ${formatDate(today)}` : label}</h2>
    {blocks.length ? <ul className="portal-today">{blocks.map(b => <li key={b.id} style={{ borderLeftColor: color(b.course_name).borderColor }}>
      <span className="portal-time">{hhmm(b.start_time)}<small>{hhmm(b.end_time)}</small></span>
      <span><b>{b.course_name}</b><small>{b.staff_name}</small></span>
    </li>)}</ul> : <p className="muted">Aún no tiene clases programadas. Complete los pasos de su matrícula para ver su horario.</p>}
  </section>;
}

// Franjas del turno (clases y recreos) para armar la cuadrícula; sin plan semanal, se usan los bloques.
function gridRows(slots: PortalSlot[], schedule: Block[]) {
  const map = new Map<string, PortalSlot['kind']>();
  for (const s of slots) map.set(`${s.start_time}|${s.end_time}`, s.kind);
  if (!map.size) for (const b of schedule) map.set(`${b.start_time}|${b.end_time}`, 'Clase');
  return [...map.entries()].sort(([a], [b]) => a.localeCompare(b)).map(([k, kind]) => { const [start, end] = k.split('|'); return { start, end, kind }; });
}

function ScheduleSection({ data, ctx, color, confirmed }: { data: PortalData; ctx?: PortalContext; color: (n: string) => { background: string; borderColor: string }; confirmed: boolean }) {
  const [view, setView] = useState<'semana' | 'lista'>('semana');
  const e = data.enrollment;
  const slotDays = [...new Set((ctx?.slots ?? []).map(s => s.weekday))];
  const days = (slotDays.length ? slotDays : [1, 2, 3, 4, 5]).sort();
  const rows = gridRows(ctx?.slots ?? [], data.schedule);
  const today = ctx?.today ? isoWeekday(ctx.today) : 0;
  const [mobileDay, setMobileDay] = useState(days.includes(today) ? today : days[0]);
  const recesses = rows.filter(r => r.kind === 'Recreo');
  // Un bloque de 2 horas ocupa dos franjas consecutivas: se dibuja una vez con rowSpan.
  const cell = (day: number, start: string, end: string) => data.schedule.find(b => b.weekday === day && b.start_time < `${end}` && b.end_time > `${start}`);
  const span = (b: Block, fromIndex: number) => { let n = 0; for (let i = fromIndex; i < rows.length && rows[i].start < b.end_time; i++) if (rows[i].kind === 'Clase') n++; else break; return Math.max(1, n); };
  return <section id="portal-horario" className="panel school-panel portal-schedule">
    <div className="portal-section-head">
      <div><h2><CalendarDays size={20} />Mi horario</h2><p className="muted print-only-context">{e.student_name} · {e.student_code} · {e.grade_name} · Sección {e.section_name}{data.shift ? ` · Turno ${data.shift.name}` : ''} · Año {e.year_number}</p></div>
      {data.schedule.length > 0 && <div className="portal-view-toggle no-print" role="group" aria-label="Vista del horario">
        <button type="button" className={view === 'semana' ? 'active' : ''} aria-pressed={view === 'semana'} onClick={() => setView('semana')}><LayoutGrid size={15} />Semana</button>
        <button type="button" className={view === 'lista' ? 'active' : ''} aria-pressed={view === 'lista'} onClick={() => setView('lista')}><List size={15} />Lista</button>
      </div>}
    </div>
    {!data.schedule.length ? <div className="portal-empty"><CalendarDays size={28} /><b>Su horario aparecerá aquí</b><span>{confirmed ? 'Elija su turno e inscriba sus cursos en «Matrícula en línea».' : 'Primero debe confirmarse el pago de su matrícula.'}</span></div>
      : view === 'semana' ? <>
      {/* En celulares la semana completa no cabe: se muestra un día a la vez. */}
      <div className="portal-day-view no-print">
        <div className="portal-day-tabs" role="tablist" aria-label="Día del horario">{days.map(d => <button key={d} type="button" role="tab" aria-selected={mobileDay === d} className={mobileDay === d ? 'active' : ''} onClick={() => setMobileDay(d)}>{dayNames[d - 1].slice(0, 3)}{d === today && <small>Hoy</small>}</button>)}</div>
        <ul className="portal-day-list">{[...data.schedule.filter(b => b.weekday === mobileDay).map(b => ({ key: b.id, start: b.start_time, b })), ...recesses.map(r => ({ key: `r-${r.start}`, start: r.start, b: null as Block | null, end: r.end }))].sort((a, b) => a.start.localeCompare(b.start)).map(item => item.b
          ? <li key={item.key} style={{ background: color(item.b.course_name).background, borderLeftColor: color(item.b.course_name).borderColor }}><span className="portal-time">{hhmm(item.b.start_time)}<small>{hhmm(item.b.end_time)}</small></span><span><b>{item.b.course_name}</b><small>{item.b.staff_name}</small></span></li>
          : <li key={item.key} className="recess"><span className="portal-time">{hhmm(item.start)}</span><span><b>Recreo</b></span></li>)}</ul>
      </div>
      <div className="table-wrap portal-grid-wrap"><table className="portal-grid">
        <caption className="sr-only">Horario semanal de {e.student_name}</caption>
        <thead><tr><th scope="col">Hora</th>{days.map(d => <th scope="col" key={d} className={d === today ? 'today' : ''}>{dayNames[d - 1]}{d === today && <small>Hoy</small>}</th>)}</tr></thead>
        <tbody>{rows.map((r, i) => r.kind === 'Recreo'
          ? <tr key={r.start} className="recess"><th scope="row">{hhmm(r.start)}–{hhmm(r.end)}</th><td colSpan={days.length}>Recreo</td></tr>
          : <tr key={r.start}><th scope="row">{hhmm(r.start)}–{hhmm(r.end)}</th>{days.map(d => {
            const b = cell(d, r.start, r.end);
            if (b && b.start_time < r.start) return null; // continúa desde la franja anterior
            if (!b) return <td key={d} className={`free${d === today ? ' today' : ''}`}>—</td>;
            const c = color(b.course_name);
            return <td key={d} rowSpan={span(b, i)} className={d === today ? 'today' : ''}><div className="portal-slot" style={{ background: c.background, borderLeftColor: c.borderColor }}><b>{b.course_name}</b><small>{b.staff_name}</small><small>{hhmm(b.start_time)}–{hhmm(b.end_time)}</small></div></td>;
          })}</tr>)}</tbody>
      </table></div></>
      : <div className="table-wrap"><table><thead><tr><th>Día</th><th>Horario</th><th>Curso</th><th>Docente</th></tr></thead><tbody>
        {[...data.schedule].sort((a, b) => a.weekday - b.weekday || a.start_time.localeCompare(b.start_time)).map(b => <tr key={b.id}><td>{dayNames[b.weekday - 1]}</td><td>{hhmm(b.start_time)}–{hhmm(b.end_time)}</td><td><span className="portal-dot" style={{ background: color(b.course_name).borderColor }} />{b.course_name}</td><td>{b.staff_name}</td></tr>)}
      </tbody></table></div>}
    {confirmed && e.status === 'Activo' && <div className="portal-downloads no-print">
      <ExportButtons kind="my-schedule" />
      {data.schedule.length > 0 && <button type="button" className="btn secondary" onClick={() => window.print()}><Printer size={15} />Imprimir horario</button>}
    </div>}
  </section>;
}

function ProfileSection({ data, ctx }: { data: PortalData; ctx?: PortalContext }) {
  const s = ctx?.student, e = data.enrollment;
  const address = [s?.address, s?.district, s?.province, s?.department].filter(Boolean).join(', ');
  return <section id="portal-ficha" className="panel school-panel no-print">
    <div className="portal-section-head"><h2><User size={20} />Mi ficha</h2><span className="muted">Si algún dato no es correcto, comuníquelo a Secretaría.</span></div>
    <div className="portal-profile">
      <dl className="detail-grid">
        <div><dt>Apellidos y nombres</dt><dd>{s ? `${s.last_name}, ${s.first_name}` : e.student_name}</dd></div>
        <div><dt>Código del estudiante</dt><dd>{e.student_code}</dd></div>
        {s && <div><dt>Documento</dt><dd>{s.document_type === 'Código' ? 'Código del estudiante' : s.document_type === 'DNI' ? `DNI ${s.document_number ?? ''}` : s.document_number}</dd></div>}
        {s?.birth_date && <div><dt>Fecha de nacimiento</dt><dd>{new Date(`${s.birth_date}T12:00:00`).toLocaleDateString('es-PE', { day: 'numeric', month: 'long', year: 'numeric' })}</dd></div>}
        <div><dt>Matrícula</dt><dd>{e.number} · {e.status}</dd></div>
        <div><dt>Fecha de matrícula</dt><dd>{e.enrollment_date}</dd></div>
        {address && <div><dt>Dirección</dt><dd>{address}</dd></div>}
      </dl>
      <div>
        <h3><Users size={16} />Apoderados</h3>
        {ctx?.guardians.length ? <ul className="portal-guardians">{ctx.guardians.map(g => <li key={g.name}>
          <b>{g.name}</b>{g.is_primary && <span className="portal-code">Principal</span>}
          <small>{g.relationship}{g.phone ? ` · ${g.phone}` : ''}{g.email ? ` · ${g.email}` : ''}</small>
        </li>)}</ul> : <p className="muted">Sin apoderados registrados.</p>}
      </div>
    </div>
  </section>;
}
