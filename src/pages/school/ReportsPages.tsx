import { Link } from 'react-router-dom';
import { ExportButtons } from '../../components/school/ExportButtons';
import { DocumentIdentity } from '../../components/school/DocumentIdentity';
import { useAccess } from '../../context/AccessContext';
import { useDemo } from '../../context/DemoContext';
import { useState } from "react";
import { Empty, Field, Loading, Modal, PageHeader } from "../../components/ui";
import {
  AcademicFilters,
  Feedback,
  Pager,
  Panel,
  csvDownload,
  today,
  useAction,
  useCatalogs,
  useRemote,
} from "../../components/school/Shared";
import { enrollmentService } from "../../services/enrollmentService";
import { payrollService } from "../../services/payrollService";
import { allPages, schoolApi } from "../../services/schoolApi";
import {
  studentStates,
  type AcademicFilter,
  type Enrollment,
  type Payroll,
} from "../../types/school";

export function EnrollmentReportPage() {
  const [filter, setFilter] = useState<AcademicFilter>({
      year: "",
      grade: "",
      section: "",
    }),
    [status, setStatus] = useState("Activo"),
    [page, setPage] = useState(1),
    [printRows, setPrintRows] = useState<Enrollment[] | null>(null);
  const catalogs = useCatalogs(),
    action = useAction(),
    list = useRemote(
      () => enrollmentService.list({ ...filter, status, page }),
      [filter.year, filter.grade, filter.section, status, page],
    );
  const headers = [
    "Código",
    "Estudiante",
    "Año",
    "Grado",
    "Sección",
    "Matrícula",
    "Estado",
  ];
  const values = (e: Enrollment) => [
    e.code,
    e.student_name,
    e.year_number,
    e.grade_name,
    e.section_name,
    e.number,
    e.status,
  ];
  return (
    <>
      <PageHeader
        title="Estudiantes por sección"
        eyebrow="Reportes de matrícula"
        back
        actions={
          <>
            <ExportButtons kind="enrollments" query={{...filter,status}} disabled={action.busy}/>
            <button
              className="btn secondary"
              disabled={action.busy}
              onClick={() =>
                action.execute(async () => {
                  const rows = await allPages<Enrollment>("enrollments", {
                    ...filter,
                    status,
                  });
                  csvDownload(
                    "estudiantes-seccion.csv",
                    headers,
                    rows.map(values),
                  );
                  action.setNotice(`${rows.length} registros exportados.`);
                })
              }
            >
              Exportar CSV
            </button>
            <button
              className="btn primary"
              disabled={action.busy}
              onClick={() =>
                action.execute(async () =>
                  setPrintRows(
                    await allPages<Enrollment>("enrollments", {
                      ...filter,
                      status,
                    }),
                  ),
                )
              }
            >
              Vista imprimible / PDF
            </button>
          </>
        }
      />
      <Feedback
        error={action.error || list.error || catalogs.error}
        notice={action.notice}
      />
      <Panel>
        {catalogs.data && (
          <AcademicFilters
            all
            catalogs={catalogs.data}
            value={filter}
            onChange={(v) => {
              setFilter(v);
              setPage(1);
            }}
          />
        )}
        <Field label="Estado de matrícula">
          <select
            value={status}
            onChange={(e) => {
              setStatus(e.target.value);
              setPage(1);
            }}
          >
            <option value="">Todos</option>
            {studentStates.map((s) => (
              <option key={s}>{s}</option>
            ))}
          </select>
        </Field>
        {list.loading ? (
          <Loading />
        ) : (
          list.data && (
            <>
              <p>
                <b>{list.data.total}</b> matrículas encontradas.
              </p>
              <ReportTable
                headers={headers}
                rows={list.data.items.map(values)}
              />
              <Pager result={list.data} onPage={setPage} />
            </>
          )
        )}
      </Panel>
      <Modal
        open={printRows !== null}
        title="Reporte de estudiantes por sección"
        width="wide"
        onClose={() => setPrintRows(null)}
      >
        <div className="modal-body print-document">
          <h2>I.E. Santa Ana, Chincha Alta · Estudiantes por sección</h2>
          <DocumentIdentity/>
          <p>
            {printRows?.length} estudiantes · Emitido el {today()}
          </p>
          <ReportTable headers={headers} rows={(printRows || []).map(values)} />
        </div>
        <footer className="modal-actions no-print">
          <button className="btn primary" onClick={() => window.print()}>
            Imprimir / Guardar como PDF
          </button>
        </footer>
      </Modal>
    </>
  );
}
export function ReportTable({
  headers,
  rows,
}: {
  headers: string[];
  rows: (string | number)[][];
}) {
  return rows.length ? (
    <div className="table-wrap">
      <table>
        <thead>
          <tr>
            {headers.map((h) => (
              <th key={h}>{h}</th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map((r, i) => (
            <tr key={i}>
              {r.map((v, j) => (
                <td key={j}>{v}</td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  ) : (
    <Empty title="Sin registros para este reporte" />
  );
}
export function PayrollsPage() {
  const {user, loading} = useAccess();
  if (loading) return <Loading/>;
  if (!user?.permissions.includes('payroll.read')) return <><PageHeader title="Nómina de matrícula"/><Panel><p>Inicie sesión con una cuenta emisora para generar, consultar y enviar nóminas.</p><Link className="btn primary" to="/acceso">Mi sesión</Link> <Link className="btn secondary" to="/matricula/nominas-recibidas">Nóminas recibidas</Link></Panel></>;
  return <PayrollsContent/>;
}
function PayrollsContent() {
  const {readOnlyYear}=useDemo();
  const [filter, setFilter] = useState<AcademicFilter>({
      year: "",
      grade: "",
      section: "",
    }),
    [type, setType] = useState("Regular"),
    [responsible, setResponsible] = useState(""),
    [resolution, setResolution] = useState(""),
    [date, setDate] = useState(today()),
    [page, setPage] = useState(1),
    [preview, setPreview] = useState<Payroll | null>(null);
  const catalogs = useCatalogs(),
    action = useAction(),
    list = useRemote(
      () => payrollService.list({ ...filter, type, page }),
      [filter.year, filter.grade, filter.section, type, page],
    );
  const generate = () =>
    action.execute(async () => {
      if (readOnlyYear) return;
      const previous = await payrollService.list({
        ...filter,
        type,
        page: 1,
        size: 100,
      });
      const latest = Math.max(
        0,
        ...previous.items.map((p) => Number(p.version)),
      );
      if (
        latest &&
        !window.confirm(
          `Ya existe la versión ${latest}. ¿Generar y conservar una nueva versión de esta nómina?`,
        )
      )
        return;
      const p = await payrollService.create({
        year_id: filter.year,
        grade_id: filter.grade,
        section_id: filter.section,
        type,
        responsible,
        resolution,
        date,
        expected_version: latest,
      });
      setPreview(p);
      list.reload();
      action.setNotice(`Nómina ${p.number}, versión ${p.version}, guardada.`);
    });
  return (
    <>
      <PageHeader
        title="Nómina de matrícula"
        eyebrow="Matrícula"
        back
        description="Cada generación conserva una instantánea de los estudiantes y los datos de aprobación."
      />
      <Feedback
        error={action.error || list.error || catalogs.error}
        notice={action.notice}
      />
      <Panel>
        {catalogs.data && (
          <AcademicFilters
            catalogs={catalogs.data}
            value={filter}
            onChange={(v) => {
              setFilter(v);
              setPage(1);
            }}
          />
        )}
        <div className="form-grid">
          <Field label="Tipo de nómina">
            <select
              value={type}
              onChange={(e) => {
                setType(e.target.value);
                setPage(1);
              }}
            >
              <option>Regular</option>
              <option>Adicional</option>
            </select>
          </Field>
          <Field label="Responsable de aprobación">
            <input
              maxLength={180}
              value={responsible}
              onChange={(e) => setResponsible(e.target.value)}
            />
          </Field>
          <Field label="Resolución institucional">
            <input
              maxLength={180}
              value={resolution}
              onChange={(e) => setResolution(e.target.value)}
            />
          </Field>
          <Field label="Fecha de aprobación">
            <input
              type="date"
              value={date}
              onChange={(e) => setDate(e.target.value)}
            />
          </Field>
        </div>
        {!readOnlyYear&&<button
          className="btn primary"
          disabled={
            action.busy ||
            !filter.year ||
            !filter.grade ||
            !filter.section ||
            !responsible ||
            !resolution ||
            !date
          }
          onClick={generate}
        >
          Generar nómina
        </button>}
      </Panel>
      <Panel>
        <h2>Historial de nóminas</h2>
        {list.loading ? (
          <Loading />
        ) : (
          list.data && (
            <>
              <div className="table-wrap">
                <table>
                  <thead>
                    <tr>
                      <th>Número</th>
                      <th>Grado / sección</th>
                      <th>Versión</th>
                      <th>Fecha / estado</th>
                      <th>Vista</th>
                    </tr>
                  </thead>
                  <tbody>
                    {list.data.items.map((p) => (
                      <tr key={p.id}>
                        <td>{p.number}</td>
                        <td>
                          {p.grade_name} / {p.section_name}
                        </td>
                        <td>
                          {p.version} · {p.type}
                        </td>
                        <td>
                          {p.date} · {p.status}
                        </td>
                        <td>
                          <button
                            className="btn secondary"
                            onClick={() =>
                              action.execute(async () =>
                                setPreview(await payrollService.get(p.id)),
                              )
                            }
                          >
                            Ver / imprimir
                          </button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              {!list.data.items.length && (
                <Empty title="Sin nóminas generadas" />
              )}
              <Pager result={list.data} onPage={setPage} />
            </>
          )
        )}
      </Panel>
      <PayrollPreview preview={preview} onClose={() => setPreview(null)} onSend={!readOnlyYear?() => action.execute(async () => {
        if (!preview || !window.confirm(`Confirmar envío interno\nAño: ${preview.year_number}\nGrado: ${preview.grade_name}\nSección: ${preview.section_name}\nNúmero: ${preview.number}\nVersión: ${preview.version}`)) return;
        setPreview(await schoolApi<Payroll>('payroll-send', {}, {payroll_id: preview.id, version: Number(preview.version)}));
        list.reload(); action.setNotice('Versión enviada a la bandeja interna.');
      }):undefined} busy={action.busy} error={action.error}/>

    </>
  );
}

export function PayrollPreview({preview, onClose, onSend, busy, error}: {preview: Payroll|null; onClose: () => void; onSend?: () => void; busy?: boolean; error?: string}) {
  return (
      <Modal
        open={!!preview}
        title="Vista previa de nómina"
        width="wide"
        onClose={onClose}
      >
        <Feedback error={error}/>{preview && (
          <div className="modal-body print-document">
            <h2>I.E. Santa Ana, Chincha Alta · Nómina {preview.number}</h2>
            <DocumentIdentity/>
            <p>
              {preview.year_number} · {preview.grade_name} · Sección{" "}
              {preview.section_name} · {preview.type} · Versión{" "}
              {preview.version}
            </p>
            <p>
              Responsable: {preview.responsible} · Resolución:{" "}
              {preview.resolution} · {preview.date}
            </p>
            <p>
              {preview.students.length} estudiantes · Estado {preview.status}
            </p>
            {preview.delivery && <p>Enviada por {preview.delivery.sender_name} · {preview.delivery.sent_at}</p>}
            <ReportTable
              headers={["N.º", "Código", "Apellidos y nombres"]}
              rows={preview.students.map((s, i) => [
                i + 1,
                s.student_code,
                s.student_name,
              ])}
            />
          </div>
        )}
        <footer className="modal-actions no-print">
          {preview && <ExportButtons kind={onSend?'payroll':'inbox'} query={{id:preview.id}} csv/>}
          {onSend && preview && <button className="btn primary" disabled={busy || preview.status === 'Enviada'} onClick={onSend}>{preview.status === 'Enviada' ? 'Versión enviada' : 'Enviar nómina'}</button>}
          <button className="btn primary" onClick={() => window.print()}>
            Imprimir / Guardar como PDF
          </button>
        </footer>
      </Modal>
  );
}
