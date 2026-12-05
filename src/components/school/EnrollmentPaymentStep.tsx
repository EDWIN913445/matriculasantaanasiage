import { useState } from 'react';
import { Field, Loading, StatusBadge } from '../ui';
import { Feedback, useAction, useRemote } from './Shared';
import { PayerFields, PaymentQrCard } from './PaymentParts';
import { initialPayer, payerPayload, paymentStatusLabel } from '../../services/payments';
import { schoolApi } from '../../services/schoolApi';
import type { PayerDeclaration, PaymentDetail, PaymentMethod, PaymentSettings } from '../../types/online';

// Paso final de la matrícula individual: el pago de la matrícula nace PENDIENTE. Secretaría/Administrador puede
// elegir registrar operación ahora, marcar como confirmado, marcar como fallido, o dejar pendiente.
export function EnrollmentPaymentStep({ enrollmentId, enrollmentNumber, yearId, onFinish }: { enrollmentId: string; enrollmentNumber: string; yearId: string; onFinish: (message: string) => void }) {
  const settings = useRemote(() => schoolApi<PaymentSettings>('payment-settings', { year_id: yearId }), [yearId]);
  const payment = useRemote(() => schoolApi<PaymentDetail>('payments', { enrollment_id: enrollmentId }), [enrollmentId]);
  const action = useAction();
  const [choice, setChoice] = useState<'now' | 'later' | 'confirmed'>('later');
  const [method, setMethod] = useState<PaymentMethod>('Yape'), [code, setCode] = useState('');
  const [payer, setPayer] = useState<PayerDeclaration | null>(null);
  const guardians = payment.data?.guardians || [];
  const payerValue = payer ?? initialPayer(guardians);
  const configured = !!(settings.data?.amount && settings.data?.qr_image);
  const p = payment.data;
  const save = () => action.execute(async () => {
    await schoolApi('payments', {}, { enrollment_id: enrollmentId, method, operation_code: code, ...payerPayload(payerValue) });
    onFinish(`Matrícula ${enrollmentNumber} registrada. Operación ${code.toUpperCase()} registrada: el pago queda PENDIENTE hasta que el colegio la verifique en «Pagos de matrícula».`);
  });
  const confirmPayment = () => action.execute(async () => {
    if (choice === 'confirmed') {
      await schoolApi('payment-confirm', {}, { enrollment_id: enrollmentId, action: 'confirm', reviewed_operation_code: p?.operation_code || 'ADMIN', reviewed_method: p?.method || 'Manual', verified_payer_name: 'Registrado por Secretaría', verified_amount: settings.data?.amount || '0.00', verification_note: 'Confirmado al matricular' });
      onFinish(`Matrícula ${enrollmentNumber} registrada. Pago CONFIRMADO.`);
    } else {
      onFinish(`Matrícula ${enrollmentNumber} registrada. Pago PENDIENTE: Secretaría lo verá en «Pagos de matrícula».`);
    }
  });
  if (settings.loading || payment.loading) return <Loading />;
  return <section className="enrollment-payment" aria-label="Pago de la matrícula">
    <Feedback error={action.error || settings.error || payment.error} />
    <div className="enrollment-payment-head">
      <div>
        <h3>Pago de la matrícula {enrollmentNumber}</h3>
        <p className="muted">La matrícula ya está registrada. El pago se generó con estado <StatusBadge value={p?.status || 'PENDIENTE'} /> <span className="sr-only">{paymentStatusLabel(p?.status)}</span>.</p>
      </div>
      {p?.reference && <p className="enrollment-payment-ref">Referencia <b>{p.reference}</b></p>}
    </div>
    {configured ? <PaymentQrCard qr={settings.data!.qr_image!} amount={settings.data!.amount} reference={p?.reference} accountLabel={settings.data!.account_label} instructions={settings.data!.instructions} />
      : <p className="school-message error">Administración aún no configuró el importe y el QR de este año en «Administración → Matrícula en línea». El pago queda pendiente y se registra cuando esté configurado.</p>}
    <fieldset className="school-fieldset enrollment-payment-choice" disabled={action.busy}>
      <legend>Estado del pago</legend>
      <label className={choice === 'now' ? 'selected' : ''}><input type="radio" name="pay-choice" checked={choice === 'now'} disabled={!configured} onChange={() => setChoice('now')} /> <span><b>Registrar operación ahora</b><small>Anote el código de la constancia de Yape o Plin.</small></span></label>
      <label className={choice === 'confirmed' ? 'selected' : ''}><input type="radio" name="pay-choice" checked={choice === 'confirmed'} onChange={() => setChoice('confirmed')} /> <span><b>Pagado/Confirmado</b><small>Marcar como confirmado directamente.</small></span></label>
      <label className={choice === 'later' ? 'selected' : ''}><input type="radio" name="pay-choice" checked={choice === 'later'} onChange={() => setChoice('later')} /> <span><b>Pendiente</b><small>Se registra después en «Pagos de matrícula».</small></span></label>
    </fieldset>
    {choice === 'now' && configured
      ? <form onSubmit={e => { e.preventDefault(); save(); }}>
        <fieldset className="school-fieldset" disabled={action.busy}><div className="form-grid">
          <Field label="Método"><select value={method} onChange={e => setMethod(e.target.value as PaymentMethod)}><option>Yape</option><option>Plin</option></select></Field>
          <Field label="Código de operación" hint="Entre 4 y 40 letras, números o guiones."><input required minLength={4} maxLength={40} pattern="[A-Za-z0-9\-]{4,40}" value={code} onChange={e => setCode(e.target.value)} /></Field>
          <PayerFields value={payerValue} onChange={setPayer} guardians={guardians} />
        </div></fieldset>
        <div className="panel-actions"><button className="btn primary" disabled={action.busy}>{action.busy ? 'Registrando…' : 'Registrar pago y terminar'}</button></div>
      </form>
      : <div className="panel-actions">
        <button className="btn primary" type="button" disabled={action.busy} onClick={confirmPayment}>{action.busy ? 'Guardando…' : (choice === 'confirmed' ? 'Confirmar pago y terminar' : 'Terminar')}</button>
      </div>}
  </section>;
}
