import { useState } from 'react'
import { NavLink, Outlet, useNavigate, useLocation } from 'react-router-dom'
import { BookOpenCheck, CalendarDays, ChevronDown, ClipboardCheck, GraduationCap, Home, LogOut, Menu, School, ShieldCheck, TriangleAlert, UserRound, Users, X } from 'lucide-react'
import { useAccess } from '../context/AccessContext'
import { routeAllowed } from '../services/permissions'
import { useDemo } from '../context/DemoContext'


const nav=[
  {to:'/',label:'Administración IE',icon:Home}, {to:'/estudiantes',label:'Estudiantes',icon:Users}, {to:'/matricula',label:'Matrícula',icon:GraduationCap},
  {to:'/asistencia',label:'Asistencia',icon:ClipboardCheck}, {to:'/horario',label:'Horario',icon:CalendarDays}, {to:'/evaluacion',label:'Evaluación',icon:BookOpenCheck}, {to:'/materiales',label:'Materiales',icon:School}, {to:'/certificado',label:'Mi Certificado',icon:ShieldCheck},
]
export function Layout(){
  const {user,logout}=useAccess();const [menu,setMenu]=useState(false); const [account,setAccount]=useState(false);const [yearMenu,setYearMenu]=useState(false); const {data,notice,clearNotice,error,selectedYear,selectedYearId,selectYear,readOnlyYear}=useDemo(); const navigate=useNavigate(); const location=useLocation(); const institution=data?.institutions[0]?.name||'I.E. Santa Ana, Chincha Alta'; const schoolYear=selectedYear?.year||'Sin configurar'
  return <div className="app-shell">
    <header className="topbar">
      <button className="mobile-menu" onClick={()=>setMenu(v=>!v)} aria-label="Abrir menú"><Menu/></button>
      <button className="brand" onClick={()=>navigate('/')}>
        <span className="brand-mark brand-mark-text" aria-hidden="true">SA</span>
        <span><b>I.E. Santa Ana</b><small>Chincha Alta · Gestión escolar</small></span>
      </button>
      <div className="institution"><School size={17}/><span><small>Institución educativa</small><b>{institution}</b></span></div>
      <div className="year-selector">
        <button className="year-chip" aria-haspopup="listbox" aria-expanded={yearMenu} onClick={()=>setYearMenu(v=>!v)}><CalendarDays size={16}/><span>Año escolar</span><b>{schoolYear}</b><ChevronDown size={14}/></button>
        {yearMenu&&<div className="year-menu" role="listbox" aria-label="Seleccionar año escolar">{data?.schoolYears.map(year=><button key={year.id} role="option" aria-selected={year.id===selectedYearId} onClick={()=>{selectYear(year.id);setYearMenu(false)}}><span>{year.year}</span><small>{year.status}</small></button>)}</div>}
      </div>
      <div className="account-wrap">
        <button className="account" onClick={()=>setAccount(v=>!v)}><span className="avatar">{user?.display_name.slice(0,2).toUpperCase()}</span><span><b>{user?.display_name || 'Mi sesión'}</b><small>{user?.role || 'Sin sesión'}</small></span><ChevronDown size={15}/></button>
        {account&&<div className="account-menu"><button onClick={()=>{navigate('/acceso');setAccount(false)}}><UserRound/>Mi sesión</button><button onClick={()=>{setAccount(false);void logout().catch(()=>{});}}><LogOut/>Cerrar sesión</button></div>}
      </div>
    </header>
    <aside className={`sidebar ${menu?'open':''}`}>
      <div className="sidebar-head"><span>Módulos del sistema</span><button onClick={()=>setMenu(false)}><X/></button></div>
      <nav>{nav.filter(n=>routeAllowed(user,n.to)).map(({to,label,icon:Icon})=><NavLink key={to} to={to} onClick={()=>setMenu(false)}><Icon size={19}/><span>{label}</span></NavLink>)}</nav>
      <div className="sidebar-help"><span className="sidebar-help-badge sidebar-help-badge-text" aria-hidden="true">SA</span><b>{institution}</b><span>Gestión escolar · {schoolYear}</span></div>
    </aside>
    {menu&&<button className="sidebar-overlay" onClick={()=>setMenu(false)} aria-label="Cerrar menú"/>}
    <main className={`content ${readOnlyYear?'read-only-year':''}`}>{readOnlyYear&&<div className="year-notice" role="status"><TriangleAlert className="year-notice-icon" size={17} aria-hidden="true"/><span>Modo consulta: estás viendo el año escolar {schoolYear} ({selectedYear?.status}). No se permiten modificaciones.</span></div>}{routeAllowed(user,location.pathname)?<Outlet/>:<section className="school-panel"><h1>Acceso restringido</h1><p>Su cuenta no tiene permiso para esta pantalla.</p></section>}</main>
    <footer>{institution} · Gestión escolar</footer>
    {(notice||error)&&<div className={`toast ${error?'error':''}`}><span>{error||notice}</span><button onClick={clearNotice}><X size={16}/></button></div>}
  </div>
}
