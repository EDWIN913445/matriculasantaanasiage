import { useState } from 'react';
import { useAccess } from '../../context/AccessContext';
import { useDemo } from '../../context/DemoContext';
import { Empty, Field, FormModal, Loading, Modal, PageHeader, StatusBadge } from '../../components/ui';
import { Feedback, Pager, Panel, useAction, useRemote } from '../../components/school/Shared';
import { ExportButtons } from '../../components/school/ExportButtons';
import { OnlineEnrollmentView } from '../../components/school/OnlineEnrollmentView';
import { can } from '../../services/permissions';
import { schoolApi } from '../../services/schoolApi';
import type { Page } from '../../types/school';
import type { OnlineEnrollment, PaymentDetail, PaymentMethod, PaymentRow } from '../../types/online';

// Pagos de matrícula por QR (Fase 3). Secretaría registra el método y el código informados por el
// apoderado; solo el personal con "payments.confirm" confirma o anula tras verificar la operación.
export function PaymentsPage() {
  const { user } = useAccess();
  const { selectedYearId, readOnlyYear } = useDemo();
  const canWrite = can(user, 'enrollments.write') && !readOnlyYear, canConfirm = can(user, 'payments.confirm') && !readOnlyYear;
  const [filter, setFilter] = useState({ status: '', registered: '', search: '' }), [page, setPage] = useState(1);
  const list = useRemote(() => selectedYearId ? schoolApi<Page<PaymentRow>>('payments', { year_id: selectedYearId, ...filter, page }) : Promise.resolve(null), [selectedYearId, filter, page]);
  const action = useAction();
  const [detailId, setDetailId] = useState(''), [register, setRegister] = useState<{ enrollment_id: string; method: PaymentMethod; operation_code: string } | null>(null);
  const [onlineId, setOnlineId] = useState(''), [reason, setReason] = useState('');
  const detail = useRemote(() => detailId ? schoolApi<PaymentDetail>('payments', { enrollment_id: detailId }) : Promise.resolve(null), [detailId]);
  const onlineAction = useAction();
  const online = useRemote(() => onlineId ? schoolApi<OnlineEnrollment>('enrollment-online', { enrollment_id: onlineId }) : Promise.resolve(null), [onlineId]);
  const setF = (p: Partial<typeof filter>) => { setFilter({ ...filter, ...p }); setPage(1); };
  const decide = (enrollment_id: string, act: 'confirm' | 'annul') => action.execute(async () => {
    await schoolApi('payment-confirm', {}, { enrollment_id, action: act, ...(act === 'annul' ? { reason } : {}) });
    setReason(''); detail.reload(); list.reload();
    action.setNotice(act === 'confirm' ? 'Pago confirmado.' : 'Confirmación anulada; el pago vuelve a PENDIENTE.');
  });
  const saveRegister = () => action.execute(async () => {
    if (!register) return;
    await schoolApi('payments', {}, register);
    setRegister(null); list.reload(); action.setNotice('Operación registrada. Pendiente de confirmación.');
  });
  return <>
    <PageHeader title="Pagos de matrícula" eyebrow="Matrícula" back description="Pagos por QR institucional (Yape/Plin) con confirmación manual del personal autorizado." />
    <Feedback error={action.error || list.error} notice={action.notice} />
    <Panel>
      <div className="form-grid three">
        <Field label="Estado"><select value={filter.status} onChange={e => setF({ status: e.target.value })}><option value="">Todos</option><option>PENDIENTE</option><option>CONFIRMADO</option></select></Field>
        <Field label="Operación"><select value={filter.registered} onChange={e => setF({ registered: e.target.value })}><option value="">Todas</option><option value="1">Con código registrado</option><option value="0">Sin código</option></select></Field>
        <Field label="Buscar estudiante, código, matrícula u operación"><input value={filter.search} onChange={e => setF({ search: e.target.value })} /></Field>
      </div>
      <ExportButtons kind="payments" query={{ year_id: selectedYearId, ...filter }} csv />
      {list.loading ? <Loading /> : list.data?.items.length ? <>
        <div className="table-wrap"><table><thead><tr><th>Estudiante</th><th>Matrícula</th><th>Grado / sección</th><th>Método y operación</th><th>Importe</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
          {list.data.items.map(p => <tr key={p.id}>
            <td>{p.student_name}<br /><small>{p.student_code}</small></td><td>{p.enrollment_number}<br /><small>{p.enrollment_status}</small></td><td>{p.grade_name} · {p.section_name}</td>
            <td>{p.operation_code ? `${p.method} · ${p.operation_code}` : '—'}</td><td>{p.amount ? `S/ ${p.amount}` : '—'}</td><td><StatusBadge value={p.status} /></td>
            <td><div className="school-inline">
              <button className="btn secondary" onClick={() => { setReason(''); setDetailId(p.enrollment_id); }}>Detalle</button>
              {canWrite && p.status === 'PENDIENTE' && <button className="btn secondary" onClick={() => setRegister({ enrollment_id: p.enrollment_id, method: (p.method as PaymentMethod) || 'Yape', operation_code: p.operation_code || '' })}>{p.operation_code ? 'Corregir operación' : 'Registrar operación'}</button>}
              {canWrite && p.status === 'CONFIRMADO' && <button className="btn secondary" onClick={() => { onlineAction.setNotice(''); onlineAction.setError(''); setOnlineId(p.enrollment_id); }}>Turno y cursos</button>}
            </div></td>
          </tr>)}
        </tbody></table></div>
        <Pager result={list.data} onPage={setPage} />
      </> : <Empty detail="No hay pagos para los filtros elegidos." />}
    </Panel>

    <FormModal open={!!register} title="Registrar operación de pago" onClose={() => setRegister(null)} onSubmit={e => { e.preventDefault(); saveRegister(); }}>
      <Feedback error={action.error} />
      {register && <fieldset className="school-fieldset" disabled={action.busy}><div className="form-grid">
        <Field label="Método"><select value={register.method} onChange={e => setRegister({ ...register, method: e.target.value as PaymentMethod })}><option>Yape</option><option>Plin</option></select></Field>
        <Field label="Código de operación" hint="Entre 4 y 40 letras, números o guiones; no se repite entre pagos."><input required minLength={4} maxLength={40} pattern="[A-Za-z0-9\-]{4,40}" value={register.operation_code} onChange={e => setRegister({ ...register, operation_code: e.target.value })} /></Field>
      </div><p className="muted">El importe se toma de la configuración del año. El pago queda PENDIENTE hasta su confirmación.</p></fieldset>}
    </FormModal>

    <Modal open={!!detailId} title="Detalle del pago" onClose={() => setDetailId('')} width="wide">
      <div className="modal-body">
        <Feedback error={action.error || detail.error} />
        {detail.loading ? <Loading /> : detail.data ? <>
          <dl className="detail-grid">
            <div><dt>Estudiante</dt><dd>{detail.data.student_name} · {detail.data.student_code}</dd></div>
            <div><dt>Matrícula</dt><dd>{detail.data.enrollment_number} · {detail.data.grade_name} · {detail.data.section_name}</dd></div>
            <div><dt>Estado</dt><dd><StatusBadge value={detail.data.status} /></dd></div>
            <div><dt>Operación</dt><dd>{detail.data.operation_code ? `${detail.data.method} · ${detail.data.operation_code} · S/ ${detail.data.amount}` : 'Sin registrar'}</dd></div>
            <div><dt>Registrado por</dt><dd>{detail.data.registered_by_name || '—'} {detail.data.registered_at || ''}</dd></div>
            <div><dt>Confirmado por</dt><dd>{detail.data.confirmed_by_name || '—'} {detail.data.confirmed_at || ''}</dd></div>
          </dl>
          <h3>Bitácora del pago</h3>
          <div className="table-wrap"><table><thead><tr><th>Fecha</th><th>Acción</th><th>Usuario</th><th>Detalle</th></tr></thead><tbody>
            {[...detail.data.events, ...(detail.data.attempts || [])].sort((a,b)=>a.occurred_at.localeCompare(b.occurred_at)).map((ev, i) => <tr key={i}><td>{ev.occurred_at}</td><td>{ev.action} · {ev.result || 'EXITO'}</td><td>{ev.actor_name || 'Sistema'}</td><td>{ev.detail}</td></tr>)}
          </tbody></table></div>
          {canConfirm && detail.data.status === 'PENDIENTE' && detail.data.operation_code && <button className="btn primary" disabled={action.busy} onClick={() => decide(detail.data!.enrollment_id, 'confirm')}>Confirmar pago verificado</button>}
          {canConfirm && detail.data.status === 'CONFIRMADO' && <div className="form-grid"><Field label="Motivo de la anulación" required><input maxLength={500} value={reason} onChange={e => setReason(e.target.value)} /></Field><div className="school-inline"><button className="btn danger" disabled={action.busy || !reason.trim()} onClick={() => decide(detail.data!.enrollment_id, 'annul')}>Anular confirmación</button></div></div>}
        </> : <Empty />}
      </div>
    </Modal>

    <Modal open={!!onlineId} title="Turno y cursos del estudiante" onClose={() => { setOnlineId(''); list.reload(); }} width="wide">
      <div className="modal-body">
        <Feedback error={online.error || onlineAction.error} notice={onlineAction.notice} />
        {online.loading ? <Loading /> : online.data && <OnlineEnrollmentView data={online.data} mode="staff" onChanged={online.reload} action={onlineAction} />}
      </div>
    </Modal>
  </>;
}
