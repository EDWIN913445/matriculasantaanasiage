import { useState } from 'react';
import { useDemo } from '../../context/DemoContext';
import { Field, Loading, PageHeader } from '../../components/ui';
import { Feedback, Panel, useAction, useRemote } from '../../components/school/Shared';
import { schoolApi } from '../../services/schoolApi';
import type { PaymentSettings } from '../../types/online';

const maxQrBytes = 500 * 1024;

// Configuración de la matrícula en línea por año (Fase 3): importe, QR institucional e inicio de clases.
// No hay valores por defecto: el importe y el QR deben ser los autorizados por la institución.
export function OnlineEnrollmentSettings() {
  const { selectedYearId, selectedYear, readOnlyYear } = useDemo();
  const current = useRemote(() => selectedYearId ? schoolApi<PaymentSettings>('payment-settings', { year_id: selectedYearId }) : Promise.resolve(null), [selectedYearId]);
  // El aviso vive aquí: la recarga posterior al guardado desmonta el formulario y lo perdería.
  const [saved, setSaved] = useState<{ year: string; text: string }>({ year: '', text: '' });
  const onSaved = () => { setSaved({ year: selectedYearId, text: 'Configuración guardada y registrada en la bitácora.' }); current.reload(); };
  return <>
    <PageHeader title="Matrícula en línea" back description="Importe, QR institucional (Yape/Plin) e inicio de clases del año escolar." />
    <Feedback error={current.error} notice={saved.year === selectedYearId ? saved.text : ''} />
    {current.loading && !current.data ? <Loading /> : current.data && <SettingsForm key={selectedYearId} initial={current.data} yearLabel={String(selectedYear?.year ?? '')} readOnly={readOnlyYear} onEdit={() => setSaved({ year: '', text: '' })} onSaved={onSaved} />}
  </>;
}

function SettingsForm({ initial, yearLabel, readOnly, onEdit, onSaved }: { initial: PaymentSettings; yearLabel: string; readOnly: boolean; onEdit: () => void; onSaved: () => void }) {
  const action = useAction();
  const [draft, setDraft] = useState({ amount: initial.amount || '', account_label: initial.account_label || '', instructions: initial.instructions || '', classes_start_date: initial.classes_start_date || '' });
  const [qr, setQr] = useState<string | null>(null);
  const pickQr = (file: File | undefined) => {
    action.setError('');
    if (!file) return;
    if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type) || file.size > maxQrBytes) { action.setError('Suba una imagen PNG, JPEG o WEBP de hasta 500 KB.'); return; }
    const reader = new FileReader();
    reader.onload = () => setQr(String(reader.result));
    reader.readAsDataURL(file);
  };
  const save = () => { onEdit(); return action.execute(async () => {
    await schoolApi('payment-settings', {}, { year_id: initial.year_id, ...draft, ...(qr ? { qr_image: qr } : {}) });
    setQr(null); onSaved();
  }); };
  const preview = qr || initial.qr_image;
  return <Panel>
    <Feedback error={action.error} />
    <h2>Año escolar {yearLabel}</h2>
    <p className="muted">Use solo el importe y la cuenta autorizados por la institución. Los pagos se confirman manualmente tras verificar cada operación.</p>
    <form onSubmit={e => { e.preventDefault(); save(); }}>
      <fieldset className="school-fieldset" disabled={action.busy || readOnly}>
        <div className="form-grid">
          <Field label="Importe de matrícula (S/)" required><input required inputMode="decimal" pattern="\d{1,5}(\.\d{1,2})?" value={draft.amount} onChange={e => setDraft({ ...draft, amount: e.target.value })} /></Field>
          <Field label="Titular o referencia de la cuenta"><input maxLength={150} value={draft.account_label} onChange={e => setDraft({ ...draft, account_label: e.target.value })} /></Field>
          <Field label="Inicio de clases" hint="Hasta esta fecha el estudiante puede elegir o cambiar su turno."><input type="date" value={draft.classes_start_date} onChange={e => setDraft({ ...draft, classes_start_date: e.target.value })} /></Field>
          <Field label="QR institucional" required={!initial.qr_image} hint="PNG, JPEG o WEBP de hasta 500 KB."><input type="file" accept="image/png,image/jpeg,image/webp" required={!initial.qr_image} onChange={e => pickQr(e.target.files?.[0])} /></Field>
        </div>
        <Field label="Instrucciones para el apoderado"><textarea maxLength={500} rows={3} value={draft.instructions} onChange={e => setDraft({ ...draft, instructions: e.target.value })} /></Field>
        {preview && <img className="qr-image" src={preview} alt="Vista previa del QR institucional" />}
        <div className="school-inline"><button className="btn primary">Guardar configuración</button></div>
      </fieldset>
    </form>
  </Panel>;
}
