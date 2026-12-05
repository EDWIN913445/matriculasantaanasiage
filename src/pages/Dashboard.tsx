import { useAccess } from '../context/AccessContext';
import { routeAllowed } from '../services/permissions';
import {
  ArrowRight,
  BookOpen,
  Building2,
  CalendarCheck,
  CalendarClock,
  CalendarRange,
  CircleDollarSign,
  ContactRound,
  Eye,
  GraduationCap,
  KeyRound,
  Mail,
  Settings2,
  UserCog,
  UsersRound,
  WalletCards,
} from "lucide-react";

import { useNavigate } from "react-router-dom";

import { useDemo } from "../context/DemoContext";

import { useRemote } from "../components/school/Shared";

import { schoolApi } from "../services/schoolApi";

const cards = [
  [
    "Actualizar datos de la IE",
    "Institución, sedes y datos de contacto",
    "/administracion/institucion",
    Building2,
  ],
  ["Ambientes", "Aulas, tipos, sedes y capacidad", "/administracion/ambientes", Building2],
  [
    "Año escolar y periodos",
    "Cronograma y periodos lectivos",
    "/administracion/periodos",
    CalendarRange,
  ],
  [
    "Configuración del año escolar",
    "Fechas, turnos y parámetros generales",
    "/administracion/anios",
    Settings2,
  ],
  [
    "Fases",
    "Fase regular y recuperación",
    "/administracion/fases",
    CalendarClock,
  ],
  [
    "Periodos de evaluación",
    "Bimestres y rangos de evaluación",
    "/administracion/periodos",
    CalendarCheck,
  ],
  ["Registro de turnos", "Rangos horarios por año escolar", "/administracion/turnos", CalendarClock],
  [
    "Grados y secciones",
    "Aulas, aforo y cursos asociados",
    "/administracion/grados",
    GraduationCap,
  ],
  [
    "Registro de vacantes",
    "Vacantes regulares y NEE",
    "/administracion/vacantes",
    WalletCards,
  ],
  [
    "Registro de personal",
    "Identificación y ficha del personal",
    "/administracion/personal",
    ContactRound,
  ],
  [
    "Asignación de personal",
    "Docentes, áreas, horarios y reportes",
    "/administracion/asignaciones",
    UserCog,
  ],
  ["Fechas especiales", "Calendario local lectivo y no lectivo", "/administracion/fechas-especiales", CalendarCheck],
  ["Matrícula en línea", "Importe, QR de pago e inicio de clases", "/administracion/matricula-en-linea", WalletCards],
  ["Pagos de matrícula", "Registro y confirmación de pagos por QR", "/matricula/pagos", CircleDollarSign],
  ["Nóminas recibidas", "Bandeja interna del responsable", "/matricula/nominas-recibidas", Mail],
  [
    "Seguridad",
    "Usuarios, roles y accesos",
    "/administracion/seguridad",
    KeyRound,
  ],
  [
    "Talleres",
    "Talleres formativos y responsables",
    "/administracion/talleres",
    BookOpen,
  ],
  [
    "Registro de costos",
    "Conceptos y montos del servicio",
    "/administracion/costos",
    CircleDollarSign,
  ],
  [
    "Padrón de apoderados",
    "Apoderados organizados por sección",
    "/administracion/apoderados",
    UsersRound,
  ],
  [
    "Envío de mensajes",
    "Comunicaciones para la comunidad",
    "/administracion/mensajes",
    Mail,
  ],
] as const;

export function Dashboard() {
  const navigate = useNavigate();
  const {user}=useAccess();
  const visibleCards=cards.filter(c=>routeAllowed(user,c[2]) && !["/administracion/talleres","/administracion/costos","/administracion/apoderados","/administracion/mensajes"].includes(c[2]));
  const { data, selectedYearId, selectedYear, readOnlyYear } = useDemo();
  const summary = useRemote(
    () => schoolApi<{ students: number }>("summary", { year_id: selectedYearId }),
    [selectedYearId],
  );
  const schoolYear = selectedYear?.year || data?.schoolYears[0]?.year || "Sin configurar";
  const periodLabel = readOnlyYear ? "MODO CONSULTA" : "PERIODO ACTIVO";
  return (
    <>
      <div className="welcome">
        <div className="welcome-copy">
          <span className="period-badge">
            {readOnlyYear ? <Eye size={14} aria-hidden="true"/> : <CalendarCheck size={14} aria-hidden="true"/>}
            <span>{periodLabel} · {schoolYear}</span>
          </span>
          <h1>{user?.role==='administrador'?'Administración de la IE':'Gestión escolar'}</h1>
          <p>
            Gestiona la configuración académica e institucional desde un solo
            lugar.
          </p>
        </div>
        <div className="welcome-stats">
          <div className="stat-card">
            <b>{summary.data?.students ?? "—"}</b>
            <span>Estudiantes</span>
          </div>
          <div className="stat-card">
            <b>
              {data?.grades.reduce((n, g) => n + g.sections.length, 0) ?? "—"}
            </b>
            <span>Secciones</span>
          </div>
          <div className="stat-card">
            <b>{data?.staff.length ?? "—"}</b>
            <span>Personal</span>
          </div>
        </div>
      </div>
      <div className="section-heading">
        <div>
          <p className="eyebrow">Configuración institucional</p>
          <h2>¿Qué deseas gestionar?</h2>
        </div>
        <span className="soft-label">{visibleCards.length} accesos</span>
      </div>
      <div className="dashboard-grid">
        {visibleCards.map(([title, desc, to, Icon]) => (
          <button
            className="module-card group"
            key={title}
            onClick={() => navigate(to)}
          >
            <span className="card-icon">
              <Icon />
            </span>
            <span className="card-copy">
              <b>{title}</b>
              <small>{desc}</small>
            </span>
            <ArrowRight className="card-arrow" size={17} />
          </button>
        ))}
      </div>
    </>
  );
}
