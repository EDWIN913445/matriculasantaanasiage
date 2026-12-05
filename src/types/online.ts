// Tipos de las Fases 3 a 6: pagos por QR, matrícula en línea, portal del estudiante y horario por curso.
export type PaymentStatus = 'PENDIENTE' | 'CONFIRMADO' | 'FALLIDO';
export type PaymentMethod = 'Yape' | 'Plin';
export const payerRelationships = ['Apoderado de la ficha', 'Padre', 'Madre', 'Otro familiar', 'Estudiante', 'Otra persona'] as const;
export type PayerRelationship = (typeof payerRelationships)[number];
export interface GuardianOption { id: string; name: string; relationship: string }
// Pagador DECLARADO por quien reporta la operación.
export interface PayerDeclaration { payer_relationship: PayerRelationship; payer_name: string; payer_guardian_id: string }

export interface PaymentRow {
  id: string; enrollment_id: string; reference: string | null; status: PaymentStatus; method: PaymentMethod | null; operation_code: string | null;
  amount: string | null; registered_at: string | null; confirmed_at: string | null; enrollment_number: string;
  enrollment_status: string; student_code: string; student_name: string; grade_name: string; section_name: string;
  payer_name: string | null; payer_relationship: string | null; reported_channel: 'Secretaria' | 'Portal' | 'Pasarela' | null;
  verification_method: 'Manual' | 'Pasarela' | null; verified_payer_name: string | null;
  failure_reason?: string | null;
}
export interface PaymentNotification { provider: string; event_id: string; outcome: string; detail: string; amount: string | null; currency: string | null; times_received: number; received_at: string; last_received_at: string | null }
export interface PaymentEvent { result?: 'EXITO' | 'RECHAZO'; action: 'CREADO' | 'REGISTRADO' | 'MODIFICADO' | 'CONFIRMADO' | 'ANULADO' | 'FALLIDO' | 'REABIERTO' | 'ANULAR' | 'CONFIRMAR' | 'MARCAR_FALLIDO' | 'REABRIR' | 'REGISTRAR_MODIFICAR' | 'NOTIFICACION'; detail: string; occurred_at: string; actor_name: string | null }
export interface PaymentDetail extends PaymentRow {
  year_number: number; registered_by_name: string | null; registered_by_role: string | null; confirmed_by_name: string | null; failed_by_name?: string | null; failed_at?: string | null; events: PaymentEvent[]; attempts?: PaymentEvent[];
  payer_guardian_id: string | null; verified_amount: string | null; verification_note: string | null; provider: string | null; provider_payment_id: string | null;
  notifications?: PaymentNotification[]; guardians?: GuardianOption[];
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
  guardians?: GuardianOption[];
  classes_start_date: string;
  shift: Shift | null;
  shifts: Shift[];
  shift_confirmed: boolean;
  can_choose_shift: boolean;
  can_register_courses: boolean;
  manual_change?: boolean;
  can_confirm_current_shift?: boolean;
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
// Contexto de solo lectura del portal del estudiante (ficha, sección, franjas y calendario).
export interface PortalSlot { weekday: number; kind: 'Clase' | 'Recreo'; start_time: string; end_time: string }
export interface PortalContext {
  student: { code: string; document_type: string; document_number: string | null; first_name: string; last_name: string; birth_date: string; sex: string; department: string | null; province: string | null; district: string | null; address: string | null } | null;
  section: { tutor: string; room: string; room_code: string | null; room_location: string | null; classmates: number } | null;
  guardians: { name: string; relationship: string; phone: string; email: string; is_primary: boolean }[];
  slots: PortalSlot[];
  upcoming_dates: { date: string; description: string; type: string; teaching: boolean }[];
  institution: { name: string; district: string } | null;
  today: string;
}
export type PortalData = OnlineEnrollment & { context?: PortalContext };
