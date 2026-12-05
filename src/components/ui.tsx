import {
  AlertCircle,
  ArrowLeft,
  CheckCircle2,
  LoaderCircle,
  X,
} from "lucide-react";
import { cloneElement, isValidElement, useEffect, useId, useRef, type FormEvent, type ReactNode, type ReactElement } from "react";
import { useNavigate } from "react-router-dom";

export function Loading() {
  return (
    <div className="state-screen">
      <LoaderCircle className="spin" />
      <p>Cargando información…</p>
    </div>
  );
}
export function Empty({
  title = "Sin registros",
  detail = "Aún no hay información para mostrar.",
}: {
  title?: string;
  detail?: string;
}) {
  return (
    <div className="empty">
      <div className="empty-icon">0</div>
      <strong>{title}</strong>
      <span>{detail}</span>
    </div>
  );
}
export function StatusBadge({ value }: { value: string }) {
  return <span className={`badge ${value.toLowerCase()}`}>{value}</span>;
}
// Estado del pago con la etiqueta del colegio: CONFIRMADO = «Pagado», FALLIDO = «Fallido», PENDIENTE = «Pendiente».
const paymentLabels: Record<string, string> = { CONFIRMADO: "Pagado", FALLIDO: "Fallido", PENDIENTE: "Pendiente" };
export function PaymentStatusBadge({ value, code = false }: { value: string; code?: boolean }) {
  return <span className={`badge ${value.toLowerCase()}`} title={value}>{paymentLabels[value] ?? value}{code && value in paymentLabels ? ` · ${value}` : ""}</span>;
}
export function PageHeader({
  title,
  eyebrow = "Administración IE",
  actions,
  back = false,
  description,
}: {
  title: string;
  eyebrow?: string;
  actions?: ReactNode;
  back?: boolean;
  description?: string;
}) {
  const navigate = useNavigate();
  return (
    <>
      <div className="breadcrumbs">
        Inicio <span>/</span> {eyebrow} <span>/</span> <b>{title}</b>
      </div>
      <div className="page-header">
        <div>
          {back && (
            <button className="back-link" onClick={() => navigate(-1)}>
              <ArrowLeft size={15} /> Atrás
            </button>
          )}
          <p className="eyebrow">{eyebrow}</p>
          <h1>{title}</h1>
          {description && <p className="description">{description}</p>}
        </div>
        <div className="header-actions">{actions}</div>
      </div>
    </>
  );
}
export function Modal({
  open,
  title,
  children,
  onClose,
  width = "normal",
}: {
  open: boolean;
  title: string;
  children: ReactNode;
  onClose: () => void;
  width?: "normal" | "wide";
}) {
  const dialog = useRef<HTMLElement>(null);
  const close = useRef(onClose);
  useEffect(() => {
    close.current = onClose;
  }, [onClose]);
  useEffect(() => {
    if (!open) return;
    const previous = document.activeElement as HTMLElement | null;
    const target = dialog.current;
    const focusable = () =>
      Array.from(
        target?.querySelectorAll<HTMLElement>(
          'button:not(:disabled),input:not(:disabled),select:not(:disabled),textarea:not(:disabled),a[href],[tabindex="0"]',
        ) || [],
      ).filter((el) => el.getClientRects().length);
    focusable()[0]?.focus();
    const fn = (e: KeyboardEvent) => {
      if (e.key === "Escape") {
        e.preventDefault();
        close.current();
      }
      if (e.key === "Tab") {
        const list = focusable(),
          first = list[0],
          last = list[list.length - 1];
        if (e.shiftKey && document.activeElement === first) {
          e.preventDefault();
          last?.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
          e.preventDefault();
          first?.focus();
        }
      }
    };
    window.addEventListener("keydown", fn);
    return () => {
      window.removeEventListener("keydown", fn);
      previous?.focus();
    };
  }, [open]);
  if (!open) return null;
  return (
    <div
      className="modal-backdrop"
      role="presentation"
      onMouseDown={(e) => e.target === e.currentTarget && onClose()}
    >
      <section
        ref={dialog}
        className={`modal ${width}`}
        role="dialog"
        aria-modal="true"
        aria-labelledby="modal-title"
      >
        <header>
          <div>
            <span className="modal-kicker">I.E. Santa Ana, Chincha Alta</span>
            <h2 id="modal-title">{title}</h2>
          </div>
          <button className="icon-button" aria-label="Cerrar" onClick={onClose}>
            <X size={19} />
          </button>
        </header>
        {children}
      </section>
    </div>
  );
}
export function FormModal({
  open,
  title,
  onClose,
  onSubmit,
  children,
  submit = "Guardar",
  width = "normal",
  readOnly = false,
}: {
  open: boolean;
  title: string;
  onClose: () => void;
  onSubmit: (e: FormEvent) => void;
  children: ReactNode;
  submit?: string;
  width?: "normal" | "wide";
  readOnly?: boolean;
}) {
  return (
    <Modal open={open} title={title} onClose={onClose} width={width}>
      <form onSubmit={onSubmit}>
        <div className="modal-body">{children}</div>
        <footer className="modal-actions">
          {readOnly ? (
            <button type="button" className="btn primary" onClick={onClose}>
              Cerrar
            </button>
          ) : (
            <>
              <button type="button" className="btn secondary" onClick={onClose}>
                Cancelar
              </button>
              <button className="btn primary" type="submit">
                <CheckCircle2 size={16} />
                {submit}
              </button>
            </>
          )}
        </footer>
      </form>
    </Modal>
  );
}
export function Field({
  label,
  children,
  required = false,
  hint,
}: {
  label: string;
  children: ReactNode;
  required?: boolean;
  hint?: string;
}) {
  const labelId = useId();
  const control = isValidElement(children) && typeof children.type === 'string'
    ? cloneElement(children as ReactElement<{ 'aria-labelledby'?: string }>, { 'aria-labelledby': labelId })
    : children;
  return (
    <label className="field">
      <span id={labelId}>
        {label}
        {required && <em> *</em>}
      </span>
      {control}
      {hint && <small>{hint}</small>}
    </label>
  );
}
export function Confirm({
  open,
  title,
  detail,
  onClose,
  onConfirm,
}: {
  open: boolean;
  title: string;
  detail: string;
  onClose: () => void;
  onConfirm: () => void;
}) {
  return (
    <Modal open={open} title={title} onClose={onClose}>
      <div className="confirm">
        <AlertCircle size={34} />
        <p>{detail}</p>
      </div>
      <footer className="modal-actions">
        <button className="btn secondary" onClick={onClose}>
          Cancelar
        </button>
        <button className="btn danger" onClick={onConfirm}>
          Sí, eliminar
        </button>
      </footer>
    </Modal>
  );
}
