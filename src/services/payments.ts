import type { GuardianOption, PayerDeclaration } from '../types/online';

// Pagador inicial: el apoderado principal de la ficha si existe; si no, una persona por declarar.
export const initialPayer = (guardians: GuardianOption[] = []): PayerDeclaration =>
  guardians.length
    ? { payer_relationship: 'Apoderado de la ficha', payer_guardian_id: guardians[0].id, payer_name: '' }
    : { payer_relationship: 'Padre', payer_guardian_id: '', payer_name: '' };

// Solo se envía lo necesario: el id del apoderado o el nombre declarado, nunca ambos.
export const payerPayload = (p: PayerDeclaration) =>
  p.payer_relationship === 'Apoderado de la ficha'
    ? { payer_relationship: p.payer_relationship, payer_guardian_id: p.payer_guardian_id }
    : { payer_relationship: p.payer_relationship, payer_name: p.payer_name };

export const channelLabel = (c: string | null | undefined) =>
  c === 'Portal' ? 'Portal del estudiante' : c === 'Pasarela' ? 'Pasarela de pagos' : c === 'Secretaria' ? 'Secretaría' : '—';

// Estado del pago en palabras del colegio: CONFIRMADO se muestra como «Pagado».
export const paymentStatusLabel = (s: string | null | undefined) =>
  s === 'CONFIRMADO' ? 'Pagado' : s === 'FALLIDO' ? 'Fallido' : 'Pendiente';
