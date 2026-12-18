import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, finalize, throwError } from 'rxjs';
import { API_URL } from './api.config';
import { AuthService } from '../services/auth-service';
import { I18nService } from './i18n/i18n.service';
import { LoadingService } from './loading.service';
import { NotificationService } from './notification.service';

const SESSION_KEY = 'analytics_session';

/** Anonimowy identyfikator sesji dla analityki (NFR-DAN-01): losowy, tylko w sessionStorage, bez danych osobowych. */
export function analyticsSession(): string {
  let id = sessionStorage.getItem(SESSION_KEY);
  if (!id) {
    id = (crypto.randomUUID?.() ?? `${Date.now()}${Math.random()}`).replace(/[^A-Za-z0-9]/g, '').padEnd(32, '0');
    sessionStorage.setItem(SESSION_KEY, id);
  }
  return id;
}

/** Żądania, przy których 401 to zwykła odpowiedź formularza, a nie wygasła sesja. */
const AUTH_FORM_PATHS = ['/auth/login', '/auth/register', '/auth/reset-password', '/auth/forgot-password'];

/** 401 z formularza (złe dane logowania, złe hasło przy usuwaniu konta) zamiast wygasłej sesji. */
function isFormUnauthorized(method: string, path: string): boolean {
  return AUTH_FORM_PATHS.includes(path) || (method === 'DELETE' && path === '/me');
}

/**
 * Do żądań do naszego API dodaje token Bearer i identyfikator sesji analitycznej, liczy trwające żądania
 * (wskaźnik ładowania) i obsługuje błędy wspólne dla całej aplikacji:
 * - 401: sesja wygasła → wylogowanie i powrót do logowania z adresem powrotu,
 * - brak sieci, 5xx, 403, 429: komunikat w rogu ekranu.
 * Pozostałe błędy (404, 409, 422) obsługuje ekran, który zna ich kontekst.
 * Żądanie z nagłówkiem `X-Silent-Errors` nie pokazuje komunikatów (np. zdarzenia analityczne).
 */
export const apiInterceptor: HttpInterceptorFn = (req, next) => {
  if (!req.url.startsWith(API_URL)) return next(req);

  const auth = inject(AuthService);
  const router = inject(Router);
  const notify = inject(NotificationService);
  const i18n = inject(I18nService);
  const loading = inject(LoadingService);

  const silent = req.headers.has('X-Silent-Errors');
  const headers: Record<string, string> = { 'X-Analytics-Session': analyticsSession(), Accept: 'application/json' };
  const token = auth.getToken();
  if (token) headers['Authorization'] = `Bearer ${token}`;

  const request = req.clone({ setHeaders: headers, headers: req.headers.delete('X-Silent-Errors') });
  const path = req.url.slice(API_URL.length);

  loading.start();
  return next(request).pipe(
    catchError((err: unknown) => {
      if (err instanceof HttpErrorResponse && !silent) {
        if (err.status === 401 && token && !isFormUnauthorized(req.method, path)) {
          auth.clearSession();
          notify.show(i18n.t('auth.sessionExpired'));
          const returnUrl = router.url.startsWith('/login') ? undefined : router.url;
          void router.navigate(['/login'], { queryParams: { returnUrl } });
        } else if (err.status === 0) {
          notify.error(i18n.t('errors.network'));
        } else if (err.status >= 500) {
          notify.error(err.error?.message || i18n.t('errors.server'));
        } else if (err.status === 403) {
          notify.error(err.error?.message || i18n.t('errors.forbidden'));
        } else if (err.status === 429) {
          notify.error(err.error?.message || i18n.t('errors.tooManyRequests'));
        }
      }
      return throwError(() => err);
    }),
    finalize(() => loading.stop()),
  );
};
