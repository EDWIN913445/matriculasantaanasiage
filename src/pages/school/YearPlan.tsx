import { useState } from 'react';
import { Field, Loading } from '../../components/ui';
import { Feedback, Panel, useAction, useRemote } from '../../components/school/Shared';
import { useDemo } from '../../context/DemoContext';
import { schoolApi } from '../../services/schoolApi';
import { YearSelect } from './AdministrationPages';
export interface TimeSlot { id?:string; shift_id:string; weekday:number; kind:'Clase'|'Recreo'; start_time:string; end_time:string }
export interface Plan { work_days:number[]; pedagogical_minutes:number; slots:TimeSlot[]; shifts:{id:string;name:string;start_time:string;end_time:string}[] }
export function YearPlan(){
 const {selectedYearId,readOnlyYear}=useDemo();
 return <Panel><h2>Días laborables y franjas por turno</h2><YearSelect />{selectedYearId&&<PlanEditor key={selectedYearId} year={selectedYearId} readOnly={readOnlyYear}/>}</Panel>;
}
const weekdays=['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'];
function PlanEditor({year,readOnly}:{year:string;readOnly:boolean}){
 const remote=useRemote(()=>schoolApi<Plan>('year-plan',{year_id:year}),[year]),action=useAction();
 const [draft,setDraft]=useState<Plan|null>(null);const value=draft||remote.data;
 if(!value)return <><Feedback error={remote.error}/><Loading/></>;
 const patch=(v:Partial<Plan>)=>setDraft({...value,...v});
 const minutes=value.slots.filter(s=>s.kind==='Clase').reduce((n,s)=>n+(Number(s.end_time.slice(0,2))*60+Number(s.end_time.slice(3,5)))-(Number(s.start_time.slice(0,2))*60+Number(s.start_time.slice(3,5))),0);
 return <><Feedback error={action.error||remote.error} notice={action.notice}/><fieldset disabled={readOnly} className="school-fieldset"><div className="school-inline">{weekdays.map((d,i)=><label className="check-field" key={d}><input type="checkbox" checked={value.work_days.includes(i+1)} onChange={e=>patch({work_days:e.target.checked?[...value.work_days,i+1].sort():value.work_days.filter(n=>n!==i+1)})}/>{d}</label>)}</div><Field label="Minutos por hora pedagógica"><input type="number" min={15} max={120} value={value.pedagogical_minutes} onChange={e=>patch({pedagogical_minutes:+e.target.value})}/></Field><p><b>Total semanal: {(minutes/value.pedagogical_minutes).toFixed(2)} horas pedagógicas</b></p>
 <div className="table-wrap"><table><thead><tr><th>Día</th><th>Turno</th><th>Tipo</th><th>Inicio</th><th>Fin</th>{!readOnly&&<th>Acción</th>}</tr></thead><tbody>{value.slots.map((s,i)=>{const edit=(v:Partial<TimeSlot>)=>patch({slots:value.slots.map((old,n)=>n===i?{...old,...v}:old)});return <tr key={i}><td><select aria-label={`Día franja ${i+1}`} value={s.weekday} onChange={e=>edit({weekday:+e.target.value})}>{value.work_days.map(d=><option key={d} value={d}>{weekdays[d-1]}</option>)}</select></td><td><select aria-label={`Turno franja ${i+1}`} value={s.shift_id} onChange={e=>edit({shift_id:e.target.value})}>{value.shifts.map(t=><option key={t.id} value={t.id}>{t.name}</option>)}</select></td><td><select aria-label={`Tipo franja ${i+1}`} value={s.kind} onChange={e=>edit({kind:e.target.value as TimeSlot['kind']})}><option>Clase</option><option>Recreo</option></select></td><td><input aria-label={`Inicio franja ${i+1}`} type="time" value={s.start_time.slice(0,5)} onChange={e=>edit({start_time:e.target.value})}/></td><td><input aria-label={`Fin franja ${i+1}`} type="time" value={s.end_time.slice(0,5)} onChange={e=>edit({end_time:e.target.value})}/></td>{!readOnly&&<td><button className="btn secondary" onClick={()=>patch({slots:value.slots.filter((_,n)=>n!==i)})}>Quitar franja</button></td>}</tr>;})}</tbody></table></div></fieldset>
 {!value.shifts.length&&<p>Registre primero un turno para este año.</p>}{!readOnly&&<div className="panel-actions"><button className="btn secondary" disabled={!value.shifts.length||!value.work_days.length} onClick={()=>patch({slots:[...value.slots,{shift_id:value.shifts[0].id,weekday:value.work_days[0],kind:'Clase',start_time:value.shifts[0].start_time.slice(0,5),end_time:value.shifts[0].end_time.slice(0,5)}]})}>Agregar franja</button><button className="btn secondary" disabled={!draft||action.busy} onClick={()=>setDraft(null)}>Cancelar franjas</button><button className="btn primary" disabled={!draft||action.busy} onClick={()=>action.execute(async()=>{await schoolApi('year-plan',{}, {...value,year_id:year});setDraft(null);remote.reload();action.setNotice('Calendario semanal guardado.');})}>Guardar calendario semanal</button></div>}</>;
}
