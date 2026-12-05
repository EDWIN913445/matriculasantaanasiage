import { useState } from 'react';
import { useDemo } from '../../context/DemoContext';
import { Field, Loading, PageHeader } from '../../components/ui';
import { Feedback, Panel, useAction, useRemote } from '../../components/school/Shared';
import { schoolApi } from '../../services/schoolApi';
import type { PaymentSettings } from '../../types/online';
// QR de Yape entregado por la institución para recibir los pagos de matrícula (src/assets/pagos).
import institutionalYapeQr from '../../assets/pagos/qr-yape-institucional.jpg';

const maxQrBytes = 500 * 1024;
const initial2026Amount = '50.00';

function readQr(file: Blob): Promise<string> {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(String(reader.result));
    reader.onerror = () => reject(new Error('No se pudo leer la imagen del QR.'));
    reader.readAsDataURL(file);
  });
}

async function readInstitutionalQr(): Promise<string> {
  const response = await fetch(institutionalYapeQr);
  if (!response.ok) throw new Error('No se pudo cargar el QR de Yape institucional.');
  return readQr(await response.blob());
}

// Configuración de la matrícula en línea por año (Fase 3): importe, QR institucional e inicio de clases.
// La propuesta de 2026 se activa cuando Administración guarda la configuración.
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
  const has2026Draft = yearLabel === '2026' && !readOnly && !initial.amount && !initial.qr_image;
  const [draft, setDraft] = useState({ amount: initial.amount || (has2026Draft ? initial2026Amount : ''), account_label: initial.account_label || '', instructions: initial.instructions || '', classes_start_date: initial.classes_start_date || '' });
  const [qr, setQr] = useState<string | null>(null);
  const preview = qr || initial.qr_image || (has2026Draft ? institutionalYapeQr : null);
  const pickQr = (file: File | undefined) => {
    if (!file) return;
    return action.execute(async () => {
      if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type) || file.size > maxQrBytes) {
        throw new Error('Suba una imagen PNG, JPEG o WEBP de hasta 500 KB.');
      }
      setQr(await readQr(file));
    });
  };
  // Carga el QR de Yape institucional incluido en el sistema; se guarda con el resto de la configuración.
  const loadInstitutionalQr = () => action.execute(async () => {
    setQr(await readInstitutionalQr());
    action.setNotice('QR de Yape institucional cargado. Revise el importe y guarde la configuración.');
  });
  const save = () => { onEdit(); return action.execute(async () => {
    const qrToSave = qr ?? (has2026Draft ? await readInstitutionalQr() : null);
    await schoolApi('payment-settings', {}, { year_id: initial.year_id, ...draft, ...(qrToSave ? { qr_image: qrToSave } : {}) });
    setQr(null); onSaved();
  }); };
  return <Panel>
    <Feedback error={action.error} notice={action.notice} />
    <h2>Año escolar {yearLabel}</h2>
    <p className="muted">Use solo el importe y la cuenta autorizados por la institución. Los pagos se confirman manualmente tras verificar cada operación.</p>
    {has2026Draft && <p className="muted">Revise el importe y el QR de 2026. Se publicarán al guardar la configuración.</p>}
    <form onSubmit={e => { e.preventDefault(); save(); }}>
      <fieldset className="school-fieldset" disabled={action.busy || readOnly}>
        <div className="form-grid">
          <Field label="Importe de matrícula (S/)" required><input required inputMode="decimal" pattern="\d{1,5}(\.\d{1,2})?" value={draft.amount} onChange={e => setDraft({ ...draft, amount: e.target.value })} /></Field>
          <Field label="Titular o referencia de la cuenta"><input maxLength={150} value={draft.account_label} onChange={e => setDraft({ ...draft, account_label: e.target.value })} /></Field>
          <Field label="Inicio de clases" hint="Hasta esta fecha el estudiante puede elegir o cambiar su turno."><input type="date" value={draft.classes_start_date} onChange={e => setDraft({ ...draft, classes_start_date: e.target.value })} /></Field>
          <Field label="QR institucional" required={!preview} hint="PNG, JPEG o WEBP de hasta 500 KB."><input type="file" accept="image/png,image/jpeg,image/webp" required={!preview} onChange={e => pickQr(e.target.files?.[0])} /></Field>
        </div>
        <div className="school-stack"><Field label="Instrucciones para el apoderado" hint={`${draft.instructions.length}/500 caracteres. Se muestran junto al QR en el portal y en Pagos.`}><textarea maxLength={500} rows={3} value={draft.instructions} onChange={e => setDraft({ ...draft, instructions: e.target.value })} /></Field></div>
        {!draft.amount && <p className="school-message error">Falta el importe oficial de matrícula de este año. Sin importe no se pueden registrar ni verificar pagos.</p>}
        <div className="qr-config">
          {preview && <img className="qr-image qr-preview" src={preview} alt="Vista previa del QR institucional" />}
          <div className="qr-config-actions">
            <p className="muted">{qr ? 'QR nuevo listo: se publicará al guardar.' : preview ? 'QR publicado actualmente para este año.' : 'Aún no hay QR para este año.'}</p>
            <button type="button" className="btn secondary" onClick={loadInstitutionalQr}>Usar el QR de Yape institucional</button>
          </div>
        </div>
        <div className="school-inline"><button className="btn primary">Guardar configuración</button></div>
      </fieldset>
    </form>
  </Panel>;
}
