import { HttpInterceptorFn } from '@angular/common/http';
import { API_URL } from './api.config';

const SESSION_KEY = 'analytics_session';

/** Anonimowy identyfikator sesji dla analityki (NFR-DAN-01): losowy, tylko w sessionStorage, bez danych osobowych. */
function analyticsSession(): string {
  let id = sessionStorage.getItem(SESSION_KEY);
  if (!id) {
    id = (crypto.randomUUID?.() ?? `${Date.now()}${Math.random()}`).replace(/[^A-Za-z0-9]/g, '').padEnd(32, '0');
    sessionStorage.setItem(SESSION_KEY, id);
  }
  return id;
}

/** Dodaje token Bearer i identyfikator sesji analitycznej do żądań do naszego API. */
export const apiInterceptor: HttpInterceptorFn = (req, next) => {
  if (!req.url.startsWith(API_URL)) return next(req);

  const headers: Record<string, string> = { 'X-Analytics-Session': analyticsSession(), Accept: 'application/json' };
  const token = localStorage.getItem('user_token');
  if (token) headers['Authorization'] = `Bearer ${token}`;

  return next(req.clone({ setHeaders: headers }));
};
