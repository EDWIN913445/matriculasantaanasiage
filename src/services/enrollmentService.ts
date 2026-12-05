import type { Candidate, Enrollment, Page } from "../types/school";
import { schoolApi, type Query } from "./schoolApi";
export const enrollmentService = {
  list: (q: Query) => schoolApi<Page<Enrollment>>("enrollments", q),
  create: (v: unknown) => schoolApi<Enrollment>("enrollments", {}, v),
  candidates: (q: Query) => schoolApi<Page<Candidate>>("continuity", q),
  continuity: (v: unknown) =>
    schoolApi<{
      results: { student_id: string; ok: boolean; message: string }[];
    }>("continuity", {}, v),
};
