export type Status = 'Activo' | 'Inactivo' | 'Cerrado'
export interface Institution { id: string; code: string; name: string; level: string; management: string; address: string; district: string; phone: string; email: string }
export interface SchoolYear { id: string; year: number; start: string; end: string; payrollClose: string; evaluationType: string; people: number; workDays: number; shift: string; pedagogicalHours: number; status: Status }
export interface Phase { id: string; code: string; description: string; from: string; to: string; attendance: boolean; status: Status }
export interface EvaluationPeriod { id: string; description: string; start: string; end: string }
export interface Course { catalogId?: string | null; id: string; name: string; hours: number; code?: string; status?: 'Activo' | 'Inactivo' }
export interface Section { id: string; level: string; grade: string; name: string; classroom: string; shift: string; phase: string; capacity: number; leader: string; courses: Course[] }
export interface Grade { id: string; level: string; name: string; sections: Section[] }
export interface Vacancy { id: string; grade: string; regular: number; special: number }
export interface Staff { id: string; documentType: string; document: string; firstName: string; lastName: string; email: string; phone: string; role: string; status: Status }
export interface Assignment { id: string; staffId: string; grade: string; section: string; areas: string[] }
export interface DemoData { institutions: Institution[]; schoolYears: SchoolYear[]; phases: Phase[]; periods: EvaluationPeriod[]; grades: Grade[]; vacancies: Vacancy[]; staff: Staff[]; assignments: Assignment[] }
