import type { Page, Student } from "../types/school";
import { schoolApi, type Query } from "./schoolApi";
export const studentsService = {
  list: (q: Query) => schoolApi<Page<Student>>("students", q),
  get: (id: string, year = "") => schoolApi<Student>("students", { id, year }),
  save: (s: Student) =>
    schoolApi<Student>(
      "students",
      s.id ? { id: s.id } : {},
      s,
      s.id ? "PATCH" : "POST",
    ),
};
