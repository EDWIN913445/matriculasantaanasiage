import { useAccess } from '../../context/AccessContext';
import { ExportButtons } from '../../components/school/ExportButtons';
import { DocumentIdentity } from '../../components/school/DocumentIdentity';
import { useEffect, useMemo, useState } from "react";
import { Empty, Field, Loading, Modal, PageHeader } from "../../components/ui";
import {
  AcademicFilters,
  Feedback,
  Pager,
  Panel,
  csvDownload,
  useAction,
  useCatalogs,
  useRemote,
} from "../../components/school/Shared";
import { attendanceService } from "../../services/attendanceService";
import { schoolApi } from "../../services/schoolApi";
import { useDemo } from "../../context/DemoContext";
import {
  attendanceStates,
  type AcademicFilter,
  type AttendanceSheet,
  type AttendanceState,
} from "../../types/school";

export function AttendancePage() {
  const {user}=useAccess();const {readOnlyYear}=useDemo();const writable=!!user?.permissions.includes('attendance.write')&&!readOnlyYear,canClose=!!user?.permissions.includes('attendance.close')&&!readOnlyYear;

  const [filter, setFilter] = useState<AcademicFilter>({
      year: "",
      grade: "",
      section: "",
    }),
    [month, setMonth] = useState(new Date().getMonth() + 1),
    [changes, setChanges] = useState<Record<string, AttendanceState | null>>(
      {},
    ),
    [until, setUntil] = useState(31),
    [page, setPage] = useState(1),
    [preview, setPreview] = useState(false),
    [holiday, setHoliday] = useState(""),
    [reason, setReason] = useState("");
  const catalogs = useCatalogs(), action = useAction();
  const period=catalogs.data?.years.find(y=>y.id===filter.year);
  const periodMonths:{month:number;year:number}[]=[];
  if(period){const cursor=new Date(`${period.start_date}T12:00:00`),end=new Date(`${period.end_date}T12:00:00`);cursor.setDate(1);while(cursor<=end&&periodMonths.length<12){periodMonths.push({month:cursor.getMonth()+1,year:cursor.getFullYear()});cursor.setMonth(cursor.getMonth()+1);}}
  const activeMonth=periodMonths.some(m=>m.month===month)?month:(periodMonths[0]?.month??month);
  const remote = useRemote(
      () =>
        filter.year && filter.section
          ? attendanceService.get({
              year_id: filter.year,
              section_id: filter.section,
              month: activeMonth,
            })
          : Promise.resolve(null),
      [filter.year, filter.section, activeMonth],
    );
  const overview=useRemote(()=>filter.year&&filter.section?schoolApi<{month:number;calendar_year:number;status:string;filled:number;expected:number}[]>('attendance-summary',{year_id:filter.year,section_id:filter.section}):Promise.resolve([]),[filter.year,filter.section]);
  const sheet = remote.data,
    dirty = Object.keys(changes).length > 0,
    closed = sheet?.status === "Cerrado";
  const saved = useMemo(
    () =>
      Object.fromEntries(
        (sheet?.records || []).map((r) => [
          `${r.student_id}|${r.date}`,
          r.state,
        ]),
      ),
    [sheet],
  );
  const values = { ...saved, ...changes };
  useEffect(() => {
    if (!dirty) return;
    const prevent = (e: BeforeUnloadEvent) => {
      e.preventDefault();
    };
    window.addEventListener("beforeunload", prevent);
    return () => window.removeEventListener("beforeunload", prevent);
  }, [dirty]);
  const canLeave = () =>
    !dirty || window.confirm("Hay cambios sin guardar. ¿Descartarlos?");
  const edit = (key: string, value: AttendanceState | null) =>
    setChanges((c) => {
      const next = { ...c };
      if ((saved[key] ?? null) === value) delete next[key];
      else next[key] = value;
      return next;
    });
  const save = (close = false) =>
    action.execute(async () => {
      if (readOnlyYear) return;
      if (
        close &&
        !window.confirm("El cierre es definitivo. ¿Guardar y cerrar este mes?")
      )
        return;
      await attendanceService.save(
        {
          year_id: filter.year,
          section_id: filter.section,
          month: activeMonth,
          version: sheet?.month?.version || 0,
          changes: Object.entries(changes).map(([key, state]) => {
            const [student_id, date] = key.split("|");
            return { student_id, date, state };
          }),
        },
        close,
      );
      setChanges({});
      remote.reload();
      overview.reload();
      action.setNotice(
        close
          ? "Mes cerrado. Solo se permite la consulta."
          : "Cambios de asistencia guardados.",
      );
    });
  const bulk = (clear = false) => {
    if (!sheet) return;
    const next = { ...changes };
    for (const s of sheet.students)
      for (const d of sheet.days) {
        const key = `${s.id}|${d.date}`;
        if (s.locked[d.date] || (!clear && d.day > until)) continue;
        if (clear) {
          if (saved[key]) next[key] = null;
          else delete next[key];
        } else if (!values[key]) {
          if (saved[key] === "A") delete next[key];
          else next[key] = "A";
        }
      }
    setChanges(next);
  };
  return (
    <>
      <PageHeader
        title="Asistencia mensual"
        eyebrow="Gestión escolar"
        description="Registre por día, guarde solo los cambios y cierre el mes cuando esté completo."
      />
      <Feedback
        error={action.error || remote.error || catalogs.error}
        notice={action.notice}
      />
      <Panel>
        <fieldset
          className="school-fieldset"
          disabled={action.busy || remote.loading}
        >
          {catalogs.data && (
            <AcademicFilters
              catalogs={catalogs.data}
              value={filter}
              onChange={(v) => {
                if (canLeave()) {
                  setFilter(v);
                  setChanges({});
                  setPage(1);
                }
              }}
            />
          )}
          <div className="form-grid">
            <Field label="Mes">
              <select
                value={activeMonth}
                onChange={(e) => {
                  if (canLeave()) {
                    setMonth(+e.target.value);
                    setChanges({});
                    setPage(1);
                  }
                }}
              >
                {(periodMonths.length?periodMonths:Array.from({length:12},(_,i)=>({month:i+1,year:new Date().getFullYear()}))).map(m=><option key={`${m.year}-${m.month}`} value={m.month}>{new Intl.DateTimeFormat('es',{month:'long'}).format(new Date(m.year,m.month-1,1))} {m.year}</option>)}
              </select>
            </Field>
            {sheet && (
              <div className="school-message">
                <b>{sheet.status}</b>
                <br />
                {sheet.filled} de {sheet.expected} celdas guardadas ·{" "}
                {Object.keys(changes).length} cambios pendientes
              </div>
            )}
          </div>
        </fieldset>
      </Panel>
      {!!overview.data?.length&&<Panel><h2>Resumen del periodo</h2><div className="month-overview">{overview.data.map(m=><button className={`month-card ${m.month===activeMonth?'selected':''}`} key={`${m.calendar_year}-${m.month}`} onClick={()=>{if(canLeave()){setMonth(m.month);setChanges({});setPage(1);}}}><b>{new Intl.DateTimeFormat('es',{month:'long',year:'numeric'}).format(new Date(m.calendar_year,m.month-1,1))}</b><span>{m.status}</span><small>{m.filled} de {m.expected} registros</small><span>Abrir hoja</span></button>)}</div><Feedback error={overview.error}/></Panel>}
      {remote.loading ? (
        <Loading />
      ) : sheet ? (
        <>
          <Panel>
            <div className="school-inline no-print">
              <Field label="Completar hasta el día">
                <input
                  type="number"
                  min={1}
                  max={sheet.days.length}
                  value={until}
                  onChange={(e) =>
                    setUntil(
                      Math.min(sheet.days.length, Math.max(1, +e.target.value)),
                    )
                  }
                />
              </Field>
              {!readOnlyYear&&<button
                className="btn secondary"
                disabled={!writable || closed || action.busy}
                onClick={() => bulk()}
              >
                Completar asistencias hasta el día
              </button>}
              {!readOnlyYear&&<button
                className="btn secondary"
                disabled={!writable || closed || action.busy}
                onClick={() => {
                  if (
                    window.confirm(
                      "¿Limpiar las celdas editables del mes? Se aplicará al guardar.",
                    )
                  )
                    bulk(true);
                }}
              >
                Limpiar mes
              </button>}
            </div>
            <div className="attendance-legend">
              {Object.entries(attendanceStates).map(([code, label]) => (
                <span key={code} className={`att-${code}`}>
                  <b>{code}</b> {label}
                </span>
              ))}
            </div>
            {sheet.students.length ? (
              <>
                <AttendanceGrid
                  sheet={sheet}
                  students={sheet.students.slice((page - 1) * 15, page * 15)}
                  values={values}
                  readOnly={!writable || closed || action.busy}
                  onChange={edit}
                />
                <Pager
                  result={{ page, size: 15, total: sheet.students.length }}
                  onPage={setPage}
                />
              </>
            ) : (
              <Empty title="Sin estudiantes matriculados en este mes" />
            )}
            <div className="panel-actions">
              {!readOnlyYear&&<button
                className="btn secondary"
                disabled={!dirty || action.busy}
                onClick={() => {
                  if (window.confirm("¿Cancelar los cambios pendientes?"))
                    setChanges({});
                }}
              >
                Cancelar
              </button>}
              {!readOnlyYear&&<button
                className="btn primary"
                disabled={!writable || !dirty || closed || action.busy}
                onClick={() => save()}
              >
                Guardar cambios
              </button>}
              {!readOnlyYear&&<button
                className="btn primary"
                disabled={!canClose || closed || action.busy || !sheet.students.length}
                onClick={() => save(true)}
              >
                Cerrar mes
              </button>}
              <button
                className="btn secondary"
                disabled={dirty || action.busy}
                onClick={() => setPreview(true)}
              >
                Reporte / PDF
              </button>
            </div>
            {dirty && (
              <p className="muted">
                Guarde o cancele los cambios antes de emitir el reporte.
              </p>
            )}
          </Panel>
          {!closed && !readOnlyYear && user?.permissions.includes('admin') && (
            <Panel>
              <details>
                <summary>Registrar día no lectivo del año escolar</summary>
                <p>
                  Se aplica a todas las secciones. No se pueden cambiar fechas
                  con asistencia o meses cerrados.
                </p>
                <div className="form-grid">
                  <Field label="Fecha no lectiva">
                    <input
                      type="date"
                      value={holiday}
                      onChange={(e) => setHoliday(e.target.value)}
                    />
                  </Field>
                  <Field label="Motivo">
                    <input
                      value={reason}
                      maxLength={180}
                      onChange={(e) => setReason(e.target.value)}
                    />
                  </Field>
                </div>
                <button
                  className="btn secondary"
                  disabled={dirty || action.busy || !holiday || !reason}
                  onClick={() =>
                    action.execute(async () => {
                      await schoolApi(
                        "non-teaching-days",
                        {},
                        { year_id: filter.year, date: holiday, reason },
                      );
                      remote.reload();
                      setHoliday("");
                      setReason("");
                      action.setNotice("Día no lectivo registrado.");
                    })
                  }
                >
                  Registrar día no lectivo
                </button>
              </details>
            </Panel>
          )}
        </>
      ) : (
        <Panel>
          <Empty title="Seleccione año, grado, sección y mes" />
        </Panel>
      )}
      <Modal
        open={preview}
        title="Reporte mensual de asistencia"
        width="wide"
        onClose={() => setPreview(false)}
      >
        {sheet && (
          <>
            <div className="modal-body print-document attendance-print">
              <h2>
                I.E. Santa Ana, Chincha Alta · Asistencia {sheet.year}-
                {String(activeMonth).padStart(2, "0")}
              </h2>
              <p>
                {sheet.grade} · Sección {sheet.section} · {sheet.status}
              </p>
              <DocumentIdentity/>
              <AttendanceGrid
                sheet={sheet}
                students={sheet.students}
                values={saved}
                readOnly
                report
              />
              <p>
                {Object.entries(attendanceStates)
                  .map(([c, v]) => `${c}: ${v}`)
                  .join(" · ")}
              </p>
              <p>{sheet.days.filter(d => d.reason && !d.weekend && d.reason !== 'Fuera del periodo lectivo').map(d => `${d.date}: ${d.reason}`).join(' · ')}</p>
            </div>
            <footer className="modal-actions no-print">
              <ExportButtons kind="attendance" query={{year_id:filter.year,section_id:filter.section,month:activeMonth}}/>
              <button
                className="btn secondary"
                onClick={() =>
                  csvDownload(
                    "asistencia.csv",
                    ["Código", "Estudiante", ...sheet.days.map((d) => d.date)],
                    sheet.students.map((s) => [
                      s.code,
                      s.name,
                      ...sheet.days.map(
                        (d) =>
                          s.locked[d.date] || saved[`${s.id}|${d.date}`] || "",
                      ),
                    ]),
                  )
                }
              >
                Exportar CSV
              </button>
              <button className="btn primary" onClick={() => window.print()}>
                Imprimir / Guardar como PDF
              </button>
            </footer>
          </>
        )}
      </Modal>
    </>
  );
}
function AttendanceGrid({
  sheet,
  students,
  values,
  readOnly,
  report = false,
  onChange,
}: {
  sheet: AttendanceSheet;
  students: AttendanceSheet["students"];
  values: Record<string, AttendanceState | null>;
  readOnly?: boolean;
  report?: boolean;
  onChange?: (key: string, v: AttendanceState | null) => void;
}) {
  return (
    <div className="table-wrap attendance-wrap">
      <table className="attendance-table">
        <thead>
          <tr>
            <th>Estudiante</th>
            {sheet.days.map((d) => (
              <th
                key={d.date}
                className={d.blocked ? "non-teaching" : ""}
                title={d.reason || d.date}
              >
                {d.day}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {students.map((s) => (
            <tr key={s.id}>
              <th scope="row">
                {s.name}
                <small>{s.code}</small>
              </th>
              {sheet.days.map((d) => {
                const key = `${s.id}|${d.date}`,
                  locked = s.locked[d.date],
                  value = locked || values[key] || "";
                return (
                  <td
                    key={d.date}
                    className={`att-${value} ${d.blocked ? "non-teaching" : ""}`}
                  >
                    {report ? (
                      <span>{value || "—"}</span>
                    ) : (
                      <select
                        aria-label={`${s.name}, ${d.date}`}
                        title={locked ? `${attendanceStates[locked]}${d.reason ? ` · ${d.reason}` : ''}` : d.date}
                        disabled={readOnly || !!locked}
                        value={value}
                        onChange={(e) =>
                          onChange?.(
                            key,
                            (e.target.value || null) as AttendanceState | null,
                          )
                        }
                      >
                        <option value="">—</option>
                        {(locked
                          ? [locked]
                          : (["A", "F", "T", "FJ", "TJ"] as AttendanceState[])
                        ).map((c) => (
                          <option key={c} value={c}>
                            {c}
                          </option>
                        ))}
                      </select>
                    )}
                  </td>
                );
              })}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
