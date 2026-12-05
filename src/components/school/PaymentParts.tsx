import { Field } from '../ui';
import { payerRelationships, type GuardianOption, type PayerDeclaration, type PayerRelationship } from '../../types/online';

// Datos mínimos del pagador real (puede no ser el apoderado de la ficha): relación y nombre.
export function PayerFields({ value, onChange, guardians = [] }: { value: PayerDeclaration; onChange: (v: PayerDeclaration) => void; guardians?: GuardianOption[] }) {
  const fromGuardian = value.payer_relationship === 'Apoderado de la ficha';
  return <>
    <Field label="¿Quién realizó el pago?" required hint="El apoderado registrado puede ser distinto de quien pagó.">
      <select value={value.payer_relationship} onChange={e => {
        const rel = e.target.value as PayerRelationship;
        onChange({ ...value, payer_relationship: rel, payer_guardian_id: rel === 'Apoderado de la ficha' ? (value.payer_guardian_id || guardians[0]?.id || '') : '' });
      }}>
        {payerRelationships.filter(r => r !== 'Apoderado de la ficha' || guardians.length).map(r => <option key={r}>{r}</option>)}
      </select>
    </Field>
    {fromGuardian ? <Field label="Apoderado de la ficha" required>
      <select required value={value.payer_guardian_id} onChange={e => onChange({ ...value, payer_guardian_id: e.target.value })}>
        {guardians.map(g => <option key={g.id} value={g.id}>{g.name} · {g.relationship}</option>)}
      </select>
    </Field> : <Field label="Nombres y apellidos de quien pagó" required hint="Tal como figura en la cuenta Yape o Plin que pagó.">
      <input required minLength={2} maxLength={160} value={value.payer_name} onChange={e => onChange({ ...value, payer_name: e.target.value })} />
    </Field>}
  </>;
}

// QR institucional de pago con el importe y la referencia de la matrícula.
export function PaymentQrCard({ qr, amount, reference, accountLabel, instructions }: { qr: string; amount?: string | null; reference?: string | null; accountLabel?: string; instructions?: string }) {
  return <div className="qr-payment">
    <figure className="qr-figure">
      <img className="qr-image" src={qr} alt="QR institucional para pagar la matrícula con Yape" />
      <a className="btn secondary" href={qr} download={`qr-pago-matricula${reference ? '-' + reference : ''}.jpg`}>Descargar QR</a>
    </figure>
    <div>
      {amount && <p className="qr-amount">Importe: <b>S/ {amount}</b></p>}
      {reference && <p>Referencia de su matrícula: <b className="qr-reference">{reference}</b></p>}
      {accountLabel && <p className="muted">Cuenta: {accountLabel}</p>}
      <ol className="qr-steps">
        <li>Abra Yape y elija «Escanear QR». Si está en el mismo celular, descargue el QR y use «Subir imagen».</li>
        <li>Pague exactamente el importe indicado{reference ? <> y escriba la referencia <b>{reference}</b> en el mensaje</> : null}.</li>
        <li>Anote el código de operación de la constancia y regístrelo aquí con el nombre de quien pagó.</li>
        <li>El colegio verifica la operación y confirma el pago; hasta entonces queda PENDIENTE.</li>
      </ol>
      {instructions && <p className="muted">{instructions}</p>}
    </div>
  </div>;
}
