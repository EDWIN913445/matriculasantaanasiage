import { useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { Mail, LockKeyhole } from 'lucide-react';
import { useAccess } from '../../context/AccessContext';
import { Feedback, useAction } from '../../components/school/Shared';
import { Loading } from '../../components/ui';
import schoolCrest from '../../assets/escudo-santa-ana.jpg';

export function LocalAccess() {
  const { user, login, logout, loading } = useAccess();
  const action = useAction();
  const navigate = useNavigate(), location = useLocation();
  const [username, setUsername] = useState(''), [password, setPassword] = useState('');
  if (loading) return <Loading />;
  return <main className="login-screen">
    <section className="login-card">
      <section className="login-identity" aria-label="I.E. Santa Ana · Chincha Alta">
        <svg className="login-art" viewBox="0 0 570 580" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
          <defs>
            <linearGradient id="login-wave" x1="0" y1="0" x2="0" y2="1"><stop stopColor="white" stopOpacity="0.16"/><stop offset="0.45" stopColor="white" stopOpacity="0.07"/><stop offset="1" stopColor="white" stopOpacity="0.01"/></linearGradient>
          </defs>
          <circle cx="50" cy="50" r="126" fill="white" fillOpacity="0.07" stroke="white" strokeOpacity="0.27"/>
          <circle cx="549" cy="53" r="146" fill="none" stroke="white" strokeOpacity="0.28"/>
          <circle cx="137" cy="139" r="39" fill="white" fillOpacity="0.15" stroke="white" strokeOpacity="0.27"/>
          <circle cx="461" cy="170" r="20" fill="white" fillOpacity="0.19"/>
          <path d="M-30 444 C115 543 249 487 365 413 C440 365 506 358 600 347 L600 620 L-30 620Z" fill="url(#login-wave)"/>
          <path d="M-30 477 C135 563 254 521 383 437 C469 380 534 385 600 377 L600 620 L-30 620Z" fill="url(#login-wave)"/>
          <path d="M329 620 C327 500 401 438 474 422 C533 409 570 417 600 426 L600 620Z" fill="white" fillOpacity="0.06"/>
        </svg>
        <div className="login-school">
          <div className="login-badge-frame">
            <img className="login-badge" src={schoolCrest} alt="Escudo de la I.E. Santa Ana de Chincha" width={1280} height={720} />
          </div>
          <h2>I.E. Santa Ana</h2>
          <p>Chincha Alta</p>
        </div>
      </section>
      <section className="login-form-panel">
      <h1>{user ? 'Sesión iniciada' : 'Iniciar sesión'}</h1>
      {user && <p className="login-description">Tu cuenta está conectada al sistema.</p>}
      <Feedback error={action.error} />
      {user ? <>
        <p>Sesión: <b>{user.display_name}</b> · {user.username} · {user.role}</p>
        <div className="school-inline">
          <Link className="btn primary" to={user.role === 'receptor' ? '/matricula/nominas-recibidas' : '/'}>Entrar al sistema</Link>
          <button className="btn secondary" disabled={action.busy} onClick={() => action.execute(logout)}>Cerrar sesión</button>
        </div>
      </> : <form onSubmit={e => {
        e.preventDefault();
        action.execute(async () => {
          const actor = await login(username, password);
          setPassword('');
          const from = location.state?.from;
          const destination = typeof from === 'string' && from.startsWith('/') && !from.startsWith('//') && !from.startsWith('/acceso')
            ? from : actor.role === 'receptor' ? '/matricula/nominas-recibidas' : '/';
          navigate(destination, { replace: true });
        });
      }}>
        <fieldset className="school-fieldset" disabled={action.busy}>
          <div className="login-field">
            <label htmlFor="login-username">Usuario o correo institucional</label>
            <div className="login-input-wrap"><Mail aria-hidden="true"/><input id="login-username" required autoComplete="username" placeholder="secretaria.santaana" value={username} onChange={e => setUsername(e.target.value)} aria-describedby="login-user-hint" /></div>
            <small id="login-user-hint">Ingresa con tu cuenta institucional.</small>
          </div>
          <div className="login-field">
            <label htmlFor="login-password">Contraseña</label>
            <div className="login-input-wrap"><LockKeyhole aria-hidden="true"/><input id="login-password" required autoComplete="current-password" type="password" placeholder="Ingresa tu contraseña" value={password} onChange={e => setPassword(e.target.value)} /></div>
          </div>
          <button className="btn primary login-submit" disabled={action.busy}>{action.busy ? 'Ingresando…' : 'Ingresar'}</button>
        </fieldset>
      </form>}
      </section>
    </section>
  </main>;
}
