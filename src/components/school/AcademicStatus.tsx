import { useState } from "react";
import { Field } from "../ui";
import { Feedback, useAction, useCatalogs } from "./Shared";
import { schoolApi } from "../../services/schoolApi";

export function AcademicStatus({ readOnly = false }: { readOnly?: boolean }) {
  const catalogs = useCatalogs(),
    action = useAction();
  const [kind, setKind] = useState("grade"),
    [id, setId] = useState(""),
    [status, setStatus] = useState("Activo");
  return (
    <section className="panel school-panel">
      <details>
        <summary>
          Disponibilidad para matrícula: activar o cerrar grados y secciones
        </summary>
        <Feedback
          error={action.error || catalogs.error}
          notice={action.notice}
        />
        <fieldset className="school-fieldset" disabled={readOnly}><div className="form-grid three">
          <Field label="Recurso">
            <select
              value={kind}
              onChange={(e) => {
                setKind(e.target.value);
                setId("");
              }}
            >
              <option value="grade">Grado</option>
              <option value="section">Sección</option>
            </select>
          </Field>
          <Field label="Grado o sección">
            <select value={id} onChange={(e) => setId(e.target.value)}>
              <option value="">Seleccione</option>
              {kind === "grade"
                ? catalogs.data?.grades.map((g) => (
                    <option key={g.id} value={g.id}>
                      {g.grade_name} · {g.status_name}
                    </option>
                  ))
                : catalogs.data?.sections.map((s) => (
                    <option key={s.id} value={s.id}>
                      {
                        catalogs.data?.grades.find((g) => g.id === s.grade_id)
                          ?.grade_name
                      }{" "}
                      / {s.section_name} · {s.status_name}
                    </option>
                  ))}
            </select>
          </Field>
          <Field label="Nuevo estado">
            <select value={status} onChange={(e) => setStatus(e.target.value)}>
              <option>Activo</option>
              <option>Inactivo</option>
              <option>Cerrado</option>
            </select>
          </Field>
        </div></fieldset>
        {!readOnly && <button
          className="btn primary"
          disabled={!id || action.busy}
          onClick={() =>
            action.execute(async () => {
              await schoolApi("academic-status", {}, { kind, id, status });
              catalogs.reload();
              action.setNotice("Disponibilidad actualizada.");
            })
          }
        >
          Guardar disponibilidad
        </button>}
      </details>
    </section>
  );
}
