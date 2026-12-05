import { LogOut } from 'lucide-react';
import { useAccess } from '../../context/AccessContext';
import { Loading, PageHeader } from '../../components/ui';
import { Feedback, useAction, useRemote } from '../../components/school/Shared';
import { OnlineEnrollmentView } from '../../components/school/OnlineEnrollmentView';
import { schoolApi } from '../../services/schoolApi';
import type { OnlineEnrollment } from '../../types/online';

// Portal del estudiante (Fase 4). Se muestra en un marco propio, sin los módulos del personal ni el
// contexto administrativo: la cuenta solo tiene el permiso "portal" y el servidor resuelve su matrícula.
export function StudentPortal() {
  const { user, logout } = useAccess();
  const portal = useRemote(() => schoolApi<OnlineEnrollment>('portal'), []);
  const action = useAction();
  return <div className="app-shell portal-shell">
    <header className="topbar">
      <span className="brand"><span className="brand-mark brand-mark-text" aria-hidden="true">SA</span><span><b>I.E. Santa Ana</b><small>Chincha Alta · Portal del estudiante</small></span></span>
      <div className="account-wrap"><button className="account" onClick={() => void logout().catch(() => {})}><span className="avatar">{user?.display_name.slice(0, 2).toUpperCase()}</span><span><b>{user?.display_name}</b><small>Cerrar sesión</small></span><LogOut size={15} /></button></div>
    </header>
    <main className="content portal-content">
      <PageHeader title="Mi matrícula" eyebrow="Portal del estudiante" description="Pago, turno, cursos y horario del año escolar." />
      <Feedback error={portal.error || action.error} notice={action.notice} />
      {portal.loading ? <Loading /> : portal.data && <OnlineEnrollmentView data={portal.data} mode="portal" onChanged={portal.reload} action={action} />}
    </main>
    <footer>I.E. Santa Ana, Chincha Alta · Portal del estudiante</footer>
  </div>;
}
