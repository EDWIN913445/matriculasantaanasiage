import type { AttendanceSheet } from "../types/school";
import { schoolApi, type Query } from "./schoolApi";
export const attendanceService = {
  get: (q: Query) => schoolApi<AttendanceSheet>("attendance", q),
  save: (v: unknown, close = false) =>
    schoolApi<AttendanceSheet>(
      close ? "attendance-close" : "attendance",
      {},
      v,
    ),
};
