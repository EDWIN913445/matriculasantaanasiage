import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react'
import type { DemoData } from '../types'
import { demoRepository } from '../services/demoRepository'

const selectedYearStorageKey = 'ie22627-selected-school-year'
const readOnlyStorageKey = 'ie22627-selected-school-year-readonly'
type DemoContextValue = {
  data: DemoData | null;
  loading: boolean;
  error: string;
  save: (next: DemoData, message?: string, options?: { schoolYearOnly?: boolean }) => Promise<void>;
  notice: string;
  clearNotice: () => void;
  selectedYearId: string;
  selectYear: (id: string) => void;
  selectedYear: DemoData['schoolYears'][number] | undefined;
  readOnlyYear: boolean;
}
const DemoContext = createContext<DemoContextValue | null>(null)

export function DemoProvider({ children }: { children: ReactNode }) {
  const [data, setData] = useState<DemoData | null>(null)
  const [selectedYearId, setSelectedYearId] = useState('')
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  useEffect(() => {
    demoRepository.get().then((next) => {
      setData(next)
      let stored = ''
      try { stored = localStorage.getItem(selectedYearStorageKey) || '' } catch { /* Storage may be disabled. */ }
      const selected = next.schoolYears.find((year) => year.id === stored)
        || next.schoolYears.find((year) => year.status === 'Activo')
        || next.schoolYears[0]
      if (selected) {
        setSelectedYearId(selected.id)
        const active = next.schoolYears.find((year) => year.status === 'Activo')
        const readOnly = selected.status !== 'Activo' || selected.id !== active?.id
        try { localStorage.setItem(selectedYearStorageKey, selected.id) } catch { /* The selection remains active for this session. */ }
        try { localStorage.setItem(readOnlyStorageKey, String(readOnly)) } catch { /* The API still enforces closed years. */ }
      } else {
        try { localStorage.setItem(readOnlyStorageKey, 'false') } catch { /* The API still enforces closed years. */ }
      }
    }).catch((e) => setError(e.message)).finally(() => setLoading(false))
  }, [])
  const selectYear = useCallback((id: string) => {
    const selected = data?.schoolYears.find((year) => year.id === id)
    if (!data || !selected) return
    setSelectedYearId(id)
    const active = data.schoolYears.find((year) => year.status === 'Activo')
    const readOnly = selected.status !== 'Activo' || selected.id !== active?.id
    try { localStorage.setItem(selectedYearStorageKey, id) } catch { /* The selection remains active for this session. */ }
    try { localStorage.setItem(readOnlyStorageKey, String(readOnly)) } catch { /* The API still enforces closed years. */ }
  }, [data])
  const selectedYear = data?.schoolYears.find((year) => year.id === selectedYearId)
  const activeYear = data?.schoolYears.find((year) => year.status === 'Activo')
  const readOnlyYear = !!selectedYear && (selectedYear.status !== 'Activo' || selectedYear.id !== activeYear?.id)
  useEffect(() => {
    if (!selectedYear && loading) return
    try { localStorage.setItem(readOnlyStorageKey, String(readOnlyYear)) } catch { /* The API still enforces closed years. */ }
  }, [loading, readOnlyYear, selectedYear])
  const save = useCallback(async (next: DemoData, message = 'Cambios guardados correctamente.', options?: { schoolYearOnly?: boolean }) => {
    setError('')
    if (readOnlyYear && data && next.grades !== data.grades) {
      setError(selectedYear?.status === 'Cerrado'
        ? 'El año escolar seleccionado está cerrado y es de solo lectura'
        : 'El año escolar seleccionado no está activo y es de solo lectura')
      return
    }
    try { await demoRepository.save(next, options); setData(next); setNotice(message) } catch (e) { setError((e as Error).message) }
  }, [data, readOnlyYear, selectedYear])
  const clearNotice = useCallback(() => { setNotice(''); setError('') }, [])
  return <DemoContext.Provider value={{ data, loading, error, save, notice, clearNotice, selectedYearId, selectYear, selectedYear, readOnlyYear }}>{children}</DemoContext.Provider>
}
export const useDemo = () => { const value = useContext(DemoContext); if (!value) throw new Error('DemoProvider no disponible'); return value }
