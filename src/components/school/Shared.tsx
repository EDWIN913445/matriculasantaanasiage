import { useCallback, useEffect, useState, type ReactNode } from "react";
import { Field, Empty, Loading } from "../ui";
import { schoolApi } from "../../services/schoolApi";
import { useDemo } from "../../context/DemoContext";
import type {
  AcademicFilter,
  Catalogs,
  Page,
  Student,
} from "../../types/school";
import { studentsService } from "../../services/studentsService";

export const today = () =>
  new Intl.DateTimeFormat("en-CA", {
    timeZone: "America/Lima",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(new Date());
export function useRemote<T>(loader: () => Promise<T>, deps: unknown[]) {
  const [revision, setRevision] = useState(0);
  const key = JSON.stringify([...deps, revision]);
  const [state, setState] = useState<{
    key: string;
    data: T | null;
    error: string;
  }>({ key: "", data: null, error: "" });
  useEffect(() => {
    let alive = true;
    loader()
      .then((data) => {
        if (alive) setState({ key, data, error: "" });
      })
      .catch((e) => {
        if (alive) setState({ key, data: null, error: e.message });
      });
    return () => {
      alive = false;
    };
    // The request key includes every caller-provided dependency and refresh revision.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key]);
  return {
    data: state.key === key ? state.data : null,
    error: state.key === key ? state.error : "",
    loading: state.key !== key,
    reload: useCallback(() => setRevision((v) => v + 1), []),
  };
}
export function useCatalogs() {
  return useRemote(() => schoolApi<Catalogs>("catalogs"), []);
}
export function useAction() {
  const [error, setError] = useState(""),
    [notice, setNotice] = useState(""),
    [busy, setBusy] = useState(false);
  const execute = async (fn: () => Promise<void>) => {
    if (busy) return;
    setBusy(true);
    setError("");
    setNotice("");
    try {
      await fn();
    } catch (e) {
      setError((e as Error).message);
    } finally {
      setBusy(false);
    }
  };
  return { error, notice, setNotice, busy, execute, setError };
}
export function Feedback({
  error,
  notice,
}: {
  error?: string;
  notice?: string;
}) {
  return (
    <>
      {error && (
        <div className="school-message error" role="alert">
          {error}
        </div>
      )}
      {notice && (
        <div className="school-message success" role="status">
          {notice}
        </div>
      )}
    </>
  );
}
export function Pager({
  result,
  onPage,
}: {
  result: Pick<Page<unknown>, "total" | "page" | "size">;
  onPage: (n: number) => void;
}) {
  const pages = Math.max(1, Math.ceil(result.total / result.size));
  return (
    <div className="school-pager no-print">
      <span>
        {result.total} registros · Página {result.page} de {pages}
      </span>
      <button
        type="button"
        className="btn secondary"
        disabled={result.page <= 1}
        onClick={() => onPage(result.page - 1)}
      >
        Anterior
      </button>
      <button
        type="button"
        className="btn secondary"
        disabled={result.page >= pages}
        onClick={() => onPage(result.page + 1)}
      >
        Siguiente
      </button>
    </div>
  );
}
export function AcademicFilters({
  catalogs,
  value,
  onChange,
  all = false,
}: {
  catalogs: Catalogs;
  value: AcademicFilter;
  onChange: (v: AcademicFilter) => void;
  all?: boolean;
}) {
  const { selectedYearId, selectYear } = useDemo();
  // En modo «Todos» el usuario puede consultar sin año; no se vuelve a imponer el año seleccionado.
  const [anyYear, setAnyYear] = useState(false);
  useEffect(() => {
    if (!anyYear && selectedYearId && value.year !== selectedYearId)
      onChange({ ...value, year: selectedYearId, grade: "", section: "" });
  }, [anyYear, onChange, selectedYearId, value]);
  return (
    <div className="form-grid three no-print">
      <Field label="Año escolar">
        <select
          value={anyYear ? "" : selectedYearId || value.year}
          onChange={(e) => {
            if (all && !e.target.value) {
              setAnyYear(true);
              onChange({ ...value, year: "", grade: "", section: "" });
              return;
            }
            setAnyYear(false);
            selectYear(e.target.value);
            onChange({ ...value, year: e.target.value, grade: "", section: "" });
          }}
        >
          <option value="">{all ? "Todos" : "Seleccione"}</option>
          {catalogs.years.map((y) => (
            <option key={y.id} value={y.id}>
              {y.year_number} · {y.status_name}
            </option>
          ))}
        </select>
      </Field>
      <Field label="Grado">
        <select
          value={value.grade}
          onChange={(e) =>
            onChange({ ...value, grade: e.target.value, section: "" })
          }
        >
          <option value="">{all ? "Todos" : "Seleccione"}</option>
          {catalogs.grades.map((g) => (
            <option key={g.id} value={g.id}>
              {g.grade_name} · {g.status_name}
            </option>
          ))}
        </select>
      </Field>
      <Field label="Sección">
        <select
          value={value.section}
          onChange={(e) => onChange({ ...value, section: e.target.value })}
        >
          <option value="">{all ? "Todas" : "Seleccione"}</option>
          {catalogs.sections
            .filter((s) => s.grade_id === value.grade)
            .map((s) => (
              <option key={s.id} value={s.id}>
                {s.section_name} · {s.status_name}
              </option>
            ))}
        </select>
      </Field>
    </div>
  );
}
export function StudentPicker({
  onSelect,
  loadDetails = true,
}: {
  onSelect: (s: Student) => void;
  loadDetails?: boolean;
}) {
  const [search, setSearch] = useState(""),
    [page, setPage] = useState(1);
  const result = useRemote(
    () => studentsService.list({ search, page, all_years: 1 }),
    [search, page],
  );
  const action = useAction();
  return (
    <section className="school-picker">
      <Field label="Buscar estudiante por nombres, apellidos, documento o código">
        <input
          value={search}
          onChange={(e) => {
            setSearch(e.target.value);
            setPage(1);
          }}
          placeholder="Ej. E-0001"
        />
      </Field>
      <Feedback error={result.error || action.error} />
      {result.loading ? (
        <Loading />
      ) : result.data?.items.length ? (
        <>
          <div className="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Estudiante</th>
                  <th>Código</th>
                  <th>Estado</th>
                  <th>Acción</th>
                </tr>
              </thead>
              <tbody>
                {result.data.items.map((s) => (
                  <tr key={s.id}>
                    <td>
                      {s.last_name} {s.first_name}
                    </td>
                    <td>{s.code}</td>
                    <td>{s.status}</td>
                    <td>
                      <button
                        type="button"
                        className="btn secondary"
                        disabled={action.busy}
                        onClick={() => {
                          if (!loadDetails) {
                            onSelect(s);
                            return;
                          }
                          void action.execute(async () =>
                            onSelect(await studentsService.get(s.id)),
                          );
                        }}
                      >
                        Seleccionar
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <Pager result={result.data} onPage={setPage} />
        </>
      ) : (
        <Empty />
      )}
    </section>
  );
}
export function Panel({ children }: { children: ReactNode }) {
  return <section className="panel school-panel">{children}</section>;
}
export function csvDownload(
  name: string,
  headers: string[],
  rows: (string | number)[][],
) {
  const cell = (v: string | number) =>
    '"' +
    String(v)
      .replace(/^\s*[=+@\-\t\r]/u, "'$&")
      .replaceAll('"', '""') +
    '"';
  const blob = new Blob(
    [
      "\uFEFF" +
        [headers, ...rows].map((r) => r.map(cell).join(",")).join("\r\n"),
    ],
    { type: "text/csv;charset=utf-8;" },
  );
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = name;
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
