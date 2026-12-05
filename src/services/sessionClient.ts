let csrf = '';
export const sessionExpiredEvent = 'ie22627:session-expired';
export const setSessionCsrf = (token: string) => { csrf = token; };
export const getSessionCsrf = () => csrf;
export const notifySessionExpired = () => window.dispatchEvent(new Event(sessionExpiredEvent));
