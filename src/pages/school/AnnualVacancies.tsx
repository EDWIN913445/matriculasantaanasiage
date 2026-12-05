import { useState } from 'react';
import { useDemo } from '../../context/DemoContext';
import { Empty, Loading, PageHeader } from '../../components/ui';
import { Feedback, Panel, useAction, useRemote } from '../../components/school/Shared';
import { schoolApi } from '../../services/schoolApi';
import { YearSelect } from './AdministrationPages';
type Vacancy={grade_id:string;grade_name:string;regular:number;special:number};
export function AnnualVacancies(){
 const {selectedYearId,readOnlyYear}=useDemo();
 return <><PageHeader title="Registro de vacantes" description="Planificación de vacantes regulares y NEE por año y grado." back/><Panel><YearSelect /></Panel>{selectedYearId?<VacancyEditor key={selectedYearId} year={selectedYearId} readOnly={readOnlyYear}/>:<Empty title="Registre un año escolar"/>}</>;
}
function VacancyEditor({year,readOnly}:{year:string;readOnly:boolean}){
 const remote=useRemote(()=>schoolApi<Vacancy[]>('vacancies',{year_id:year}),[year]),[draft,setDraft]=useState<Vacancy[]|null>(null),action=useAction();
 const items=draft||remote.data||[];const regular=items.reduce((n,v)=>n+Number(v.regular),0),special=items.reduce((n,v)=>n+Number(v.special),0);
 return <><Feedback error={remote.error||action.error} notice={action.notice}/><div className="vacancy-totals"><div><span>Vacantes regulares</span><b>{regular}</b></div><div><span>Vacantes NEE</span><b>{special}</b></div><div><span>Total</span><b>{regular+special}</b></div></div><Panel>{remote.loading?<Loading/>:<form onSubmit={e=>{e.preventDefault();if(readOnly)return;action.execute(async()=>{await schoolApi('vacancies',{}, {year_id:year,items});setDraft(null);remote.reload();action.setNotice('Vacantes guardadas.');});}}><div className="table-wrap"><table><thead><tr><th>Grado</th><th>Regulares</th><th>NEE</th><th>Subtotal</th></tr></thead><tbody>{items.map(v=><tr key={v.grade_id}><td>{v.grade_name}</td>{(['regular','special'] as const).map(k=><td key={k}><input aria-label={`${v.grade_name} ${k==='regular'?'regulares':'NEE'}`} className="table-input" type="number" readOnly={readOnly} required min={0} max={100000} step={1} value={v[k]} onChange={e=>setDraft(items.map(i=>i.grade_id===v.grade_id?{...i,[k]:Number(e.target.value)}:i))}/></td>)}<td>{Number(v.regular)+Number(v.special)}</td></tr>)}</tbody><tfoot><tr><td>Totales</td><td>{regular}</td><td>{special}</td><td>{regular+special}</td></tr></tfoot></table></div>{!readOnly&&<div className="panel-actions"><button type="button" className="btn secondary" disabled={!draft||action.busy} onClick={()=>setDraft(null)}>Cancelar</button><button className="btn primary" disabled={!draft||action.busy}>Guardar cambios</button></div>}</form>}</Panel></>;
}
