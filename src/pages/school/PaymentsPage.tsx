import { useState } from 'react';
import { useAccess } from '../../context/AccessContext';
import { useDemo } from '../../context/DemoContext';
import { Empty, Field, FormModal, Loading, Modal, PageHeader, PaymentStatusBadge } from '../../components/ui';
import { Feedback, Pager, Panel, useAction, useRemote } from '../../components/school/Shared';
import { ExportButtons } from '../../components/school/ExportButtons';
import { OnlineEnrollmentView } from '../../components/school/OnlineEnrollmentView';
import { PayerFields, PaymentQrCard } from '../../components/school/PaymentParts';
import { can } from '../../services/permissions';
import { channelLabel, initialPayer, payerPayload } from '../../services/payments';
import { schoolApi } from '../../services/schoolApi';
import type { Page } from '../../types/school';
import type { OnlineEnrollment, PayerDeclaration, PaymentDetail, PaymentMethod, PaymentRow, PaymentSettings, PaymentStatus } from '../../types/online';

type Register = { enrollment_id: string; method: PaymentMethod; operation_code: string; payer: PayerDeclaration | null };
type Verify = { verified_payer_name: string; verified_amount: string; verification_note: string };

// Pagos de matrícula por QR institucional. Secretaría (o el estudiante desde su portal) reporta el
// código de operación y quién pagó (dato DECLARADO); el personal con "payments.confirm" verifica la
// operación en la app o el estado de cuenta y anota lo VERIFICADO. Si se contrata una pasarela, sus
// notificaciones firmadas confirman el pago automáticamente y quedan en la bitácora.
export function PaymentsPage() {
  const { user } = useAccess();
  const { selectedYearId, readOnlyYear } = useDemo();
  const canWrite = can(user, 'enrollments.write') && !readOnlyYear, canConfirm = can(user, 'payments.confirm') && !readOnlyYear;
  const [filter, setFilter] = useState({ status: '', registered: '', verification: '', search: '' }), [page, setPage] = useState(1);
  const list = useRemote(() => selectedYearId ? schoolApi<Page<PaymentRow>>('payments', { year_id: selectedYearId, ...filter, page }) : Promise.resolve(null), [selectedYearId, filter, page]);
  const settings = useRemote(() => selectedYearId ? schoolApi<PaymentSettings>('payment-settings', { year_id: selectedYearId }) : Promise.resolve(null), [selectedYearId]);
  const action = useAction();
  const [detailId, setDetailId] = useState(''), [register, setRegister] = useState<Register | null>(null);
  const [onlineId, setOnlineId] = useState(''), [reason, setReason] = useState('');
  const [verify, setVerify] = useState<Verify | null>(null), [target, setTarget] = useState<PaymentStatus | ''>('');
  const detail = useRemote(() => detailId ? schoolApi<PaymentDetail>('payments', { enrollment_id: detailId }) : Promise.resolve(null), [detailId]);
  const registerDetail = useRemote(() => register ? schoolApi<PaymentDetail>('payments', { enrollment_id: register.enrollment_id }) : Promise.resolve(null), [register?.enrollment_id]);
  const onlineAction = useAction();
  const online = useRemote(() => onlineId ? schoolApi<OnlineEnrollment>('enrollment-online', { enrollment_id: onlineId }) : Promise.resolve(null), [onlineId]);
  const setF = (p: Partial<typeof filter>) => { setFilter({ ...filter, ...p }); setPage(1); };
  const guardians = registerDetail.data?.guardians || [];
  // El pagador se inicializa cuando llegan los apoderados de la ficha (o con lo ya declarado).
  const payer: PayerDeclaration = register?.payer ?? (registerDetail.data?.payer_relationship
    ? { payer_relationship: registerDetail.data.payer_relationship as PayerDeclaration['payer_relationship'], payer_guardian_id: registerDetail.data.payer_guardian_id || '', payer_name: registerDetail.data.payer_name || '' }
    : initialPayer(guardians));
  const openDetail = (id: string) => { setReason(''); setVerify(null); setTarget(''); setDetailId(id); };
  const notices = { confirm: 'Pago confirmado con los datos verificados: queda como Pagado.', annul: 'Confirmación anulada; el pago vuelve a PENDIENTE.', fail: 'Pago marcado como Fallido. El estudiante sigue matriculado, pero no puede elegir turno ni cursos hasta tener un pago válido.', reopen: 'El pago vuelve a PENDIENTE para verificarlo de nuevo.' };
  const decide = (payment: PaymentDetail, act: 'confirm' | 'annul' | 'fail' | 'reopen', verified?: Verify) => action.execute(async () => {
    const data = act !== 'confirm' ? { reason } : {
      ...verified,
      reviewed_operation_code: payment.operation_code,
      reviewed_method: payment.method,
    };
    await schoolApi('payment-confirm', {}, { enrollment_id: payment.enrollment_id, action: act, ...data });
    setReason(''); setVerify(null); setTarget(''); detail.reload(); list.reload();
    action.setNotice(notices[act]);
  });
  const saveRegister = () => action.execute(async () => {
    if (!register) return;
    await schoolApi('payments', {}, { enrollment_id: register.enrollment_id, method: register.method, operation_code: register.operation_code, ...payerPayload(payer) });
    setRegister(null); list.reload(); action.setNotice('Operación registrada con el pagador declarado. Pendiente de verificación.');
  });
  const d = detail.data;
  const verifyDraft: Verify = verify ?? { verified_payer_name: d?.payer_name || '', verified_amount: d?.amount || '', verification_note: '' };
  // Cambio de estado: Pendiente, Fallido o Pagado. Por omisión se propone el paso natural:
  // un pendiente con operación → Pagado (verificar); un pagado → Pendiente (anular); un fallido → Pendiente.
  const targets: PaymentStatus[] = !d ? [] : d.status === 'PENDIENTE' ? (d.operation_code ? ['CONFIRMADO', 'FALLIDO'] : []) : d.status === 'CONFIRMADO' ? ['PENDIENTE', 'FALLIDO'] : ['PENDIENTE'];
  const chosen: PaymentStatus | '' = target && targets.includes(target) ? target : (targets[0] ?? '');
  const targetLabel = { PENDIENTE: 'Pendiente', FALLIDO: 'Fallido', CONFIRMADO: 'Pagado' } as const;
  return <>
    <PageHeader title="Pagos de matrícula" eyebrow="Matrícula" back description="Pagos por QR institucional de Yape con pagador declarado, verificación del colegio y bitácora." />
    <Feedback error={action.error || list.error} notice={action.notice} />

    <Panel>
      <details>
        <summary><b>QR de pago del año</b> · {settings.data?.qr_image ? (settings.data.amount ? `S/ ${settings.data.amount}` : 'importe pendiente') : 'sin configurar'}</summary>
        {settings.loading ? <Loading /> : settings.data?.qr_image
          ? <>
            {!settings.data.amount && <p className="school-message error">El QR está cargado, pero falta el importe oficial del año. Administración debe registrarlo en «Matrícula en línea» antes de recibir pagos.</p>}
            <PaymentQrCard qr={settings.data.qr_image} amount={settings.data.amount} accountLabel={settings.data.account_label} instructions={settings.data.instructions} />
          </>
          : <p className="muted">Administración aún no cargó el QR institucional de este año en «Administración → Matrícula en línea».</p>}
        <p className="muted">El QR de Yape es estático: Yape no avisa al colegio. Cada operación se reporta con su código y quién pagó, y el personal autorizado la verifica antes de confirmarla.</p>
      </details>
    </Panel>

    <Panel>
      <div className="form-grid">
        <Field label="Estado"><select value={filter.status} onChange={e => setF({ status: e.target.value })}><option value="">Todos</option><option value="PENDIENTE">Pendiente</option><option value="FALLIDO">Fallido</option><option value="CONFIRMADO">Pagado (confirmado)</option></select></Field>
        <Field label="Operación"><select value={filter.registered} onChange={e => setF({ registered: e.target.value })}><option value="">Todas</option><option value="1">Con código registrado</option><option value="0">Sin código</option></select></Field>
        <Field label="Verificación"><select value={filter.verification} onChange={e => setF({ verification: e.target.value })}><option value="">Todas</option><option value="Manual">Manual</option><option value="Pasarela">Pasarela</option></select></Field>
        <Field label="Buscar estudiante, código, matrícula, referencia, operación o pagador"><input value={filter.search} onChange={e => setF({ search: e.target.value })} /></Field>
      </div>
      <ExportButtons kind="payments" query={{ year_id: selectedYearId, ...filter }} csv />
      {list.loading ? <Loading /> : list.data?.items.length ? <>
        <div className="table-wrap"><table><thead><tr><th>Estudiante</th><th>Matrícula</th><th>Grado / sección</th><th>Método y operación</th><th>Pagador declarado</th><th>Importe</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
          {list.data.items.map(p => <tr key={p.id}>
            <td>{p.student_name}<br /><small>{p.student_code}</small></td><td>{p.enrollment_number}<br /><small>{p.reference || ''}</small></td><td>{p.grade_name} · {p.section_name}</td>
            <td>{p.operation_code ? `${p.method} · ${p.operation_code}` : '—'}{p.reported_channel && <small>Reportado: {channelLabel(p.reported_channel)}</small>}</td>
            <td>{p.payer_name || '—'}{p.payer_relationship && <small>{p.payer_relationship}</small>}</td>
            <td>{p.amount ? `S/ ${p.amount}` : '—'}</td>
            <td><PaymentStatusBadge value={p.status} />{p.verification_method && <small>Verificación {p.verification_method.toLowerCase()}</small>}{p.status === 'FALLIDO' && p.failure_reason && <small className="payment-failure-reason">{p.failure_reason}</small>}</td>
            <td><div className="school-inline">
              <button className="btn secondary" onClick={() => openDetail(p.enrollment_id)}>Detalle</button>
              {canWrite && p.status !== 'CONFIRMADO' && <button className="btn secondary" onClick={() => setRegister({ enrollment_id: p.enrollment_id, method: (p.method as PaymentMethod) || 'Yape', operation_code: p.operation_code || '', payer: null })}>{p.status === 'FALLIDO' ? 'Registrar nueva operación' : p.operation_code ? 'Corregir operación' : 'Registrar operación'}</button>}
              {canWrite && p.status === 'CONFIRMADO' && <button className="btn secondary" onClick={() => { onlineAction.setNotice(''); onlineAction.setError(''); setOnlineId(p.enrollment_id); }}>Turno y cursos</button>}
            </div></td>
          </tr>)}
        </tbody></table></div>
        <Pager result={list.data} onPage={setPage} />
      </> : <Empty detail="No hay pagos para los filtros elegidos." />}
    </Panel>

    <FormModal open={!!register} title="Registrar operación de pago" onClose={() => setRegister(null)} onSubmit={e => { e.preventDefault(); saveRegister(); }}>
      <Feedback error={action.error || registerDetail.error} />
      {register && (registerDetail.loading ? <Loading /> : <fieldset className="school-fieldset" disabled={action.busy}><div className="form-grid">
        <Field label="Método"><select value={register.method} onChange={e => setRegister({ ...register, method: e.target.value as PaymentMethod })}><option>Yape</option><option>Plin</option></select></Field>
        <Field label="Código de operación" hint="Entre 4 y 40 letras, números o guiones; no se repite entre pagos."><input required minLength={4} maxLength={40} pattern="[A-Za-z0-9\-]{4,40}" value={register.operation_code} onChange={e => setRegister({ ...register, operation_code: e.target.value })} /></Field>
        <PayerFields value={payer} onChange={v => setRegister({ ...register, payer: v })} guardians={guardians} />
      </div><p className="muted">Referencia {registerDetail.data?.reference || '—'}. El importe se toma de la configuración del año. Quién pagó es un dato declarado: el pago queda PENDIENTE hasta su verificación.</p></fieldset>)}
    </FormModal>

    <Modal open={!!detailId} title="Detalle del pago" onClose={() => setDetailId('')} width="wide">
      <div className="modal-body">
        <Feedback error={action.error || detail.error} />
        {detail.loading ? <Loading /> : d ? <>
          <dl className="detail-grid">
            <div><dt>Estudiante</dt><dd>{d.student_name} · {d.student_code}</dd></div>
            <div><dt>Matrícula</dt><dd>{d.enrollment_number} · {d.grade_name} · {d.section_name}</dd></div>
            <div><dt>Referencia</dt><dd>{d.reference || '—'}</dd></div>
            <div><dt>Estado</dt><dd><PaymentStatusBadge value={d.status} code /></dd></div>
            {d.status === 'FALLIDO' && <div><dt>Motivo del fallo</dt><dd>{d.failure_reason || '—'}<small>{d.failed_by_name || ''} {d.failed_at || ''}</small></dd></div>}
            <div><dt>Operación</dt><dd>{d.operation_code ? `${d.method} · ${d.operation_code} · S/ ${d.amount}` : 'Sin registrar'}</dd></div>
          </dl>
          <div className="payer-compare">
            <section>
              <h3>Declarado</h3>
              <dl className="detail-grid">
                <div><dt>Pagador</dt><dd>{d.payer_name || '—'}{d.payer_relationship ? ` (${d.payer_relationship})` : ''}</dd></div>
                <div><dt>Reportado desde</dt><dd>{channelLabel(d.reported_channel)}</dd></div>
                <div><dt>Registrado por</dt><dd>{d.registered_by_name || '—'} {d.registered_at || ''}</dd></div>
              </dl>
            </section>
            <section>
              <h3>Verificado</h3>
              <dl className="detail-grid">
                <div><dt>Método de verificación</dt><dd>{d.verification_method ? (d.verification_method === 'Pasarela' ? `Pasarela${d.provider ? ' ' + d.provider : ''}` : 'Manual (app o estado de cuenta)') : 'Sin verificar'}</dd></div>
                <div><dt>Pagador verificado</dt><dd>{d.verified_payer_name || '—'}</dd></div>
                <div><dt>Importe verificado</dt><dd>{d.verified_amount ? `S/ ${d.verified_amount}` : '—'}</dd></div>
                <div><dt>Confirmado por</dt><dd>{d.verification_method === 'Pasarela' ? 'Pasarela (automático)' : d.confirmed_by_name || '—'} {d.confirmed_at || ''}</dd></div>
                {d.verification_note && <div><dt>Observación</dt><dd>{d.verification_note}</dd></div>}
              </dl>
            </section>
          </div>
          {canConfirm && <section className="payment-status-change" aria-label="Cambiar estado del pago">
            <h3>Cambiar estado del pago</h3>
            {targets.length ? <div className="payment-status-options" role="radiogroup" aria-label="Nuevo estado">
              {(['PENDIENTE', 'FALLIDO', 'CONFIRMADO'] as PaymentStatus[]).map(s => <label key={s} className={`${s.toLowerCase()}${chosen === s ? ' selected' : ''}${!targets.includes(s) ? ' disabled' : ''}`}>
                <input type="radio" name="payment-target" value={s} checked={chosen === s} disabled={!targets.includes(s) || action.busy} onChange={() => { setTarget(s); setReason(''); action.setError(''); }} />
                <span>{targetLabel[s]}{d.status === s && ' (actual)'}</span>
              </label>)}
            </div> : <p className="muted">Este pago aún no tiene operación registrada: queda pendiente hasta que se registre el código de la constancia.</p>}
            {d.status === 'FALLIDO' && <p className="muted">Para pasarlo a Pagado, devuélvalo a pendiente o registre una operación nueva y luego verifíquela.</p>}
          </section>}
          {canConfirm && chosen === 'CONFIRMADO' && d.status === 'PENDIENTE' && d.operation_code && <form className="panel school-panel" onSubmit={e => { e.preventDefault(); decide(d, 'confirm', verifyDraft); }}>
            <h3>Verificar y confirmar</h3>
            <p className="muted">Compruebe la operación {d.operation_code} en la app Yape del colegio o en el estado de cuenta. Anote lo que ve allí, no lo declarado.</p>
            <div className="form-grid">
              <Field label="Nombre del pagador en la operación" required><input required minLength={2} maxLength={160} value={verifyDraft.verified_payer_name} onChange={e => setVerify({ ...verifyDraft, verified_payer_name: e.target.value })} /></Field>
              <Field label="Importe recibido (S/)" required hint={`Debe coincidir con S/ ${d.amount}.`}><input required inputMode="decimal" pattern="\d{1,5}(\.\d{1,2})?" value={verifyDraft.verified_amount} onChange={e => setVerify({ ...verifyDraft, verified_amount: e.target.value })} /></Field>
            </div>
            <Field label="Observación de la verificación"><input maxLength={300} value={verifyDraft.verification_note} onChange={e => setVerify({ ...verifyDraft, verification_note: e.target.value })} /></Field>
            <div className="school-inline">
              <button className="btn primary" disabled={action.busy}>Confirmar pago verificado</button>
              <button className="btn secondary" type="button" disabled={action.busy} onClick={() => {
                setVerify(null);
                action.setError('');
                detail.reload();
              }}>Actualizar detalle</button>
            </div>
          </form>}
          {canConfirm && chosen === 'FALLIDO' && <form className="form-grid payment-fail-form" onSubmit={e => { e.preventDefault(); decide(d, 'fail'); }}>
            <Field label="Motivo del pago fallido" required hint="Por ejemplo: código no encontrado en Yape, importe distinto u operación revertida."><input required minLength={5} maxLength={300} value={reason} onChange={e => setReason(e.target.value)} /></Field>
            <div className="school-inline"><button className="btn danger" disabled={action.busy || reason.trim().length < 5}>Marcar como fallido</button></div>
          </form>}
          {canConfirm && chosen === 'PENDIENTE' && d.status === 'FALLIDO' && <form className="form-grid" onSubmit={e => { e.preventDefault(); decide(d, 'reopen'); }}>
            <Field label="Motivo para volver a pendiente" required><input required minLength={5} maxLength={300} value={reason} onChange={e => setReason(e.target.value)} /></Field>
            <div className="school-inline"><button className="btn secondary" disabled={action.busy || reason.trim().length < 5}>Volver a pendiente</button></div>
          </form>}
          {canConfirm && chosen === 'PENDIENTE' && d.status === 'CONFIRMADO' && <div className="form-grid"><Field label="Motivo de la anulación" required><input maxLength={500} value={reason} onChange={e => setReason(e.target.value)} /></Field><div className="school-inline"><button className="btn danger" disabled={action.busy || !reason.trim()} onClick={() => decide(d, 'annul')}>Anular confirmación</button></div></div>}
          <h3>Bitácora del pago</h3>
          <div className="table-wrap"><table><thead><tr><th>Fecha</th><th>Acción</th><th>Usuario</th><th>Detalle</th></tr></thead><tbody>
            {[...d.events, ...(d.attempts || [])].sort((a, b) => a.occurred_at.localeCompare(b.occurred_at)).map((ev, i) => <tr key={i}><td>{ev.occurred_at}</td><td>{ev.action} · {ev.result || 'EXITO'}</td><td>{ev.actor_name || 'Sistema'}</td><td>{ev.detail}</td></tr>)}
          </tbody></table></div>
          {!!d.notifications?.length && <>
            <h3>Notificaciones de la pasarela</h3>
            <div className="table-wrap"><table><thead><tr><th>Recibida</th><th>Proveedor · evento</th><th>Resultado</th><th>Importe</th><th>Recepciones</th><th>Detalle</th></tr></thead><tbody>
              {d.notifications.map(n => <tr key={n.provider + n.event_id}><td>{n.received_at}</td><td>{n.provider} · {n.event_id}</td><td>{n.outcome}</td><td>{n.amount ? `${n.currency || ''} ${n.amount}` : '—'}</td><td>{n.times_received}</td><td>{n.detail}</td></tr>)}
            </tbody></table></div>
          </>}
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
