import { useState } from 'react';
import { ExportButtons } from '../../components/school/ExportButtons';
import { useDemo } from '../../context/DemoContext';
import { Empty, Field, FormModal, Loading, PageHeader } from '../../components/ui';
import { Feedback, Panel, useAction, useRemote } from '../../components/school/Shared';
import { schoolApi } from '../../services/schoolApi';
import type { Room, Shift, SpecialDate, SectionLinks } from '../../types/administration';

type Entry = Room | Shift | SpecialDate;
export function AdministrationCatalog({ kind }: { kind: 'rooms' | 'shifts' | 'special-dates' }) {
  const { data, selectedYearId, readOnlyYear } = useDemo();
  const [search, setSearch] = useState(''), [editing, setEditing] = useState<Entry | null>(null), [view, setView] = useState(false);
  const selectedYear = selectedYearId;
  const readOnly = kind !== 'rooms' && readOnlyYear;
  const list = useRemote(() => kind === 'rooms' || selectedYear ? schoolApi<Entry[]>(kind, { year_id: selectedYear, ...(kind==='rooms'?{search}:{}) }) : Promise.resolve([]), [kind, selectedYear, search]);
  const action = useAction();
  const title = kind === 'rooms' ? 'Ambientes' : kind === 'shifts' ? 'Registro de turnos' : 'Fechas especiales';
  const create = () => {
    if (readOnly) return;
    setView(false);
    setEditing(kind === 'rooms' ? { id: '', code: '', name: '', type: 'Aula', site_id: data?.institutions[0]?.id || '', capacity: 30, status: 'Activo', location: '', surface_m2: '', physical_condition: 'Bueno' } : kind === 'shifts' ? { id: '', year_id: selectedYear, name: '', start_time: '08:00', end_time: '13:00', status: 'Activo' } : { id: '', year_id: selectedYear, date: '', description: '', type: 'Actividad institucional', teaching: 0, status: 'Activo' });
  };
  const persist = (entry: Entry) => {if(readOnly)return;return action.execute(async () => { await schoolApi(kind, entry.id ? { id: entry.id } : {}, entry, entry.id ? 'PATCH' : 'POST'); setEditing(null); list.reload(); action.setNotice('Registro guardado.'); });};
  const filtered = list.data?.filter(e => JSON.stringify(e).toLocaleLowerCase().includes(search.toLocaleLowerCase())) || [];
  const room = editing && 'site_id' in editing ? editing : null, shift = editing && 'start_time' in editing ? editing : null, date = editing && 'teaching' in editing ? editing : null;
  const patch = (values: Partial<Entry>) => { if (editing) setEditing({ ...editing, ...values } as Entry); };
  return <>
    <PageHeader title={title} back description={kind === 'rooms' ? 'Catálogo por sede. Los ambientes inactivos conservan sus secciones vinculadas.' : kind === 'shifts' ? 'Turnos por año escolar y sus rangos horarios.' : 'Calendario local del periodo lectivo, compartido con Asistencia mensual.'} actions={<>{kind==='rooms'&&<ExportButtons kind="rooms" query={{search}} csv/>}<button className="btn secondary" onClick={()=>window.print()}>Imprimir listado</button>{!readOnly&&<button className="btn primary" disabled={!data || action.busy} onClick={create}>Registrar {kind === 'rooms' ? 'ambiente' : kind === 'shifts' ? 'turno' : 'fecha'}</button>}</>} />
    <Feedback error={action.error || list.error} notice={action.notice} />
    <Panel><div className="form-grid">
      {kind !== 'rooms' && <YearSelect />}
      <Field label="Buscar"><input value={search} onChange={e => setSearch(e.target.value)} placeholder="Buscar en el listado…" /></Field>
    </div>
      {list.loading ? <Loading /> : <div className="table-wrap"><table><thead><tr>{(kind === 'rooms' ? ['Código / nombre', 'Tipo / sede / ubicación', 'Superficie / condición', 'Capacidad', 'Estado / referencias'] : kind === 'shifts' ? ['Nombre', 'Inicio', 'Fin', 'Estado / referencias'] : ['Fecha', 'Descripción / tipo', 'Condición', 'Estado']).map(h => <th key={h}>{h}</th>)}<th>Acciones</th></tr></thead><tbody>{filtered.map(e => <tr key={e.id}>
        {'site_id' in e ? <><td>{e.code} · {e.name}</td><td>{e.type}<small>{e.site_name} · {e.location||'Sin ubicación registrada'}</small></td><td>{e.surface_m2?`${e.surface_m2} m²`:'Sin superficie registrada'}<small>{e.physical_condition||'Sin condición registrada'}</small></td><td>{e.capacity}</td><td>{e.status} · {e.references_count} secciones</td></> : 'start_time' in e ? <><td>{e.name}</td><td>{e.start_time}</td><td>{e.end_time}</td><td>{e.status} · {e.references_count} secciones</td></> : <><td>{e.date}</td><td>{e.description}<small>{e.type}</small></td><td>{Number(e.teaching) ? 'Lectiva' : 'No lectiva'}</td><td>{e.status}</td></>}
        <td><div className="school-inline"><button className="btn secondary" onClick={() => { setView(true); setEditing(e); }}>Consultar</button>{!readOnly&&<><button className="btn secondary" onClick={() => { setView(false); setEditing({ ...e }); }}>Editar</button><button className="btn secondary" disabled={action.busy || e.status !== 'Activo'} onClick={() => { if (window.confirm(`¿${kind === 'special-dates' ? 'Retirar la fecha' : 'Desactivar el registro'}? Se conservarán sus referencias.`)) persist({ ...e, status: kind === 'special-dates' ? 'Retirado' : 'Inactivo' }); }}>{kind === 'special-dates' ? 'Retirar' : 'Desactivar'}</button></>}</div></td>
      </tr>)}</tbody></table>{!filtered.length && <Empty />}</div>}
    </Panel>
    <FormModal open={!!editing} title={`${view ? 'Consultar' : editing?.id ? 'Editar' : 'Registrar'} · ${title}`} readOnly={view||readOnly} onClose={() => setEditing(null)} onSubmit={e => { e.preventDefault(); if (editing&&!readOnly) persist(editing); }}>
      <Feedback error={action.error} />
      <fieldset className="school-fieldset" disabled={view || readOnly || action.busy}><div className="form-grid">
        {room && <><Field label="Código" required><input required maxLength={40} value={room.code} onChange={e => patch({ code: e.target.value })} /></Field><Field label="Nombre" required><input required maxLength={100} value={room.name} onChange={e => patch({ name: e.target.value })} /></Field><Field label="Tipo" required><input required maxLength={80} value={room.type} onChange={e => patch({ type: e.target.value })} /></Field><Field label="Sede"><select value={room.site_id} onChange={e => patch({ site_id: e.target.value })}>{data?.institutions.map(i => <option key={i.id} value={i.id}>{i.name}</option>)}</select></Field><Field label="Ubicación dentro de la sede"><input maxLength={180} value={room.location||''} onChange={e=>patch({location:e.target.value})}/></Field><Field label="Superficie (m²)"><input type="number" min={0.01} max={1000000} step={0.01} value={room.surface_m2??''} onChange={e=>patch({surface_m2:e.target.value})}/></Field><Field label="Condición física"><select value={room.physical_condition||''} onChange={e=>patch({physical_condition:e.target.value})}><option value="">Sin registrar</option><option>Bueno</option><option>Regular</option><option>Malo</option></select></Field><Field label="Capacidad" required><input type="number" required min={1} max={10000} step={1} value={room.capacity} onChange={e => patch({ capacity: +e.target.value })} /></Field></>}
        {shift && <><Field label="Nombre" required><input required maxLength={80} value={shift.name} onChange={e => patch({ name: e.target.value })} /></Field><Field label="Hora de inicio" required><input type="time" required value={shift.start_time.slice(0, 5)} onChange={e => patch({ start_time: e.target.value })} /></Field><Field label="Hora de fin" required><input type="time" required value={shift.end_time.slice(0, 5)} onChange={e => patch({ end_time: e.target.value })} /></Field></>}
        {date && <><Field label="Fecha" required><input required type="date" min={data?.schoolYears.find(y => y.id === selectedYear)?.start} max={data?.schoolYears.find(y => y.id === selectedYear)?.end} value={date.date} onChange={e => patch({ date: e.target.value })} /></Field><Field label="Descripción" required><input required maxLength={180} value={date.description} onChange={e => patch({ description: e.target.value })} /></Field><Field label="Tipo" required><input required maxLength={80} value={date.type} onChange={e => patch({ type: e.target.value })} /></Field><Field label="Condición"><select value={Number(date.teaching)} onChange={e => patch({ teaching: +e.target.value })}><option value={0}>No lectiva</option><option value={1}>Lectiva</option></select></Field></>}
        {editing && <Field label="Estado"><select value={editing.status} onChange={e => patch({ status: e.target.value })}><option>Activo</option><option>{kind === 'special-dates' ? 'Retirado' : 'Inactivo'}</option></select></Field>}
      </div></fieldset>
    </FormModal>
  </>;
}
export function YearSelect({ value = '', onChange = () => {} }: { value?: string; onChange?: (v: string) => void } = {}) {
  const { data, selectedYearId, selectYear } = useDemo();
  return <Field label="Año escolar"><select value={selectedYearId || value} onChange={e => { selectYear(e.target.value); onChange(e.target.value); }}><option value="">Seleccionar año</option>{data?.schoolYears.map(y => <option key={y.id} value={y.id}>{y.year} · {y.status}</option>)}</select></Field>;
}
export function SectionCatalogLinks({ sectionId, initialYear = '', onSaved }: { sectionId: string; initialYear?: string; onSaved?: () => void }) {
  const { data, selectedYearId, readOnlyYear } = useDemo();const [draft, setDraft] = useState<{ room_id: string; shift_id: string } | null>(null);
  const selectedYear = selectedYearId || initialYear;
  const remote = useRemote(async () => {
    if (!selectedYear) return null;

    const [rooms, shifts, links] = await Promise.all([
      schoolApi<Room[]>('rooms'),
      schoolApi<Shift[]>('shifts', { year_id: selectedYear }),
      schoolApi<SectionLinks>('section-catalogs', { year_id: selectedYear }),
    ]);
    return { rooms, shifts, links };
  }, [selectedYear, sectionId]);
  const action = useAction(), current = remote.data;
  const linkedRoom = current?.links.rooms.find(r => r.section_id === sectionId), linkedShift = current?.links.shifts.find(s => s.section_id === sectionId);
  const value = draft || { room_id: linkedRoom?.room_id || '', shift_id: linkedShift?.shift_id || '' };
  return <div className="catalog-links"><h3>Aula y turno del catálogo</h3><p className="muted">Guarde primero los datos de una sección nueva. Los textos anteriores se conservan arriba.</p><Feedback error={action.error || remote.error} notice={action.notice} />
    <YearSelect value={selectedYear} onChange={() => setDraft(null)} />
    {!selectedYear && <p className="muted">Selecciona un año escolar para vincular el aula y el turno.</p>}
    {current && <><fieldset className="school-fieldset" disabled={readOnlyYear}><div className="form-grid"><Field label="Ambiente asignado"><select value={value.room_id} onChange={e => setDraft({ ...value, room_id: e.target.value })}><option value="">Conservar aula de texto, sin vínculo</option>{current.rooms.filter(r => r.status === 'Activo' || r.id === linkedRoom?.room_id).map(r => <option key={r.id} value={r.id}>{r.code} · {r.name} · {r.status} · {r.site_name}</option>)}</select></Field><Field label="Turno del año"><select value={value.shift_id} onChange={e => setDraft({ ...value, shift_id: e.target.value })}><option value="">Sin vínculo al catálogo</option>{current.shifts.filter(s => s.status === 'Activo' || s.id === linkedShift?.shift_id).map(s => <option key={s.id} value={s.id}>{s.name} · {s.start_time.slice(0, 5)}–{s.end_time.slice(0, 5)} · {s.status}</option>)}</select></Field></div></fieldset>
    <p>Guardado: {linkedRoom ? `${linkedRoom.code} · ${linkedRoom.name} (${linkedRoom.status})` : 'Aula de texto'} · {linkedShift ? `${linkedShift.name} (${linkedShift.status})` : 'Turno de texto'}</p>
    {!readOnlyYear&&<button type="button" className="btn secondary" disabled={action.busy || !data?.grades.some(g => g.sections.some(s => s.id === sectionId))} onClick={() => action.execute(async () => { await schoolApi('section-catalogs', {}, { year_id: selectedYear, section_id: sectionId, ...value }); setDraft(null); remote.reload(); onSaved?.(); action.setNotice('Aula y turno vinculados.'); })}>Guardar aula y turno</button>}</>}
  </div>;
}
