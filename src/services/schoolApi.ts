import { getSessionCsrf, notifySessionExpired } from './sessionClient';
export type Query = Record<string, string | number | undefined>;
const yearScopedResources = new Set([
  "students",
  "enrollments",
  "continuity",
  "section-changes",
  "transfers",
  "attendance",
  "attendance-summary",
  "payrolls",
  "payroll-inbox",
  "summary",
  "schedule",
  "year-plan",
  "vacancies",
  "shifts",
  "special-dates",
  "section-catalogs",
  "capacity",
]);
const yearWriteResources = new Set([
  "students",
  "enrollments",
  "continuity",
  "transfers",
  "section-changes",
  "attendance",
  "attendance-close",
  "payrolls",
  "payroll-send",
  "schedule",
  "year-plan",
  "vacancies",
  "shifts",
  "special-dates",
  "section-catalogs",
  "academic-status",
  "non-teaching-days",
]);
const selectedYearStorageKey = "ie22627-selected-school-year";
const readOnlyStorageKey = "ie22627-selected-school-year-readonly";
export function getSelectedSchoolYearId(): string {
  try {
    return localStorage.getItem(selectedYearStorageKey) || "";
  } catch {
    return "";
  }
}
function selectedYearIsReadOnly(): boolean {
  try {
    return localStorage.getItem(readOnlyStorageKey) === "true";
  } catch {
    return false;
  }
}
const endpoint =
  import.meta.env.VITE_SCHOOL_API_URL ||
  `${import.meta.env.BASE_URL}api/school.php`;
export async function schoolApi<T>(
  resource: string,
  query: Query = {},
  body?: unknown,
  method = "POST",
): Promise<T> {
  const params = new URLSearchParams({ resource });
  const yearId = getSelectedSchoolYearId();
  const scopedQuery = { ...query };
  // all_years: búsqueda institucional sin filtrar por el año seleccionado (p. ej., elegir un estudiante aún sin matrícula).
  const allYears = scopedQuery.all_years !== undefined;
  delete scopedQuery.all_years;
  if (yearId && !allYears && yearScopedResources.has(resource)) {
    if ("year" in scopedQuery || resource === "students" || resource === "enrollments")
      scopedQuery.year = yearId;
    if ("year_id" in scopedQuery || !("year" in scopedQuery))
      scopedQuery.year_id = yearId;
    if (resource === "continuity" && "target" in scopedQuery)
      scopedQuery.target = yearId;
  }
  Object.entries(scopedQuery).forEach(([k, v]) => {
    if (v !== undefined && v !== "") params.set(k, String(v));
  });
  let requestBody = body;
  if (yearId && body && typeof body === "object" && !Array.isArray(body) && yearWriteResources.has(resource)) {
    requestBody = { ...body, year_id: yearId };
  }
  if (body !== undefined && yearWriteResources.has(resource) && selectedYearIsReadOnly()) {
    throw new Error("El año escolar seleccionado está en modo de solo lectura");
  }
  const response = await fetch(`${endpoint}?${params}`, {
    cache: "no-store",
    ...(requestBody !== undefined
      ? {
          method,
          headers: { "Content-Type": "application/json", "X-CSRF-Token": getSessionCsrf() },
          body: JSON.stringify(requestBody),
        }
      : {}),
  });
  const data = await response
    .json()
    .catch(() => ({
      error: "No se pudo completar la solicitud. Intente nuevamente.",
    }));
  if(response.status === 401 && resource !== 'session') notifySessionExpired();
  if (!response.ok || data.error)
    throw new Error(data.error || "No se pudo completar la operación.");
  return data as T;
}
export async function allPages<T>(
  resource: string,
  query: Query,
): Promise<T[]> {
  const items: T[] = [];
  let page = 1;
  for (;;) {
    const result = await schoolApi<{ items: T[]; total: number }>(resource, {
      ...query,
      page,
      size: 100,
    });
    items.push(...result.items);
    if (items.length >= result.total || !result.items.length) return items;
    page++;
  }
}
