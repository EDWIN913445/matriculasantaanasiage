import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { useAccess } from '../context/AccessContext';
import { DemoProvider } from '../context/DemoContext';
import { Loading } from './ui';
import { StudentPortal } from '../pages/school/StudentPortal';

export function RequireSession() {
  const { user, loading } = useAccess();
  const location = useLocation();
  if (loading) return <Loading />;
  if (!user) return <Navigate to="/acceso" replace state={{ from: location.pathname + location.search }} />;
  // Las cuentas de estudiante solo ven su portal, sin los módulos ni el contexto del personal.
  if (user.role === 'estudiante') return <StudentPortal />;
  return <DemoProvider key={user.id}><Outlet /></DemoProvider>;
}
