import type { Page, Payroll } from "../types/school";
import { schoolApi, type Query } from "./schoolApi";
export const payrollService = {
  list: (q: Query) => schoolApi<Page<Payroll>>("payrolls", q),
  get: (id: string) => schoolApi<Payroll>("payrolls", { id }),
  create: (v: unknown) => schoolApi<Payroll>("payrolls", {}, v),
};
