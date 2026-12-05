import { useDemo } from '../../context/DemoContext';
import { useAccess } from '../../context/AccessContext';
export function DocumentIdentity() {
  const { data } = useDemo(), { user } = useAccess();
  return <p>{data?.institutions[0]?.name || 'I.E. Santa Ana, Chincha Alta'} · Documento interno de I.E. Santa Ana, Chincha Alta · Emitido por {user?.display_name}</p>;
}
