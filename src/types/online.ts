// Tipos de las Fases 3 a 6: pagos por QR, matrícula en línea, portal del estudiante y horario por curso.
export type PaymentStatus = 'PENDIENTE' | 'CONFIRMADO';
export type PaymentMethod = 'Yape' | 'Plin';

export interface PaymentRow {
  id: string; enrollment_id: string; status: PaymentStatus; method: PaymentMethod | null; operation_code: string | null;
  amount: string | null; registered_at: string | null; confirmed_at: string | null; enrollment_number: string;
  enrollment_status: string; student_code: string; student_name: string; grade_name: string; section_name: string;
}
export interface PaymentEvent { result?: 'EXITO' | 'RECHAZO'; action: 'CREADO' | 'REGISTRADO' | 'MODIFICADO' | 'CONFIRMADO' | 'ANULADO' | 'ANULAR' | 'CONFIRMAR' | 'REGISTRAR_MODIFICAR'; detail: string; occurred_at: string; actor_name: string | null }
export interface PaymentDetail extends PaymentRow {
  year_number: number; registered_by_name: string | null; confirmed_by_name: string | null; events: PaymentEvent[]; attempts?: PaymentEvent[];
}
export interface PaymentSettings {
  year_id: string; amount: string | null; qr_image: string | null; account_label: string; instructions: string; classes_start_date: string | null;
}
export interface Shift { id: string; name: string; start_time: string; end_time: string }
export interface OfferedBlock { id: string; course_id: string; weekday: number; start_time: string; end_time: string; staff_name: string; staff_status: string }
export interface OfferedCourse { id: string; course_name: string; code: string | null; hours: number; status: string; blocks: OfferedBlock[]; available: boolean; reason: string }
export interface OnlineEnrollment {
  enrollment: {
    id: string; number: string; student_id: string; year_id: string; grade_id: string; section_id: string; enrollment_date: string; status: string;
    student_code: string; student_name: string; grade_name: string; section_name: string; year_number: number; year_status: string;
  };
  payment: PaymentDetail | null;
  settings: { configured: boolean; amount?: string | null; qr_image?: string | null; account_label?: string; instructions?: string };
  classes_start_date: string;
  shift: Shift | null;
  shifts: Shift[];
  shift_confirmed: boolean;
  can_choose_shift: boolean;
  can_register_courses: boolean;
  offering: OfferedCourse[];
  registered: string[];
  schedule: (OfferedBlock & { course_name: string })[];
}
export interface ScheduleCourse { id: string; section_id: string; course_name: string; code: string | null; hours: number; status: string }
export interface ScheduleLinks {
  pedagogical_minutes: number;
  unlinked: { reason: string; candidates: { id: string; code: string | null; course_name: string }[]; id: string; area_name: string; weekday: number; start_time: string; end_time: string; grade_name: string; section_name: string; staff_name: string }[];
  coverage: { id: string; course_name: string; code: string | null; hours: number; status: string; grade_name: string; section_name: string; programmed_minutes: number; required_minutes: number; blocks: number; registrations: number }[];
  uncoded: { id: string; course_name: string; legacy_code: string | null; status: string; offers: string }[];
}
