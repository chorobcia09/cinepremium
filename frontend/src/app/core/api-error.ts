import { HttpErrorResponse } from '@angular/common/http';

/** Jednolity format błędu API (NFR-NIE-07): `{ message, errors? }`, `errors` tylko przy 422. */
export interface ApiErrorBody {
  message?: string;
  errors?: Record<string, string[]>;
}

export function apiErrorBody(err: unknown): ApiErrorBody | null {
  if (!(err instanceof HttpErrorResponse)) return null;
  const body = err.error;
  return body && typeof body === 'object' ? (body as ApiErrorBody) : null;
}

/** Komunikat z odpowiedzi API albo podany zapasowy. */
export function apiErrorMessage(err: unknown, fallback: string): string {
  return apiErrorBody(err)?.message || fallback;
}

/** Błędy pól z 422, pierwszy komunikat dla każdego pola. */
export function apiFieldErrors(err: unknown): Record<string, string> {
  const errors = apiErrorBody(err)?.errors ?? {};
  return Object.fromEntries(Object.entries(errors).map(([field, list]) => [field, list[0] ?? '']));
}

export function httpStatus(err: unknown): number | null {
  return err instanceof HttpErrorResponse ? err.status : null;
}
