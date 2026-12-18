/** Adres API: lokalnie backend `php artisan serve`, poza lokalnym hostem API na Render. */
const LOCAL_HOSTS = ['localhost', '127.0.0.1'];

export const API_URL = LOCAL_HOSTS.includes(location.hostname)
  ? 'http://localhost:8000/api'
  : 'https://cinepremium-api.onrender.com/api';

/** Strefa kina: backend zwraca czasy w UTC (ISO 8601), a UI pokazuje czas Europe/Warsaw (NFR-NIE-04). */
export const CINEMA_TIMEZONE = 'Europe/Warsaw';

/** "2026-12-17T18:00:00Z" → "2026-12-17T19:00:00" (czas kina bez strefy; DatePipe pokaże go bez przesunięć). */
export function toCinemaLocal(iso: string): string {
  const parts = new Intl.DateTimeFormat('sv-SE', {
    timeZone: CINEMA_TIMEZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
  }).format(new Date(iso));
  return parts.replace(' ', 'T');
}
