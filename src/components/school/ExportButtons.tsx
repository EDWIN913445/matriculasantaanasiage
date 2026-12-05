import { useState } from 'react';
import { notifySessionExpired } from '../../services/sessionClient';
import { getSelectedSchoolYearId, type Query } from '../../services/schoolApi';

const yearScopedKinds = new Set(['students', 'enrollments', 'attendance', 'schedule', 'payroll', 'inbox', 'vacancies', 'grades']);

export function ExportButtons({ kind, query = {}, disabled = false, csv = false }: { kind: string; query?: Query; disabled?: boolean; csv?: boolean }) {
  const [busy, setBusy] = useState(false), [error, setError] = useState('');
  const download = async (format: string) => {
    setBusy(true); setError('');
    try {
      const params = new URLSearchParams({ resource: 'exports', kind, format });
      const selectedYear = getSelectedSchoolYearId();
      const scopedQuery = { ...query };
      if (selectedYear && yearScopedKinds.has(kind)) {
        if ('year' in scopedQuery || kind === 'students' || kind === 'enrollments') scopedQuery.year = selectedYear;
        if ('year_id' in scopedQuery || !('year' in scopedQuery)) scopedQuery.year_id = selectedYear;
      }
      Object.entries(scopedQuery).forEach(([key, value]) => { if (value !== undefined && value !== '') params.set(key, String(value)); });
      const endpoint = import.meta.env.VITE_SCHOOL_API_URL || `${import.meta.env.BASE_URL}api/school.php`;
      const response = await fetch(`${endpoint}?${params}`, { cache: 'no-store' });
      if (response.status === 401) notifySessionExpired();
      if (!response.ok) { const body = await response.json(); throw new Error(body.error || 'No se pudo descargar el reporte.'); }
      const blob = await response.blob(), url = URL.createObjectURL(blob), link = document.createElement('a');
      link.href = url; link.download = `santa-ana-${kind}.${format}`; link.click();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (e) { setError((e as Error).message); } finally { setBusy(false); }
  };
  return <div className="export-actions no-print"><div className="school-inline"><button className="btn secondary" disabled={busy || disabled} onClick={() => void download('pdf')}>Descargar PDF</button><button className="btn secondary" disabled={busy || disabled} onClick={() => void download('xlsx')}>Exportar Excel</button>{csv && <button className="btn secondary" disabled={busy || disabled} onClick={() => void download('csv')}>Exportar CSV</button>}</div>{error && <p role="alert" className="form-error">{error}</p>}</div>;
}
