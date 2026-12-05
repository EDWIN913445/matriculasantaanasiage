export interface Room {
  id: string; code: string; name: string; type: string; site_id: string;
  capacity: number; status: string; location?: string; surface_m2?: number | string | null; physical_condition?: string | null; site_name?: string; references_count?: number;
}
export interface Shift {
  id: string; year_id: string; name: string; start_time: string; end_time: string;
  status: string; references_count?: number;
}
export interface SpecialDate {
  id: string; year_id: string; date: string; description: string; type: string;
  teaching: number; status: string;
}
export interface SectionLinks {
  rooms: { section_id: string; room_id: string; name: string; code: string; status: string }[];
  shifts: { section_id: string; shift_id: string; name: string; status: string; start_time: string; end_time: string }[];
}
export interface ScheduleBlock {
  id: string; year_id: string; staff_id: string; section_id: string; grade_id: string;
  area_name: string; course_id?: string | null; weekday: number; start_time: string; end_time: string;
  staff_name?: string; grade_name?: string; section_name?: string;
}
