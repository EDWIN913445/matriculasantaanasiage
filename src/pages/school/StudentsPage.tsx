import { useAccess } from '../../context/AccessContext';
import { useDemo } from '../../context/DemoContext';
import { useState } from "react";
import {
  Empty,
  Field,
  Loading,
  Modal,
  PageHeader,
  StatusBadge,
} from "../../components/ui";
import {
  AcademicFilters,
  Feedback,
  Pager,
  Panel,
  today,
  useAction,
  useCatalogs,
  useRemote,
} from "../../components/school/Shared";
import { studentsService } from "../../services/studentsService";
import {
  studentStates,
  type AcademicFilter,
  type Guardian,
  type Student,
} from "../../types/school";

const tabs = [
  "Identificación",
  "Datos personales",
  "Domicilio",
  "Discapacidad",
  "Datos laborales",
  "Información complementaria",
  "Representante legal",
];
const guardian = (): Guardian => ({
  name: "",
  document: "",
  phone: "",
  email: "",
  relationship: "Tutor",
  is_primary: true,
});
const blank = (): Student => ({
  id: "",
  code: "",
  document_type: "DNI",
  document_number: "",
  first_name: "",
  last_name: "",
  birth_date: "",
  sex: "No especificado",
  status: "Activo",
  disability: "",
  employment: "",
  additional_info: "",
  version: 0,
  address: { department: "", province: "", district: "", address: "" },
  guardians: [guardian()],
});
export function StudentsPage() {
  const {user}=useAccess();const {readOnlyYear}=useDemo();const writable=!!user?.permissions.includes('students.write')&&!readOnlyYear;
  const [search, setSearch] = useState(""),
    [status, setStatus] = useState(""),
    [condition, setCondition] = useState(""),
    [filter, setFilter] = useState<AcademicFilter>({
      year: "",
      grade: "",
      section: "",
    }),
    [page, setPage] = useState(1);
  const [draft, setDraft] = useState<Student | null>(null),
    [readOnly, setReadOnly] = useState(false),
    [tab, setTab] = useState(0),
    [saved, setSaved] = useState<Pick<Student, "id" | "code" | "first_name" | "last_name"> | null>(null);
  const catalogs = useCatalogs(),
    action = useAction();
  const list = useRemote(
    () => studentsService.list({ search, status, condition, ...filter, page }),
    [
      search,
      status,
      condition,
      filter.year,
      filter.grade,
      filter.section,
      page,
    ],
  );
  const open = (id: string, view: boolean) =>
    action.execute(async () => {
      setDraft(await studentsService.get(id, filter.year));
      setReadOnly(view);
      setTab(0);
    });
  const close = () => {
    if (action.busy) return;
    if (
      !readOnly &&
      draft &&
      !window.confirm("¿Descartar los cambios de esta ficha?")
    )
      return;
    setDraft(null);
  };
  const patch = (value: Partial<Student>) =>
    setDraft((d) => (d ? { ...d, ...value } : d));
  const updateGuardian = (index: number, value: Partial<Guardian>) =>
    draft &&
    patch({
      guardians: draft.guardians.map((g, i) =>
        i === index ? { ...g, ...value } : g,
      ),
    });
  return (
    <>
      <PageHeader
        title="Estudiantes"
        eyebrow="Gestión escolar"
        description="Fichas de estudiantes y sus representantes. Información disponible según su ámbito autorizado."
        actions={writable&&
          <button
            className="btn primary"
            onClick={() => {
              setDraft(blank());
              setReadOnly(false);
              setTab(0);
              action.setError("");
            }}
          >
            Agregar estudiante
          </button>
        }
      />
      <Feedback
        error={action.error || list.error || catalogs.error}
        notice={saved ? "" : action.notice}
      />
      {saved && (
        <div className="school-message success saved-student" role="status" data-testid="saved-student">
          <span>
            Ficha guardada con sus representantes: <b>{saved.code}</b> · {saved.last_name} {saved.first_name}.
            {" "}El listado muestra la ficha por su código.
          </span>
          <button type="button" className="btn secondary" onClick={() => open(saved.id, true)}>
            Ver ficha
          </button>
          <button type="button" className="btn secondary" onClick={() => { setSaved(null); setSearch(""); setPage(1); }}>
            Cerrar aviso
          </button>
        </div>
      )}
      <Panel>
        <div className="form-grid three">
          <Field label="Buscar">
            <input
              value={search}
              placeholder="Nombres, apellidos, documento o código"
              onChange={(e) => {
                setSearch(e.target.value);
                setSaved(null);
                setPage(1);
              }}
            />
          </Field>
          <Field label="Estado en el año consultado">
            <select
              value={status}
              onChange={(e) => {
                setStatus(e.target.value);
                setPage(1);
              }}
            >
              <option value="">Todos</option>
              {[...studentStates, "Sin matrícula"].map((s) => (
                <option key={s}>{s}</option>
              ))}
            </select>
          </Field>
          <Field label="Condición de matrícula">
            <select
              value={condition}
              onChange={(e) => {
                setCondition(e.target.value);
                setPage(1);
              }}
            >
              <option value="">Todas</option>
              {[...studentStates, "Sin matrícula"].map((s) => (
                <option key={s}>{s}</option>
              ))}
            </select>
          </Field>
        </div>
        <p className="muted">
          Sin grado ni sección se listan los matriculados del año y las fichas que aún no tienen matrícula
          («Sin matrícula»). La búsqueda por código o nombre recorre todas las fichas de su ámbito.
        </p>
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
        {list.loading ? (
          <Loading />
        ) : list.data?.items.length ? (
          <>
            <div className="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>Código</th>
                    <th>Apellidos y nombres</th>
                    <th>Identificación</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                  </tr>
                </thead>
                <tbody>
                  {list.data.items.map((s) => (
                    <tr key={s.id}>
                      <td>{s.code}</td>
                      <td>
                        {s.last_name} {s.first_name}
                      </td>
                      <td>
                        {s.document_type}: {s.document_number || s.code}
                      </td>
                      <td>
                        <StatusBadge value={s.status} />
                      </td>
                      <td>
                        <div className="school-inline">
                          <button
                            className="btn secondary"
                            onClick={() => open(s.id, true)}
                          >
                            Consultar
                          </button>
                          <button
                            hidden={!writable}
                            className="btn secondary"
                            onClick={() => open(s.id, false)}
                          >
                            Editar
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <Pager result={list.data} onPage={setPage} />
          </>
        ) : (
          <Empty
            title="Sin estudiantes"
            detail="Ajuste los filtros o registre una ficha."
          />
        )}
      </Panel>
      <Modal
        open={!!draft}
        title={
          readOnly||readOnlyYear
            ? "Consultar estudiante"
            : draft?.id
              ? "Editar estudiante"
              : "Nuevo estudiante"
        }
        width="wide"
        onClose={close}
      >
        {draft && user?.role==='consulta' && <div className="modal-body limited-student"><h2>Ficha de consulta limitada</h2><dl><dt>Código</dt><dd>{draft.code}</dd><dt>Apellidos y nombres</dt><dd>{draft.last_name} {draft.first_name}</dd><dt>Estado en el ámbito consultado</dt><dd>{draft.status}</dd></dl><p>Información disponible para su perfil y ámbitos autorizados.</p><button className="btn secondary" onClick={close}>Cerrar ficha</button></div>}
        {draft && user?.role!=='consulta' && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              if (readOnlyYear) return;
              action.execute(async () => {
                const result = await studentsService.save(draft);
                setDraft(null);
                // La ficha recién guardada queda visible: se busca por su código en todas las
                // fichas del ámbito, sin filtros de estado que la oculten.
                setSaved({ id: result.id, code: result.code, first_name: result.first_name, last_name: result.last_name });
                setSearch(result.code);
                setStatus("");
                setCondition("");
                setFilter(({ year }) => ({ year, grade: "", section: "" }));
                setPage(1);
                list.reload();
                action.setNotice("Ficha guardada con sus representantes.");
              });
            }}
          >
            <div className="modal-body">
              <Feedback error={action.error} />
              <div className="school-tabs" role="tablist">
                {tabs.map((name, i) => (
                  <button
                    key={name}
                    type="button"
                    role="tab"
                    aria-selected={tab === i}
                    className={tab === i ? "active" : ""}
                    onClick={() => setTab(i)}
                  >
                    {name}
                  </button>
                ))}
              </div>
              <fieldset
                disabled={readOnly || readOnlyYear || action.busy}
                className="school-fieldset"
              >
                <div className="form-grid">
                  {tab === 0 && (
                    <>
                      <Field label="Identificación inicial">
                        <select
                          value={draft.document_type}
                          onChange={(e) =>
                            patch({
                              document_type: e.target
                                .value as Student["document_type"],
                            })
                          }
                        >
                          {["DNI", "Otro", "Código"].map((t) => (
                            <option key={t}>{t}</option>
                          ))}
                        </select>
                      </Field>
                      {draft.document_type !== "Código" && (
                        <Field
                          label={
                            draft.document_type === "DNI"
                              ? "DNI (8 dígitos)"
                              : "Documento distinto del DNI"
                          }
                          required
                        >
                          <input
                            maxLength={draft.document_type === "DNI" ? 8 : 40}
                            value={draft.document_number || ""}
                            onChange={(e) =>
                              patch({ document_number: e.target.value })
                            }
                          />
                        </Field>
                      )}
                      <Field label="Código del estudiante" required>
                        <input
                          maxLength={40}
                          value={draft.code}
                          onChange={(e) => patch({ code: e.target.value })}
                        />
                      </Field>
                      <Field label={draft.context_year ? "Estado de matrícula del año consultado" : "Estado general"}>
                        <select
                          value={draft.status}
                          onChange={(e) =>
                            patch({
                              status: e.target.value as Student["status"],
                            })
                          }
                        >
                          {studentStates.map((s) => (
                            <option key={s}>{s}</option>
                          ))}
                        </select>
                      </Field>
                      {draft.id && (
                        <>
                          <Field
                            label="Fecha efectiva del cambio de estado"
                            hint="Obligatoria al retirar, trasladar o registrar fallecimiento."
                          >
                            <input
                              type="date"
                              value={draft.status_date || today()}
                              onChange={(e) =>
                                patch({ status_date: e.target.value })
                              }
                            />
                          </Field>
                          <Field label="Motivo del cambio de estado">
                            <input
                              maxLength={1000}
                              value={draft.status_reason || ""}
                              onChange={(e) =>
                                patch({
                                  status_reason: e.target.value,
                                  status_date: draft.status_date || today(),
                                })
                              }
                            />
                          </Field>
                        </>
                      )}
                    </>
                  )}
                  {tab === 1 && (
                    <>
                      <Field label="Nombres" required>
                        <input
                          maxLength={120}
                          value={draft.first_name}
                          onChange={(e) =>
                            patch({ first_name: e.target.value })
                          }
                        />
                      </Field>
                      <Field label="Apellidos" required>
                        <input
                          maxLength={180}
                          value={draft.last_name}
                          onChange={(e) => patch({ last_name: e.target.value })}
                        />
                      </Field>
                      <Field label="Fecha de nacimiento" required>
                        <input
                          type="date"
                          max={today()}
                          value={draft.birth_date}
                          onChange={(e) =>
                            patch({ birth_date: e.target.value })
                          }
                        />
                      </Field>
                      <Field label="Sexo">
                        <select
                          value={draft.sex}
                          onChange={(e) => patch({ sex: e.target.value })}
                        >
                          {["No especificado", "F", "M"].map((s) => (
                            <option key={s}>{s}</option>
                          ))}
                        </select>
                      </Field>
                    </>
                  )}
                  {tab === 2 &&
                    Object.entries({
                      department: "Departamento",
                      province: "Provincia",
                      district: "Distrito",
                      address: "Dirección",
                    }).map(([key, label]) => (
                      <Field key={key} label={label}>
                        <input
                          maxLength={key === "address" ? 220 : 120}
                          value={
                            draft.address[key as keyof Student["address"]] || ""
                          }
                          onChange={(e) =>
                            patch({
                              address: {
                                ...draft.address,
                                [key]: e.target.value,
                              },
                            })
                          }
                        />
                      </Field>
                    ))}
                  {tab === 3 && (
                    <Field
                      label="Discapacidad y apoyos requeridos"
                      hint="Registre solo la información necesaria para la atención educativa."
                    >
                      <textarea
                        maxLength={1000}
                        value={draft.disability}
                        onChange={(e) => patch({ disability: e.target.value })}
                      />
                    </Field>
                  )}
                  {tab === 4 && (
                    <Field label="Datos laborales, si corresponde">
                      <textarea
                        maxLength={1000}
                        value={draft.employment}
                        onChange={(e) => patch({ employment: e.target.value })}
                      />
                    </Field>
                  )}
                  {tab === 5 && (
                    <Field label="Información complementaria">
                      <textarea
                        maxLength={1000}
                        value={draft.additional_info}
                        onChange={(e) =>
                          patch({ additional_info: e.target.value })
                        }
                      />
                    </Field>
                  )}
                </div>
                {tab === 6 && (
                  <>
                    {draft.guardians.map((g, i) => (
                      <div className="guardian-card" key={i}>
                        <h3>Representante {i + 1}</h3><p>Nombre, parentesco y al menos teléfono o correo son obligatorios. Las fichas antiguas deben completar el contacto al guardar.</p>
                        <div className="form-grid">
                          {(
                            [
                              "name",
                              "document",
                              "phone",
                              "email",
                              "relationship",
                            ] as const
                          ).map((key) => (
                            <Field
                              key={key}
                              label={
                                {
                                  name: "Nombre completo",
                                  document: "Documento",
                                  phone: "Teléfono",
                                  email: "Correo",
                                  relationship: "Parentesco",
                                }[key]
                              }
                              required={
                                key === "name" || key === "relationship"
                              }
                            >
                              <input
                                type={key === "email" ? "email" : "text"}
                                maxLength={
                                  key === "name"
                                    ? 180
                                    : key === "email"
                                      ? 160
                                      : key === "relationship"
                                        ? 60
                                        : 40
                                }
                                value={g[key]}
                                onChange={(e) =>
                                  updateGuardian(i, { [key]: e.target.value })
                                }
                              />
                            </Field>
                          ))}
                        </div>
                        <label className="school-check">
                          <input
                            type="radio"
                            name="primary"
                            checked={!!g.is_primary}
                            onChange={() =>
                              patch({
                                guardians: draft.guardians.map((x, j) => ({
                                  ...x,
                                  is_primary: j === i,
                                })),
                              })
                            }
                          />
                          Representante principal
                        </label>
                        {draft.guardians.length > 1 && (
                          <button
                            type="button"
                            className="btn secondary"
                            onClick={() =>
                              patch({
                                guardians: draft.guardians.filter(
                                  (_, j) => i !== j,
                                ),
                              })
                            }
                          >
                            Quitar vínculo
                          </button>
                        )}
                      </div>
                    ))}
                    <button
                      type="button"
                      className="btn secondary"
                      disabled={draft.guardians.length >= 10}
                      onClick={() =>
                        patch({
                          guardians: [
                            ...draft.guardians,
                            { ...guardian(), is_primary: false },
                          ],
                        })
                      }
                    >
                      Agregar representante
                    </button>
                  </>
                )}
              </fieldset>
              {readOnly && !!draft.history?.length && (
                <details>
                  <summary>Historial de matrícula y estados</summary>
                  {draft.history.map((h) => (
                    <p key={h.id}>
                      {h.effective_date} · {h.new_status} · {h.reason}
                    </p>
                  ))}
                </details>
              )}
              <p className="muted">
                Las pestañas conservan lo ingresado. El guardado final incluye
                toda la ficha.
              </p>
            </div>
            <footer className="modal-actions">
              <button className="btn secondary" type="button" onClick={close}>
                {readOnly ? "Cerrar" : "Cancelar"}
              </button>
              {!readOnly && !readOnlyYear && (
                <button className="btn primary" disabled={action.busy}>
                  {action.busy ? "Guardando…" : "Guardar ficha completa"}
                </button>
              )}
            </footer>
          </form>
        )}
      </Modal>
    </>
  );
}
