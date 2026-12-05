import type { DemoData } from '../types'
import { getSessionCsrf, notifySessionExpired } from './sessionClient'

const API_URL = import.meta.env.VITE_API_URL || `${import.meta.env.BASE_URL}api/data.php`

async function api<T>(options: RequestInit = {}, url = API_URL): Promise<T> {
  const response = await fetch(url, {
    cache: 'no-store',
    ...options,
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': getSessionCsrf(), ...(options.headers || {}) },
  })
  const payload = await response.json().catch(() => ({}))
  if (response.status === 401) notifySessionExpired()
  if (!response.ok) throw new Error(payload.error || 'No se pudo completar la operación.')
  return payload as T
}

export const demoRepository = {
  async get(): Promise<DemoData> {
    return api<DemoData>()
  },
  async save(data: DemoData, options?: { schoolYearOnly?: boolean }): Promise<void> {
    let readOnly = false
    try { readOnly = localStorage.getItem('ie22627-selected-school-year-readonly') === 'true' } catch { /* The backend still rejects closed years. */ }
    if (readOnly && !options?.schoolYearOnly) throw new Error('El año escolar seleccionado está en modo de solo lectura')
    let url = API_URL
    try {
      const requestUrl = new URL(API_URL, window.location.href)
      if (options?.schoolYearOnly) {
        requestUrl.searchParams.set('school_year_admin', '1')
        url = requestUrl.toString()
      } else {
        const yearId = localStorage.getItem('ie22627-selected-school-year')
        if (yearId) {
        requestUrl.searchParams.set('year_id', yearId)
        url = requestUrl.toString()
        }
      }
    } catch { /* The backend still validates a year_id when the client can send one. */ }
    await api<{ok: boolean}>({ method: 'PUT', body: JSON.stringify(data) }, url)
  },
}
