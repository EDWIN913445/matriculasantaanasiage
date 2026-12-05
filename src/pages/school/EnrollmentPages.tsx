import { useAccess } from '../../context/AccessContext';
import { useDemo } from '../../context/DemoContext';
import { routeAllowed } from '../../services/permissions';
import { useState } from "react";
import { Link } from "react-router-dom";
import { Empty, Field, Loading, PageHeader } from "../../components/ui";
import {
  AcademicFilters,
  Feedback,
  Pager,
  Panel,
  StudentPicker,
  today,
  useAction,
  useCatalogs,
  useRemote,
} from "../../components/school/Shared";
import { EnrollmentPaymentStep } from "../../components/school/EnrollmentPaymentStep";
import { enrollmentService } from "../../services/enrollmentService";
import { schoolApi } from "../../services/schoolApi";
import type { AcademicFilter, Catalogs, Enrollment, Student } from "../../types/school";

const links = [
  [
    "individual",
    "Matrícula individual",
    "Identificar, asignar vacante y confirmar.",
  ],
  [
    "continuidad",
    "Matrícula por continuidad",
    "Trasladar la matrícula de un año a otro.",
  ],
  [
    "pagos",
    "Pagos de matrícula",
    "Registrar y confirmar pagos por QR (Yape/Plin).",
  ],
  [
    "traslados",
    "Gestión de traslados",
    "Instituciones de procedencia y destino y documentos presentados.",
  ],
  [
    "reportes/estudiantes-seccion",
    "Estudiantes por sección",
    "Consultar, imprimir y exportar a CSV.",
  ],
  [
    "nomina",
    "Nómina de matrícula",
    "Generar versiones con detalle y aprobación.",
  ],
  [
    "cambio-seccion",
    "Cambio de sección",
    "Cambiar de aula conservando el historial.",
  ],
];
export function EnrollmentPanel() {
  const {user}=useAccess();
  const {selectedYearId}=useDemo();
  const summary = useRemote(
    () =>
      schoolApi<{ students: number; enrollments: number; payrolls: number }>(
        "summary",
        {year_id:selectedYearId},
      ),
    [selectedYearId],
  );
  return (
    <>
      <PageHeader
        title="Matrícula"
        eyebrow="Gestión escolar"
        description="Organiza la trayectoria escolar y consulta los registros generados."
      />
      <Feedback error={summary.error} />
      {summary.data && (
        <div className="stat-row">
          <div>
            <b>{summary.data.students}</b> estudiantes
          </div>
          <div>
            <b>{summary.data.enrollments}</b> matrículas activas del año consultado
          </div>
          <div>
            <b>{summary.data.payrolls}</b> nóminas generadas
          </div>
        </div>
      )}
      <div className="dashboard-grid">
        {links.filter(([path])=>routeAllowed(user,`/matricula/${path}`)).map(([path, title, description]) => (
          <Link className="module-card" to={`/matricula/${path}`} key={path}>
            <span className="card-copy">
              <b>{title}</b>
              <small>{description}</small>
            </span>
            <span aria-hidden>→</span>
          </Link>
        ))}
      </div>
    </>
  );
}
export interface EnrollmentDraft extends AcademicFilter {
  phase_id: string;
  enrollment_date: string;
  enrollment_type: string;
  observations: string;
  exemptions: string;
}
export const emptyEnrollment = (): EnrollmentDraft => ({
  year: "",
  grade: "",
  section: "",
  phase_id: "",
  enrollment_date: today(),
  enrollment_type: "Ingreso",
  observations: "",
  exemptions: "",
});
export function enrollmentPayload(d: EnrollmentDraft) {
  return { ...d, year_id: d.year, grade_id: d.grade, section_id: d.section };
}
export function EnrollmentFields({
  draft,
  setDraft,
  catalogs,
}: {
  draft: EnrollmentDraft;
  setDraft: (d: EnrollmentDraft) => void;
  catalogs: Catalogs;
}) {
  const { readOnlyYear } = useDemo();
  const capacity = useRemote(
    () =>
      draft.year && draft.section
        ? schoolApi<{ capacity: number; available: number }>("capacity", {
            year_id: draft.year,
            section_id: draft.section,
          })
        : Promise.resolve(null),
    [draft.year, draft.section],
  );
  return (
    <fieldset className="school-fieldset" disabled={readOnlyYear}>
      <AcademicFilters
        catalogs={catalogs}
        value={draft}
        onChange={(v) => setDraft({ ...draft, ...v })}
      />
      <div className="form-grid three">
        <Field label="Fase" required>
          <select
            required
            value={draft.phase_id}
            onChange={(e) => setDraft({ ...draft, phase_id: e.target.value })}
          >
            <option value="">Seleccione</option>
            {catalogs.phases.map((p) => (
              <option key={p.id} value={p.id}>
                {p.description} · {p.status_name}
              </option>
            ))}
          </select>
        </Field>
        <Field label="Fecha de matrícula" required>
          <input
            type="date"
            required
            value={draft.enrollment_date}
            onChange={(e) =>
              setDraft({ ...draft, enrollment_date: e.target.value })
            }
          />
        </Field>
        <Field label="Tipo">
          <select
            value={draft.enrollment_type}
            onChange={(e) =>
              setDraft({ ...draft, enrollment_type: e.target.value })
            }
          >
            {["Ingreso", "Continuidad", "Traslado"].map((t) => (
              <option key={t}>{t}</option>
            ))}
          </select>
        </Field>
      </div>
      <Feedback error={capacity.error} />
      {capacity.loading && draft.section ? (
        <p role="status">Consultando vacantes…</p>
      ) : (
        capacity.data && (
          <div className="school-message">
            {capacity.data.available} vacantes disponibles de{" "}
            {capacity.data.capacity}. Se comprobarán nuevamente al confirmar.
          </div>
        )
      )}
    </fieldset>
  );
}
export function IndividualEnrollmentPage() {
  const {readOnlyYear}=useDemo();
  const [step, setStep] = useState(0),
    [student, setStudent] = useState<Student | null>(null),
    [draft, setDraft] = useState(emptyEnrollment),
    [guardian, setGuardian] = useState(""),
    [result, setResult] = useState(""),
    [created, setCreated] = useState<Enrollment | null>(null);
  const catalogs = useCatalogs(),
    action = useAction();
  return (
    <>
      <PageHeader
        title="Matrícula individual"
        eyebrow="Matrícula"
        back
        description="Complete los pasos para registrar una matrícula y su pago con el QR institucional."
      />
      <Feedback error={action.error || catalogs.error} notice={result} />
      <Panel>
        <ol className="school-steps">
          {["Identificar", "Destino", "Observaciones", "Confirmar", "Pago"].map(
            (x, i) => (
              <li key={x} className={step === i ? "active" : ""}>
                {i + 1}. {x}
              </li>
            ),
          )}
        </ol>
        {student && step < 4 && (
          <div className="school-message">
            {student.last_name} {student.first_name} · {student.code}
          </div>
        )}
        {step === 0 && (
          <StudentPicker
            onSelect={(s) => {
              setStudent(s);
              setGuardian(s.guardians.find((g) => g.is_primary)?.id || "");
              setStep(1);
              setResult("");
            }}
          />
        )}
        {step === 1 && catalogs.data && (
          <EnrollmentFields
            draft={draft}
            setDraft={setDraft}
            catalogs={catalogs.data}
          />
        )}{" "}
        {step === 2 && (
          <div className="form-grid">
            <Field label="Observaciones">
              <textarea
                disabled={readOnlyYear}
                maxLength={1000}
                value={draft.observations}
                onChange={(e) =>
                  setDraft({ ...draft, observations: e.target.value })
                }
              />
            </Field>
            <Field label="Exoneraciones, si corresponde">
              <textarea
                disabled={readOnlyYear}
                maxLength={1000}
                value={draft.exemptions}
                onChange={(e) =>
                  setDraft({ ...draft, exemptions: e.target.value })
                }
              />
            </Field>
          </div>
        )}
        {step === 3 && student && (
          <>
            <dl className="school-summary">
              <dt>Año / grado / sección</dt>
              <dd>
                {
                  catalogs.data?.years.find((y) => y.id === draft.year)
                    ?.year_number
                }{" "}
                ·{" "}
                {
                  catalogs.data?.grades.find((g) => g.id === draft.grade)
                    ?.grade_name
                }{" "}
                ·{" "}
                {
                  catalogs.data?.sections.find((s) => s.id === draft.section)
                    ?.section_name
                }
              </dd>
              <dt>Fecha y tipo</dt>
              <dd>
                {draft.enrollment_date} · {draft.enrollment_type}
              </dd>
              <dt>Observaciones / exoneraciones</dt>
              <dd>
                {draft.observations || "Sin observaciones"} /{" "}
                {draft.exemptions || "Sin exoneraciones"}
              </dd>
            </dl>
            <Field label="Representante legal">
              <select
                disabled={readOnlyYear}
                value={guardian}
                onChange={(e) => setGuardian(e.target.value)}
              >
                {student.guardians.map((g) => (
                  <option key={g.id} value={g.id}>
                    {g.name} · {g.relationship}
                  </option>
                ))}
              </select>
            </Field>
            <p>
              Para actualizar los datos del representante, edite la ficha en{" "}
              <Link to="/estudiantes">Estudiantes</Link> antes de matricular.
            </p>
          </>
        )}
        {step === 4 && created && (
          <EnrollmentPaymentStep
            enrollmentId={created.id}
            enrollmentNumber={created.number}
            yearId={created.year_id}
            onFinish={(message) => {
              setResult(message);
              setCreated(null);
              setStep(0);
            }}
          />
        )}
        {step < 4 && <div className="panel-actions">
          {step > 0 && (
            <button
              className="btn secondary"
              disabled={action.busy}
              onClick={() => setStep(step - 1)}
            >
              Anterior
            </button>
          )}
          {step > 0 && step < 3 && (
            <button
              className="btn primary"
              disabled={
                !draft.year ||
                !draft.grade ||
                !draft.section ||
                !draft.phase_id ||
                !draft.enrollment_date
              }
              onClick={() => setStep(step + 1)}
            >
              Continuar
            </button>
          )}
          {step === 3 && !readOnlyYear && (
            <button
              className="btn primary"
              disabled={action.busy || !guardian}
              onClick={() =>
                action.execute(async () => {
                  const r = await enrollmentService.create({
                    ...enrollmentPayload(draft),
                    student_id: student!.id,
                    guardian_id: guardian,
                  });
                  setResult(`Matrícula ${r.number} registrada. Elija cómo queda el pago.`);
                  setCreated(r);
                  setStudent(null);
                  setStep(4);
                })
              }
            >
              {action.busy ? "Registrando…" : "Confirmar matrícula"}
            </button>
          )}
        </div>}
      </Panel>
    </>
  );
}
export function ContinuityPage() {
  const {readOnlyYear}=useDemo();
  const catalogs = useCatalogs(),
    action = useAction();
  const [source, setSource] = useState(""),
    [draft, setDraft] = useState<EnrollmentDraft>({
      ...emptyEnrollment(),
      enrollment_type: "Continuidad",
    }),
    [page, setPage] = useState(1),
    [selected, setSelected] = useState<string[]>([]),
    [results, setResults] = useState<
      { student_id: string; ok: boolean; message: string }[]
    >([]);
  const list = useRemote(
    () =>
      source && draft.year
        ? enrollmentService.candidates({ source, target: draft.year, page })
        : Promise.resolve(null),
    [source, draft.year, page],
  );
  const toggle = (id: string) =>
    setSelected((s) =>
      s.includes(id) ? s.filter((x) => x !== id) : [...s, id],
    );
  const eligible =
    list.data?.items.filter((s) => s.eligibility === "Elegible") || [];
  return (
    <>
      <PageHeader
        title="Matrícula por continuidad"
        eyebrow="Matrícula"
        back
        description="Selección por páginas, hasta 100 estudiantes por proceso. Cada resultado queda explicado."
      />
      <Feedback error={action.error || catalogs.error || list.error} />
      <Panel>
        {catalogs.data && (
          <>
            <Field label="Año de origen">
              <select
                value={source}
                onChange={(e) => {
                  setSource(e.target.value);
                  setSelected([]);
                  setPage(1);
                }}
              >
                <option value="">Seleccione</option>
                {catalogs.data.years.map((y) => (
                  <option key={y.id} value={y.id}>
                    {y.year_number}
                  </option>
                ))}
              </select>
            </Field>
            <h2>Destino</h2>
            <EnrollmentFields
              catalogs={catalogs.data}
              draft={draft}
              setDraft={(d) => {
                setDraft({ ...d, enrollment_type: "Continuidad" });
                if (d.year !== draft.year) {
                  setSelected([]);
                  setPage(1);
                }
              }}
            />
          </>
        )}
        {list.loading ? (
          <Loading />
        ) : list.data ? (
          <>
            <p>
              {selected.length} estudiantes seleccionados (se conservan al
              cambiar de página).
            </p>
            <div className="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>
                      <label>
                        <input
                          aria-label="Seleccionar elegibles de esta página"
                          type="checkbox"
                          disabled={readOnlyYear}
                          checked={
                            !!eligible.length &&
                            eligible.every((s) => selected.includes(s.id))
                          }
                          onChange={(e) =>
                            setSelected((s) =>
                              e.target.checked
                                ? [
                                    ...new Set([
                                      ...s,
                                      ...eligible.map((x) => x.id),
                                    ]),
                                  ]
                                : s.filter(
                                    (id) => !eligible.some((x) => x.id === id),
                                  ),
                            )
                          }
                        />{" "}
                        Página
                      </label>
                    </th>
                    <th>Estudiante</th>
                    <th>Código</th>
                    <th>Elegibilidad</th>
                  </tr>
                </thead>
                <tbody>
                  {list.data.items.map((s) => (
                    <tr key={s.id}>
                      <td>
                        <input
                          type="checkbox"
                          aria-label={`Seleccionar ${s.last_name} ${s.first_name}`}
                          disabled={readOnlyYear||s.eligibility !== "Elegible"}
                          checked={selected.includes(s.id)}
                          onChange={() => toggle(s.id)}
                        />
                      </td>
                      <td>
                        {s.last_name} {s.first_name}
                      </td>
                      <td>{s.code}</td>
                      <td>{s.eligibility}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {!list.data.items.length && <Empty />}
            <Pager result={list.data} onPage={setPage} />
            {!readOnlyYear&&<button
              className="btn primary"
              disabled={
                action.busy ||
                !selected.length ||
                selected.length > 100 ||
                !draft.section ||
                !draft.phase_id
              }
              onClick={() => {
                if (
                  window.confirm(
                    `¿Matricular a ${selected.length} estudiantes en el destino seleccionado?`,
                  )
                )
                  action.execute(async () => {
                    const r = await enrollmentService.continuity({
                      ...enrollmentPayload(draft),
                      source,
                      student_ids: selected,
                    });
                    setResults(r.results);
                    setSelected([]);
                    list.reload();
                  });
              }}
            >
              Confirmar continuidad
            </button>}
          </>
        ) : (
          <Empty title="Seleccione origen y destino" />
        )}
      </Panel>
      {results.length > 0 && (
        <Panel>
          <h2>Resultado por estudiante</h2>
          {results.map((r) => (
            <p
              key={r.student_id}
              className={r.ok ? "text-success" : "text-error"}
            >
              {r.ok ? "Registrado" : "No registrado"} · {r.student_id} ·{" "}
              {r.message}
            </p>
          ))}
        </Panel>
      )}
    </>
  );
}
