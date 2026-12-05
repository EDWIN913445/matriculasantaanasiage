import { useAccess } from '../../context/AccessContext';
import type { Plan } from './YearPlan';
import { useState } from 'react';
import { Field, Empty, FormModal, Loading } from '../../components/ui';
import { useDemo } from '../../context/DemoContext';
import { Feedback, Panel, useAction, useCatalogs, useRemote } from '../../components/school/Shared';
import { schoolApi } from '../../services/schoolApi';
import { YearSelect } from './AdministrationPages';
import type { ScheduleBlock } from '../../types/administration';
import type { ScheduleCourse, ScheduleLinks } from '../../types/online';

const days = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
export function Schedule() {
  const {user}=useAccess();const editable=!!user?.permissions.includes('admin');
  const { selectedYearId, readOnlyYear } = useDemo();const catalogs = useCatalogs();
  const [grade,setGrade]=useState(''),[shift,setShift]=useState('');
  const [teacher, setTeacher] = useState(''), [section, setSection] = useState(''), [editing, setEditing] = useState<ScheduleBlock | null>(null);
  const selectedYear = selectedYearId;
  const options = useRemote(() => schoolApi<{ staff: { id: string; name: string; status_name: string }[]; areas: { section_id: string; area_name: string }[]; courses: ScheduleCourse[] }>('schedule-catalogs'), []);
  const list = useRemote(() => selectedYear ? schoolApi<ScheduleBlock[]>('schedule', { year_id: selectedYear, staff_id: teacher, section_id: section, grade_id:grade, shift_id:shift }) : Promise.resolve([]), [selectedYear, teacher, section, grade, shift]);
  const plan=useRemote(()=>selectedYear?schoolApi<Plan>('year-plan',{year_id:selectedYear}):Promise.resolve(null),[selectedYear]);
  const action = useAction();
  const sections = catalogs.data?.sections || [], grades = catalogs.data?.grades || [];
  const courses = options.data?.courses || [];
  // Al cambiar de sección se propone su primer curso activo; sin cursos se usa el área (filas antiguas).
  const courseFor = (sectionId: string) => { const c = courses.find(c => c.section_id === sectionId && c.status === 'Activo'); return c ? { course_id: c.id, area_name: c.course_name } : { course_id: '', area_name: options.data?.areas.find(a => a.section_id === sectionId)?.area_name || '' }; };
  const newBlock = () => { if(readOnlyYear)return; const s = sections.find(s => s.id === section) || sections[0]; setEditing({ id: '', year_id: selectedYear, staff_id: teacher || options.data?.staff.find(s => s.status_name === 'Activo')?.id || '', section_id: s?.id || '', grade_id: s?.grade_id || '', ...courseFor(s?.id || ''), weekday: 1, start_time: '08:00', end_time: '08:45' }); };
  const linkArea = (sectionId: string, area: string) => ({ area_name: area, course_id: courses.find(c => c.section_id === sectionId && c.course_name === area && c.status === 'Activo')?.id || '' });
  const persist = (b: ScheduleBlock, remove = false) => {if(readOnlyYear)return;return action.execute(async () => { await schoolApi('schedule', b.id ? { id: b.id } : {}, { ...b, ...(remove ? { action: 'delete' } : {}) }, b.id ? 'PATCH' : 'POST'); setEditing(null); list.reload(); action.setNotice(remove ? 'Bloque eliminado.' : 'Bloque guardado.'); });};
  const patch = (p: Partial<ScheduleBlock>) => { if (editing) setEditing({ ...editing, ...p }); };
  return <><Feedback error={action.error || list.error || options.error || catalogs.error} notice={action.notice} /><Panel>
    <h2>Horario del personal</h2><div className="form-grid three"><YearSelect /><Field label="Filtrar por turno"><select value={shift} onChange={e=>setShift(e.target.value)}><option value="">Todos los turnos</option>{plan.data?.shifts.map(t=><option key={t.id} value={t.id}>{t.name}</option>)}</select></Field><Field label="Filtrar por grado"><select value={grade} onChange={e=>{setGrade(e.target.value);setSection('');}}><option value="">Todos los grados</option>{grades.map(g=><option key={g.id} value={g.id}>{g.grade_name}</option>)}</select></Field><Field label="Consultar por docente"><select value={teacher} onChange={e => setTeacher(e.target.value)}><option value="">Todos los docentes</option>{options.data?.staff.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</select></Field><Field label="Consultar por sección"><select value={section} onChange={e => setSection(e.target.value)}><option value="">Todas las secciones</option>{sections.filter(s=>!grade||s.grade_id===grade).map(s => <option key={s.id} value={s.id}>{grades.find(g => g.id === s.grade_id)?.grade_name} · {s.section_name}</option>)}</select></Field></div>
    {editable&&!readOnlyYear&&<button className="btn primary" disabled={!selectedYear || !options.data || action.busy} onClick={newBlock}>Crear bloque</button>}
    <p className="muted">El rango se valida con el turno vinculado a la sección en Grados y secciones.</p>
    {list.loading ? <Loading /> : <><WeeklyGrid blocks={list.data||[]} plan={plan.data} shift={shift}/><div className="schedule-days">{days.map((day, i) => <section key={day}><h3>{day}</h3>{list.data?.filter(b => Number(b.weekday) === i + 1).map(b => <article key={b.id} className="schedule-block"><b>{b.start_time.slice(0, 5)}–{b.end_time.slice(0, 5)} · {b.area_name}</b><p>{b.staff_name}</p><p>{b.grade_name} · Sección {b.section_name}</p>{editable&&!readOnlyYear&&<div className="school-inline"><button className="btn secondary" onClick={() => setEditing({ ...b })}>Editar bloque</button><button className="btn secondary" disabled={action.busy} onClick={() => { if (window.confirm('¿Eliminar este bloque horario?')) persist(b, true); }}>Eliminar bloque</button></div>}</article>)}{!list.data?.some(b => Number(b.weekday) === i + 1) && <Empty title="Sin bloques" detail="" />}</section>)}</div></>}
  </Panel>{editable&&selectedYear&&<ScheduleLinksReport year={selectedYear} revision={list.data}/>}<FormModal open={!!editing&&!readOnlyYear} title={editing?.id ? 'Editar bloque horario' : 'Crear bloque horario'} onClose={() => setEditing(null)} onSubmit={e => { e.preventDefault(); if (editing&&!readOnlyYear) persist(editing); }} width="wide"><Feedback error={action.error} />{editing && <fieldset className="school-fieldset" disabled={action.busy||readOnlyYear}><div className="form-grid">
    <Field label="Docente"><select required value={editing.staff_id} onChange={e => patch({ staff_id: e.target.value })}>{options.data?.staff.filter(s => s.status_name === 'Activo' || s.id === editing.staff_id).map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</select></Field>
    <Field label="Grado"><select required value={editing.grade_id} onChange={e => { const s = sections.find(s => s.grade_id === e.target.value); patch({ grade_id: e.target.value, section_id: s?.id || '', ...courseFor(s?.id || '') }); }}>{grades.map(g => <option key={g.id} value={g.id}>{g.grade_name}</option>)}</select></Field>
    <Field label="Sección"><select required value={editing.section_id} onChange={e => patch({ section_id: e.target.value, ...courseFor(e.target.value) })}>{sections.filter(s => s.grade_id === editing.grade_id).map(s => <option key={s.id} value={s.id}>{s.section_name}</option>)}</select></Field>
    <Field label="Curso" hint="Las horas pedagógicas del curso limitan los bloques semanales."><select required value={editing.course_id || ''} onChange={e => { const c = courses.find(c => c.id === e.target.value); patch(c ? { course_id: c.id, area_name: c.course_name } : { course_id: '', area_name: '' }); }}><option value="">Seleccione un curso identificado</option>{courses.filter(c => c.section_id === editing.section_id && (c.status === 'Activo' || c.id === editing.course_id)).map(c => <option key={c.id} value={c.id}>{c.course_name} · {c.hours} h{c.status !== 'Activo' ? ' · Inactivo' : ''}</option>)}</select></Field>
    <Field label="Área"><select required value={editing.area_name} onChange={e => patch(linkArea(editing.section_id, e.target.value))}><option value="">Seleccionar área</option>{Array.from(new Set(options.data?.areas.filter(a => a.section_id === editing.section_id).map(a => a.area_name))).map(a => <option key={a}>{a}</option>)}</select></Field>
    <Field label="Día"><select value={editing.weekday} onChange={e => patch({ weekday: +e.target.value })}>{days.map((d, i) => <option key={d} value={i + 1}>{d}</option>)}</select></Field><Field label="Hora de inicio"><input required type="time" value={editing.start_time.slice(0, 5)} onChange={e => patch({ start_time: e.target.value })} /></Field><Field label="Hora de fin"><input required type="time" value={editing.end_time.slice(0, 5)} onChange={e => patch({ end_time: e.target.value })} /></Field>
  </div></fieldset>}</FormModal></>;
}

// Fase 6: bloques antiguos sin curso vinculado y cobertura de horas pedagógicas por curso.
function ScheduleLinksReport({year,revision}:{year:string;revision:unknown}){
 const report=useRemote(()=>schoolApi<ScheduleLinks>('schedule-links',{year_id:year}),[year,revision]);
 const pending=report.data?.coverage.filter(c=>c.status==='Activo'&&c.programmed_minutes!==c.required_minutes)||[];
 const registered=report.data?.coverage.filter(c=>c.registrations>0)||[];
 return <Panel><h2>Vínculo horario–curso</h2><Feedback error={report.error}/>{report.loading?<Loading/>:report.data&&<>
  <p className="muted">Hora pedagógica: {report.data.pedagogical_minutes} min. Bloques sin curso: {report.data.unlinked.length}. Cursos activos con horas incompletas o excedidas: {pending.length}. Cursos sin código institucional: {report.data.uncoded.length}.</p>
  {report.data.uncoded.length>0&&<div className="table-wrap"><table><caption>Cursos sin código institucional único (RN10): asigne un código en Administración → Grados</caption><thead><tr><th>Curso</th><th>Código anterior</th><th>Ofertas</th><th>Estado</th></tr></thead><tbody>{report.data.uncoded.map(c=><tr key={c.id}><td>{c.course_name}</td><td>{c.legacy_code || 'ninguno'}</td><td>{c.offers}</td><td>{c.status}</td></tr>)}</tbody></table></div>}
  {report.data.unlinked.length>0&&<div className="table-wrap"><table><caption>Bloques sin curso vinculado (se conservan; edítelos para vincularlos)</caption><thead><tr><th>Grado / sección</th><th>Área</th><th>Día y hora</th><th>Docente</th><th>Motivo y candidatos</th></tr></thead><tbody>{report.data.unlinked.map(b=><tr key={b.id}><td>{b.grade_name} · {b.section_name}</td><td>{b.area_name}</td><td>{days[b.weekday-1]} {b.start_time.slice(0,5)}–{b.end_time.slice(0,5)}</td><td>{b.staff_name}</td><td>{b.reason}: {b.candidates.map(c=>`${c.course_name} (${c.code || c.id})`).join(", ") || "ninguno"}</td></tr>)}</tbody></table></div>}
  {pending.length>0&&<div className="table-wrap"><table><caption>Cobertura de horas pedagógicas</caption><thead><tr><th>Grado / sección</th><th>Curso</th><th>Programado</th><th>Requerido</th></tr></thead><tbody>{pending.map(c=><tr key={c.id}><td>{c.grade_name} · {c.section_name}</td><td>{c.course_name}</td><td>{c.programmed_minutes} min ({c.blocks} bloques)</td><td>{c.required_minutes} min ({c.hours} h)</td></tr>)}</tbody></table></div>}
  {registered.length>0&&<div className="table-wrap"><table><caption>Inscripciones activas por curso</caption><thead><tr><th>Grado / sección</th><th>Curso</th><th>Inscritos</th></tr></thead><tbody>{registered.map(c=><tr key={c.id}><td>{c.grade_name} · {c.section_name}</td><td>{c.course_name}</td><td>{c.registrations}</td></tr>)}</tbody></table></div>}
 </>}</Panel>;
}

function WeeklyGrid({blocks,plan,shift}:{blocks:ScheduleBlock[];plan:Plan|null;shift:string}){
 const slots=plan?.slots.filter(s=>!shift||s.shift_id===shift)||[];
 const times=Array.from(new Set([...slots.flatMap(s=>[s.start_time.slice(0,5),s.end_time.slice(0,5)]),...blocks.flatMap(b=>[b.start_time.slice(0,5),b.end_time.slice(0,5)])])).sort();
 const workdays=Array.from(new Set([...(plan?.work_days||[1,2,3,4,5]),...blocks.map(b=>Number(b.weekday))])).sort();
 const heights=times.slice(0,-1).map((t,i)=>Math.max(72,(Date.parse(`2000-01-01T${times[i+1]}`)-Date.parse(`2000-01-01T${t}`))/60000));
 const positions=[0];heights.forEach(h=>positions.push(positions[positions.length-1]+h));
 return <div className="table-wrap weekly-grid"><table><caption>Cuadrícula semanal · clases y recreos</caption><thead><tr><th>Franja horaria</th>{workdays.map(d=><th key={d}>{days[d-1]}</th>)}</tr></thead><tbody><tr><th className="timeline-axis"><div style={{height:positions.at(-1)}}>{times.slice(0,-1).map((t,i)=><div key={t} style={{top:positions[i],height:heights[i]}}>{t}–{times[i+1]}</div>)}</div></th>{workdays.map(d=>{
   const events=[...blocks.filter(b=>Number(b.weekday)===d).map(b=>({id:b.id,start:b.start_time.slice(0,5),end:b.end_time.slice(0,5),title:b.area_name,detail:[b.staff_name,`${b.grade_name} · ${b.section_name}`],recess:false})),...slots.filter(s=>Number(s.weekday)===d&&s.kind==='Recreo').map((s,i)=>({id:`recreo-${i}`,start:s.start_time.slice(0,5),end:s.end_time.slice(0,5),title:'Recreo',detail:[plan?.shifts.find(sh=>sh.id===s.shift_id)?.name],recess:true}))].sort((a,b)=>a.start.localeCompare(b.start));
   const lanes:string[]=[];const placed=events.map(e=>{let lane=lanes.findIndex(end=>end<=e.start);if(lane<0)lane=lanes.length;lanes[lane]=e.end;return {...e,lane};});
   return <td key={d} className="timeline-day"><div style={{height:positions.at(-1),minWidth:Math.max(155,lanes.length*135)}}>{heights.map((h,i)=><div className="timeline-line" key={i} style={{top:positions[i],height:h}}/>)}{placed.map(e=>{const top=positions[times.indexOf(e.start)],bottom=positions[times.indexOf(e.end)];return <article key={e.id} className={e.recess?'timeline-event schedule-break':'timeline-event weekly-lesson'} style={{top:top+2,height:bottom-top-4,left:`${e.lane*100/lanes.length}%`,width:`${100/lanes.length}%`}}><b>{e.title}</b>{e.detail.map((line,i)=><small key={i}>{line}</small>)}<small>{e.start}–{e.end}</small></article>;})}</div></td>;
 })}</tr></tbody></table>{!times.length&&<p>Sin franjas ni clases registradas para esta consulta.</p>}</div>;
}
