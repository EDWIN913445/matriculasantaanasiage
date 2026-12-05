import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react';
import { schoolApi } from '../services/schoolApi';
import { sessionExpiredEvent, setSessionCsrf } from '../services/sessionClient';
export interface LocalUser { id: string; username: string; display_name: string; role: 'administrador' | 'secretaria' | 'docente' | 'emisor' | 'receptor' | 'consulta' | 'estudiante'; permissions: string[]; student_id?: string | null; scopes: { year_id: string; section_id: string }[] }
interface SchoolIdentity { name?: string; district?: string }
interface LocalSession { user: LocalUser | null; csrf: string; institution?: SchoolIdentity }
const sessionChangeKey = 'ie22627-session-change';
const AccessContext = createContext<{
  user: LocalUser | null;
  institution?: SchoolIdentity;
  loading: boolean;
  refresh: () => Promise<void>;
  login: (username: string, password: string) => Promise<LocalUser>;
  logout: () => Promise<void>;
}>({ user: null, loading: true, refresh: async () => {}, login: async () => { throw new Error('Acceso no disponible.'); }, logout: async () => {} });
export function AccessProvider({ children }: { children: ReactNode }) {
  const [session, setSession] = useState<LocalSession>({ user: null, csrf: '' }), [loading, setLoading] = useState(true);
  const generation = useRef(0);
  const apply = useCallback((s: LocalSession) => { generation.current++; setSessionCsrf(s.csrf); setSession(previous=>({...s,institution:s.institution??previous.institution})); setLoading(false); }, []);
  const refresh = useCallback(async () => { apply(await schoolApi<LocalSession>('session')); }, [apply]);
  useEffect(() => {
    let alive = true;
    const verify = () => {
      const version = ++generation.current;
      return schoolApi<LocalSession>('session').then(s => { if (alive && version === generation.current) apply(s); }).catch(() => { if (alive && version === generation.current) apply({ user: null, csrf: '' }); });
    };
    const expire = () => apply({ user: null, csrf: '' });
    const storage = (e: StorageEvent) => { if (e.key === sessionChangeKey) void verify(); };
    const visible = () => { if (document.visibilityState === 'visible') void verify(); };
    void verify();
    window.addEventListener(sessionExpiredEvent, expire);
    window.addEventListener('storage', storage);
    window.addEventListener('focus', verify);
    window.addEventListener('pageshow', verify);
    document.addEventListener('visibilitychange', visible);
    return () => {
      alive = false;
      window.removeEventListener(sessionExpiredEvent, expire);
      window.removeEventListener('storage', storage);
      window.removeEventListener('focus', verify);
      window.removeEventListener('pageshow', verify);
      document.removeEventListener('visibilitychange', visible);
    };
  }, [apply]);
  const announce = () => { try { localStorage.setItem(sessionChangeKey, `${Date.now()}-${Math.random()}`); } catch { /* Session cookies remain authoritative if storage is disabled. */ } };
  const login = async (username: string, password: string) => {
    const next = await schoolApi<LocalSession>('session', {}, { username, password });
    if (!next.user) throw new Error('No se pudo iniciar sesión.');
    apply(next); announce(); return next.user;
  };
  const logout = async () => {
    try { await schoolApi('session', {}, { action: 'logout' }); }
    finally { apply({ user: null, csrf: '' }); announce(); }
  };
  return <AccessContext.Provider value={{ user: session.user, institution:session.institution, loading, refresh, login, logout }}>{children}</AccessContext.Provider>;
}
export const useAccess = () => useContext(AccessContext);
