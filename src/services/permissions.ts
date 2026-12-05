import type { LocalUser } from '../context/AccessContext';
export const can = (user: LocalUser | null, permission: string) => !!user?.permissions.includes(permission);
export function routeAllowed(user: LocalUser | null, path: string): boolean {
 if(path === '/' || path === '/acceso') return true;
 if(path === '/horario')return can(user,'schedule.read');
 if(path === '/administracion/seguridad')return can(user,'accounts');
 if(path.startsWith('/administracion/'))return can(user,'admin');
 if(path === '/estudiantes')return can(user,'students.read');
 if(path === '/asistencia')return can(user,'attendance.read');
 if(path === '/matricula/pagos')return can(user,'payments.read');
 if(path === '/matricula/nominas-recibidas')return can(user,'inbox.read');
 if(path === '/matricula/nomina')return can(user,'payroll.read');
 if(path.startsWith('/matricula/reportes/'))return can(user,'enrollments.read');
 if(path === '/matricula')return ['enrollments.read','enrollments.write','payroll.read'].some(p=>can(user,p));
 if(path.startsWith('/matricula/'))return can(user,'enrollments.write');
 return false;
}
