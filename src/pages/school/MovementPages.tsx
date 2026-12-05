import { useState } from "react";
import { useDemo } from '../../context/DemoContext';
import { Empty, Field, Loading, Modal, PageHeader } from "../../components/ui";
import {
  Feedback,
  Pager,
  Panel,
  StudentPicker,
  today,
  useAction,
  useCatalogs,
  useRemote,
} from "../../components/school/Shared";
import { schoolApi } from "../../services/schoolApi";
import { enrollmentService } from "../../services/enrollmentService";
import type {
  Enrollment,
  Institution,
  Page,
  SectionChange,
  Student,
  Transfer,
} from "../../types/school";

function InstitutionPicker({
  onSelect,
}: {
  onSelect: (i: Institution) => void;
}) {
  const [search, setSearch] = useState(""),
    [department, setDepartment] = useState(""),
    [page, setPage] = useState(1);
  const catalogs = useCatalogs();
  const list = useRemote(
    () =>
      schoolApi<Page<Institution>>("institutions", {
        search,
        department,
        page,
        size: 5,
      }),
    [search, department, page],
  );
  return (
    <div>
      <h3>Institución de origen o destino</h3>
      <div className="form-grid">
        <Field label="Código modular o nombre">
          <input
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
          />
        </Field>
        <Field label="Departamento">
          <select
            value={department}
            onChange={(e) => {
              setDepartment(e.target.value);
              setPage(1);
            }}
          >
            <option value="">Todos</option>
            {catalogs.data?.departments.map((d) => (
              <option key={d}>{d}</option>
            ))}
          </select>
        </Field>
      </div>
      <Feedback error={list.error || catalogs.error} />
      {list.loading ? (
        <Loading />
      ) : (
        list.data && (
          <>
            <div className="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>Código</th>
                    <th>Nombre</th>
                    <th>Departamento</th>
                    <th>Acción</th>
                  </tr>
                </thead>
                <tbody>
                  {list.data.items.map((i) => (
                    <tr key={i.id}>
                      <td>{i.code}</td>
                      <td>{i.name}</td>
                      <td>{i.department}</td>
                      <td>
                        <button
                          type="button"
                          className="btn secondary"
                          onClick={() => onSelect(i)}
                        >
                          Seleccionar institución
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {!list.data.items.length && <Empty />}
            <Pager result={list.data} onPage={setPage} />
          </>
        )
      )}
    </div>
  );
}
function EnrollmentPicker({
  studentId,
  onSelect,
}: {
  studentId?: string;
  onSelect: (e: Enrollment) => void;
}) {
  const [search, setSearch] = useState(""),
    [page, setPage] = useState(1);
  const list = useRemote(
    () =>
      enrollmentService.list({
        search,
        status: "Activo",
        page,
        ...(studentId ? { student_id: studentId } : {}),
      }),
    [search, page, studentId],
  );
  return (
    <>
      <Field label="Buscar matrícula activa por nombre, documento o código">
        <input
          value={search}
          onChange={(e) => {
            setSearch(e.target.value);
            setPage(1);
          }}
        />
      </Field>
      <Feedback error={list.error} />
      {list.loading ? (
        <Loading />
      ) : (
        list.data && (
          <>
            <div className="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>Estudiante</th>
                    <th>Año</th>
                    <th>Grado / sección actual</th>
                    <th>Acción</th>
                  </tr>
                </thead>
                <tbody>
                  {list.data.items.map((e) => (
                    <tr key={e.id}>
                      <td>
                        {e.student_name} · {e.code}
                      </td>
                      <td>{e.year_number}</td>
                      <td>
                        {e.grade_name} / {e.section_name}
                      </td>
                      <td>
                        <button
                          type="button"
                          className="btn secondary"
                          onClick={() => onSelect(e)}
                        >
                          Seleccionar matrícula
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {!list.data.items.length && <Empty />}
            <Pager result={list.data} onPage={setPage} />
          </>
        )
      )}
    </>
  );
}
export function TransfersPage() {
  const {selectedYearId}=useDemo();
  const [search, setSearch] = useState(""),
    [type, setType] = useState(""),
    [status, setStatus] = useState(""),
    [page, setPage] = useState(1),
    [open, setOpen] = useState(false),
    [detail, setDetail] = useState<Transfer | null>(null);
  const [student, setStudent] = useState<Student | null>(null),
    [enrollment, setEnrollment] = useState<Enrollment | null>(null),
    [institution, setInstitution] = useState<Institution | null>(null),
    [draft, setDraft] = useState({
      type: "Salida",
      date: today(),
      resolution: "",
      observations: "",
      documents: [] as string[],
    });
  const action = useAction(),
    list = useRemote(
      () =>
        schoolApi<Page<Transfer>>("transfers", { search, type, status, page }),
      [search, type, status, page, selectedYearId],
    );
  const docs = [
    "DNI",
    "Ficha única de matrícula",
    "Certificado de estudios",
    "Otro",
  ];
  return (
    <>
      <PageHeader
        title="Gestión de traslados"
        eyebrow="Matrícula"
        back
        actions={
          <button
            className="btn primary"
            onClick={() => {
              setStudent(null);
              setEnrollment(null);
              setInstitution(null);
              setDraft({
                type: "Salida",
                date: today(),
                resolution: "",
                observations: "",
                documents: [],
              });
              action.setError("");
              setOpen(true);
            }}
          >
            Agregar traslado
          </button>
        }
      />
      <Feedback error={action.error || list.error} notice={action.notice} />
      <Panel>
        <div className="form-grid three">
          <Field label="Buscar estudiante">
            <input
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setPage(1);
              }}
            />
          </Field>
          <Field label="Tipo">
            <select
              value={type}
              onChange={(e) => {
                setType(e.target.value);
                setPage(1);
              }}
            >
              <option value="">Todos</option>
              <option>Ingreso</option>
              <option>Salida</option>
            </select>
          </Field>
          <Field label="Estado">
            <select
              value={status}
              onChange={(e) => {
                setStatus(e.target.value);
                setPage(1);
              }}
            >
              <option value="">Todos</option>
              <option>Registrado</option>
              <option>Aplicado</option>
            </select>
          </Field>
        </div>
        {list.loading ? (
          <Loading />
        ) : (
          list.data && (
            <>
              <div className="table-wrap">
                <table>
                  <thead>
                    <tr>
                      <th>Estudiante</th>
                      <th>Tipo / institución</th>
                      <th>Fecha</th>
                      <th>Estado</th>
                      <th>Acción</th>
                    </tr>
                  </thead>
                  <tbody>
                    {list.data.items.map((t) => (
                      <tr key={t.id}>
                        <td>{t.student_name}</td>
                        <td>
                          {t.type} · {t.institution_name}
                        </td>
                        <td>{t.date}</td>
                        <td>{t.status}</td>
                        <td>
                          <button
                            className="btn secondary"
                            onClick={() =>
                              action.execute(async () =>
                                setDetail(
                                  await schoolApi<Transfer>("transfers", {
                                    id: t.id,
                                  }),
                                ),
                              )
                            }
                          >
                            Consultar
                          </button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              {!list.data.items.length && <Empty />}
              <Pager result={list.data} onPage={setPage} />
            </>
          )
        )}
      </Panel>
      <Modal
        open={open}
        title="Registrar traslado"
        width="wide"
        onClose={() => {
          if (
            !action.busy &&
            window.confirm("¿Descartar el traslado sin guardar?")
          )
            setOpen(false);
        }}
      >
        <div className="modal-body">
          <Feedback error={action.error} />
          <Field label="Tipo de traslado">
            <select
              value={draft.type}
              onChange={(e) => {
                setDraft({ ...draft, type: e.target.value });
                setStudent(null);
                setEnrollment(null);
              }}
            >
              <option>Salida</option>
              <option>Ingreso</option>
            </select>
          </Field>
          {draft.type === "Salida" ? (
            enrollment ? (
              <p className="school-message">
                {enrollment.student_name} · {enrollment.grade_name}{" "}
                {enrollment.section_name}{" "}
                <button
                  className="btn secondary"
                  onClick={() => setEnrollment(null)}
                >
                  Cambiar estudiante
                </button>
              </p>
            ) : (
              <EnrollmentPicker onSelect={setEnrollment} />
            )
          ) : student ? (
            <p className="school-message">
              {student.last_name} {student.first_name}{" "}
              <button
                className="btn secondary"
                onClick={() => setStudent(null)}
              >
                Cambiar estudiante
              </button>
            </p>
          ) : (
            <StudentPicker onSelect={setStudent} />
          )}{" "}
          {institution ? (
            <p className="school-message">
              {institution.code} · {institution.name} · {institution.department}{" "}
              <button
                className="btn secondary"
                onClick={() => setInstitution(null)}
              >
                Cambiar institución
              </button>
            </p>
          ) : (
            <InstitutionPicker onSelect={setInstitution} />
          )}
          <div className="form-grid">
            <Field label="Fecha">
              <input
                type="date"
                value={draft.date}
                onChange={(e) => setDraft({ ...draft, date: e.target.value })}
              />
            </Field>
            <Field label="Resolución">
              <input
                maxLength={180}
                value={draft.resolution}
                onChange={(e) =>
                  setDraft({ ...draft, resolution: e.target.value })
                }
              />
            </Field>
            <Field label="Observación">
              <textarea
                maxLength={1000}
                value={draft.observations}
                onChange={(e) =>
                  setDraft({ ...draft, observations: e.target.value })
                }
              />
            </Field>
          </div>
          <fieldset className="school-fieldset">
            <legend>Documentos presentados</legend>
            {docs.map((d) => (
              <label className="school-check" key={d}>
                <input
                  type="checkbox"
                  checked={draft.documents.includes(d)}
                  onChange={(e) =>
                    setDraft({
                      ...draft,
                      documents: e.target.checked
                        ? [...draft.documents, d]
                        : draft.documents.filter((x) => x !== d),
                    })
                  }
                />
                {d}
              </label>
            ))}
          </fieldset>
          <p className="muted">
            La salida actualiza únicamente la matrícula seleccionada. El
            ingreso habilita al estudiante para una matrícula individual
            posterior.
          </p>
        </div>
        <footer className="modal-actions">
          <button
            className="btn primary"
            disabled={
              action.busy ||
              !institution ||
              !(enrollment || student) ||
              !draft.resolution ||
              !draft.documents.length
            }
            onClick={() =>
              action.execute(async () => {
                await schoolApi(
                  "transfers",
                  {},
                  {
                    ...draft,
                    student_id: enrollment?.student_id || student?.id,
                    enrollment_id: enrollment?.id,
                    institution_id: institution?.id,
                  },
                );
                setOpen(false);
                list.reload();
                action.setNotice(
                  "Traslado guardado con sus documentos e historial.",
                );
              })
            }
          >
            Guardar traslado
          </button>
        </footer>
      </Modal>
      <Modal
        open={!!detail}
        title="Consulta de traslado"
        onClose={() => setDetail(null)}
      >
        <div className="modal-body">
          {detail && (
            <dl className="school-summary">
              <dt>Estudiante</dt>
              <dd>{detail.student_name}</dd>
              <dt>Institución y tipo</dt>
              <dd>
                {detail.institution_name} · {detail.type}
              </dd>
              <dt>Fecha / resolución</dt>
              <dd>
                {detail.date} · {detail.resolution}
              </dd>
              <dt>Estado</dt>
              <dd>{detail.status}</dd>
              <dt>Observación</dt>
              <dd>{detail.observations || "Sin observación"}</dd>
              <dt>Documentos</dt>
              <dd>{detail.documents.join(", ")}</dd>
            </dl>
          )}
        </div>
      </Modal>
    </>
  );
}
export function SectionChangesPage() {
  const {selectedYearId}=useDemo();
  const [page, setPage] = useState(1),
    [open, setOpen] = useState(false),
    [enrollment, setEnrollment] = useState<Enrollment | null>(null),
    [section, setSection] = useState(""),
    [date, setDate] = useState(today()),
    [resolution, setResolution] = useState(""),
    [observations, setObservations] = useState("");
  const action = useAction(),
    catalogs = useCatalogs(),
    list = useRemote(
      () => schoolApi<Page<SectionChange>>("section-changes", { page }),
      [page, selectedYearId],
    );
  const capacity = useRemote(
    () =>
      enrollment && section
        ? schoolApi<{ available: number }>("capacity", {
            year_id: enrollment.year_id,
            section_id: section,
          })
        : Promise.resolve(null),
    [enrollment?.year_id, section],
  );
  return (
    <>
      <PageHeader
        title="Cambio de sección"
        eyebrow="Matrícula"
        back
        actions={
          <button
            className="btn primary"
            onClick={() => {
              setEnrollment(null);
              setSection("");
              setResolution("");
              setObservations("");
              setDate(today());
              action.setError("");
              setOpen(true);
            }}
          >
            Agregar cambio
          </button>
        }
      />
      <Feedback
        error={action.error || list.error || catalogs.error}
        notice={action.notice}
      />
      <Panel>
        {list.loading ? (
          <Loading />
        ) : (
          list.data && (
            <>
              <div className="table-wrap">
                <table>
                  <thead>
                    <tr>
                      <th>Estudiante</th>
                      <th>Sección anterior → nueva</th>
                      <th>Fecha</th>
                      <th>Resolución</th>
                      <th>Observación</th>
                    </tr>
                  </thead>
                  <tbody>
                    {list.data.items.map((c) => (
                      <tr key={c.id}>
                        <td>{c.student_name}</td>
                        <td>
                          {c.previous_section} → {c.new_section}
                        </td>
                        <td>{c.date}</td>
                        <td>{c.resolution}</td>
                        <td>{c.observations}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              {!list.data.items.length && (
                <Empty title="Sin cambios de sección" />
              )}
              <Pager result={list.data} onPage={setPage} />
            </>
          )
        )}
      </Panel>
      <Modal
        open={open}
        title="Nuevo cambio de sección"
        width="wide"
        onClose={() => {
          if (
            !action.busy &&
            window.confirm("¿Descartar el cambio sin guardar?")
          )
            setOpen(false);
        }}
      >
        <div className="modal-body">
          <Feedback error={action.error || capacity.error} />
          {!enrollment ? (
            <EnrollmentPicker onSelect={setEnrollment} />
          ) : (
            <>
              <div className="school-message">
                {enrollment.student_name} · {enrollment.year_number} ·{" "}
                {enrollment.grade_name} · Sección actual{" "}
                {enrollment.section_name}{" "}
                <button
                  className="btn secondary"
                  onClick={() => {
                    setEnrollment(null);
                    setSection("");
                  }}
                >
                  Cambiar estudiante
                </button>
              </div>
              <div className="form-grid">
                <Field label="Sección de destino">
                  <select
                    value={section}
                    onChange={(e) => setSection(e.target.value)}
                  >
                    <option value="">Seleccione</option>
                    {catalogs.data?.sections
                      .filter(
                        (s) =>
                          s.grade_id === enrollment.grade_id &&
                          s.id !== enrollment.section_id,
                      )
                      .map((s) => (
                        <option key={s.id} value={s.id}>
                          {s.section_name} · {s.status_name}
                        </option>
                      ))}
                  </select>
                </Field>
                <Field label="Fecha del cambio">
                  <input
                    type="date"
                    value={date}
                    onChange={(e) => setDate(e.target.value)}
                  />
                </Field>
                <Field label="Resolución">
                  <input
                    maxLength={180}
                    value={resolution}
                    onChange={(e) => setResolution(e.target.value)}
                  />
                </Field>
                <Field label="Observación">
                  <textarea
                    maxLength={1000}
                    value={observations}
                    onChange={(e) => setObservations(e.target.value)}
                  />
                </Field>
              </div>
              {capacity.data && (
                <p>{capacity.data.available} vacantes disponibles.</p>
              )}
            </>
          )}
        </div>
        <footer className="modal-actions">
          <button
            className="btn primary"
            disabled={action.busy || !enrollment || !section || !resolution}
            onClick={() =>
              action.execute(async () => {
                const result = await schoolApi<{ courses_removed: number; next_step: string }>(
                  "section-changes",
                  {},
                  {
                    enrollment_id: enrollment?.id,
                    section_id: section,
                    date,
                    resolution,
                    observations,
                  },
                );
                setOpen(false);
                list.reload();
                action.setNotice(
                  `Sección actualizada; historial y asistencia conservados.${result.courses_removed ? ` ${result.courses_removed} curso(s) de la sección anterior pasaron al historial de inscripciones.` : ""} ${result.next_step}`,
                );
              })
            }
          >
            Confirmar cambio
          </button>
        </footer>
      </Modal>
    </>
  );
}
