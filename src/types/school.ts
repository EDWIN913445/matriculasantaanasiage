export const studentStates = [
  "Activo",
  "Retirado",
  "Trasladado",
  "Fallecido",
] as const;
export type StudentStatus = (typeof studentStates)[number];
export const attendanceStates = {
  A: "Asistió",
  F: "Faltó",
  T: "Tardanza",
  FJ: "Falta justificada",
  TJ: "Tardanza justificada",
  NA: "Día no académico",
  SM: "Sin matrícula",
  TR: "Trasladado",
  RE: "Retirado",
  FA: "Fallecido",
} as const;
export type AttendanceState = keyof typeof attendanceStates;
export interface Guardian {
  id?: string;
  name: string;
  document: string;
  phone: string;
  email: string;
  relationship: string;
  is_primary: boolean | number;
}
export interface Student {
  context_year?: string;
  id: string;
  code: string;
  document_type: "DNI" | "Otro" | "Código";
  document_number: string | null;
  first_name: string;
  last_name: string;
  birth_date: string;
  sex: string;
  status: StudentStatus;
  disability: string;
  employment: string;
  additional_info: string;
  version: number;
  address: {
    department: string;
    province: string;
    district: string;
    address: string;
  };
  guardians: Guardian[];
  history?: {
    id: string;
    effective_date: string;
    new_status: string;
    reason: string;
  }[];
  status_date?: string;
  status_reason?: string;
}
export interface Page<T> {
  items: T[];
  total: number;
  page: number;
  size: number;
}
export interface Catalogs {
  years: {
    id: string;
    year_number: number;
    start_date: string;
    end_date: string;
    status_name: string;
  }[];
  grades: { id: string; grade_name: string; status_name: string }[];
  sections: {
    id: string;
    grade_id: string;
    section_name: string;
    capacity: number;
    status_name: string;
  }[];
  phases: { id: string; description: string; status_name: string }[];
  departments: string[];
}
export interface Enrollment {
  id: string;
  number: string;
  student_id: string;
  year_id: string;
  grade_id: string;
  section_id: string;
  phase_id: string;
  guardian_id: string;
  enrollment_date: string;
  enrollment_type: string;
  observations: string;
  exemptions: string;
  status: StudentStatus;
  code: string;
  student_name: string;
  grade_name: string;
  section_name: string;
  year_number: number;
}
export interface Candidate extends Student {
  eligibility: string;
}
export interface Institution {
  id: string;
  code: string;
  name: string;
  department: string;
}
export interface Transfer {
  id: string;
  student_id: string;
  enrollment_id: string;
  institution_id: string;
  type: string;
  date: string;
  resolution: string;
  observations: string;
  status: string;
  student_name: string;
  institution_name: string;
  documents: string[];
}
export interface SectionChange {
  id: string;
  student_name: string;
  previous_section: string;
  new_section: string;
  date: string;
  resolution: string;
  observations: string;
}
export interface Payroll {
  delivery?: { sent_at: string; sender_name: string } | null;
  sent_at?: string;
  sender_name?: string;
  id: string;
  number: string;
  year_id: string;
  grade_id: string;
  section_id: string;
  type: string;
  version: number;
  responsible: string;
  resolution: string;
  date: string;
  status: string;
  grade_name: string;
  section_name: string;
  year_number: number;
  students: { student_code: string; student_name: string }[];
}
export interface AttendanceSheet {
  month: { id: string; version: number; closed_at: string | null } | null;
  days: {
    date: string;
    day: number;
    weekend: boolean;
    blocked: boolean;
    reason: string;
  }[];
  students: {
    id: string;
    code: string;
    name: string;
    locked: Record<string, AttendanceState>;
  }[];
  records: { student_id: string; date: string; state: AttendanceState }[];
  status: string;
  filled: number;
  expected: number;
  year: number;
  grade: string;
  section: string;
}
export interface AcademicFilter {
  year: string;
  grade: string;
  section: string;
}
