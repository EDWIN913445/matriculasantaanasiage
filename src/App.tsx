import { Navigate, Route, Routes } from "react-router-dom";
import { RequireSession } from './components/RequireSession';
import { Layout } from "./components/Layout";
import { PageHeader } from './components/ui';
import { Dashboard } from "./pages/Dashboard";
import {
  InstitutionPage,
  PeriodsPage,
  PhasesPage,
  PlaceholderPage,
  SchoolYearsPage,
} from "./pages/CrudPages";
import { GradesPage, VacanciesPage } from "./pages/AcademicPages";
import { AssignmentsPage, StaffRegistrationPage } from "./pages/StaffPages";

import { StudentsPage } from "./pages/school/StudentsPage";
import {
  EnrollmentPanel,
  IndividualEnrollmentPage,
  ContinuityPage,
} from "./pages/school/EnrollmentPages";
import {
  TransfersPage,
  SectionChangesPage,
} from "./pages/school/MovementPages";
import {
  EnrollmentReportPage,
  PayrollsPage,
} from "./pages/school/ReportsPages";
import { AttendancePage } from "./pages/school/AttendancePage";

import { AdministrationCatalog } from './pages/school/AdministrationPages';
import { AccessProvider } from './context/AccessContext';
import { LocalAccess } from './pages/school/LocalAccess';
import { SecurityPage } from './pages/school/SecurityPage';
import { Schedule } from './pages/school/Schedule';
import { PayrollInbox } from './pages/school/PayrollInbox';
import { PaymentsPage } from './pages/school/PaymentsPage';
import { OnlineEnrollmentSettings } from './pages/school/OnlineEnrollmentSettings';

export default function App() {
  return (
    <AccessProvider>
      <Routes>
        <Route path="acceso" element={<LocalAccess />} />
        <Route element={<RequireSession />}>
        <Route element={<Layout />}>
          <Route index element={<Dashboard />} />
          <Route path="administracion/seguridad" element={<SecurityPage />} />
          <Route path="horario" element={<><PageHeader title="Horario" description="Consulta semanal de clases y recreos."/><Schedule /></>} />
          <Route path="administracion/ambientes" element={<AdministrationCatalog kind="rooms" />} />
          <Route path="administracion/turnos" element={<AdministrationCatalog kind="shifts" />} />
          <Route path="administracion/fechas-especiales" element={<AdministrationCatalog kind="special-dates" />} />
          <Route path="matricula/nominas-recibidas" element={<PayrollInbox />} />
          <Route path="matricula/pagos" element={<PaymentsPage />} />
          <Route path="administracion/matricula-en-linea" element={<OnlineEnrollmentSettings />} />
          <Route
            path="administracion/institucion"
            element={<InstitutionPage />}
          />
          <Route path="administracion/anios" element={<SchoolYearsPage />} />
          <Route path="administracion/fases" element={<PhasesPage />} />
          <Route path="administracion/periodos" element={<PeriodsPage />} />
          <Route path="administracion/grados" element={<GradesPage />} />
          <Route path="administracion/vacantes" element={<VacanciesPage />} />
          <Route
            path="administracion/personal"
            element={<StaffRegistrationPage />}
          />
          <Route
            path="administracion/asignaciones"
            element={<AssignmentsPage />}
          />
          {["talleres", "costos", "apoderados", "mensajes"].map(
            (x) => (
              <Route
                key={x}
                path={`administracion/${x}`}
                element={
                  <PlaceholderPage
                    title={
                      {
                        talleres: "Talleres",
                        costos: "Registro de costos",
                        apoderados: "Padrón de apoderados por sección",
                        mensajes: "Envío de mensajes",
                        seguridad: "Seguridad",
                      }[x]!
                    }
                  />
                }
              />
            ),
          )}
          <Route path="estudiantes" element={<StudentsPage />} />
          <Route path="matricula" element={<EnrollmentPanel />} />
          <Route
            path="matricula/individual"
            element={<IndividualEnrollmentPage />}
          />
          <Route path="matricula/continuidad" element={<ContinuityPage />} />
          <Route path="matricula/traslados" element={<TransfersPage />} />
          <Route
            path="matricula/reportes/estudiantes-seccion"
            element={<EnrollmentReportPage />}
          />
          <Route path="matricula/nomina" element={<PayrollsPage />} />
          <Route
            path="matricula/cambio-seccion"
            element={<SectionChangesPage />}
          />
          <Route path="asistencia" element={<AttendancePage />} />
          {["evaluacion", "materiales", "certificado"].map((x) => (
            <Route
              key={x}
              path={x}
              element={
                <PlaceholderPage
                  title={
                    {
                      estudiantes: "Estudiantes",
                      matricula: "Matrícula",
                      asistencia: "Asistencia",
                      evaluacion: "Evaluación",
                      materiales: "Materiales",
                      certificado: "Mi Certificado",
                    }[x]!
                  }
                />
              }
            />
          ))}
          <Route path="*" element={<Navigate to="/" replace />} />
        </Route>
        </Route>
      </Routes>
    </AccessProvider>
  );
}
