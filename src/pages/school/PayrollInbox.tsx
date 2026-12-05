import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useAccess } from '../../context/AccessContext';
import { useDemo } from '../../context/DemoContext';
import { Empty, Loading, PageHeader } from '../../components/ui';
import { Feedback, Pager, Panel, useAction, useRemote } from '../../components/school/Shared';
import { schoolApi } from '../../services/schoolApi';
import type { Page, Payroll } from '../../types/school';
import { PayrollPreview } from './ReportsPages';
export function PayrollInbox() {
  const { user, loading } = useAccess();
  if (loading) return <Loading />;
  if (!user?.permissions.includes('inbox.read')) return <><PageHeader title="Nóminas recibidas" /><Panel><p>La bandeja está reservada a su responsable. Inicie sesión con una cuenta receptora.</p><Link className="btn primary" to="/acceso">Mi sesión</Link></Panel></>;
  return <InboxContent />;
}
function InboxContent() {
  const {selectedYearId}=useDemo();const [page, setPage] = useState(1), [preview, setPreview] = useState<Payroll | null>(null);const action = useAction();
  const list = useRemote(() => schoolApi<Page<Payroll>>('payroll-inbox', { page }), [page, selectedYearId]);
  return <><PageHeader title="Nóminas recibidas" back description="Cada entrada corresponde a la versión exacta confirmada por el emisor." /><Feedback error={action.error || list.error} /><Panel>{list.loading ? <Loading /> : list.data && <><div className="table-wrap"><table><thead><tr><th>Año / grado / sección</th><th>Número</th><th>Versión / estado</th><th>Emisor / fecha</th><th>Consulta</th></tr></thead><tbody>{list.data.items.map(p => <tr key={p.id}><td>{p.year_number} · {p.grade_name} · {p.section_name}</td><td>{p.number}</td><td>{p.version} · {p.status}</td><td>{p.sender_name}<small>{p.sent_at}</small></td><td><button className="btn secondary" disabled={action.busy} onClick={() => action.execute(async () => setPreview(await schoolApi<Payroll>('payroll-inbox', { id: p.id })))}>Consultar versión recibida</button></td></tr>)}</tbody></table>{!list.data.items.length && <Empty title="Sin nóminas recibidas" />}</div><Pager result={list.data} onPage={setPage} /></>}</Panel><PayrollPreview preview={preview} onClose={() => setPreview(null)} /></>;
}
