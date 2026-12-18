import { CINEMA_TIMEZONE, toCinemaLocal } from './api.config';

/** Przesunięcie strefy kina dla danej chwili, np. „+01:00” zimą i „+02:00” latem. */
export function cinemaOffset(at: Date): string {
  const name = new Intl.DateTimeFormat('en-US', { timeZone: CINEMA_TIMEZONE, timeZoneName: 'longOffset' })
    .formatToParts(at)
    .find((p) => p.type === 'timeZoneName')?.value; // „GMT+01:00”
  const m = /GMT([+-]\d{2}):?(\d{2})?/.exec(name ?? '');
  return m ? `${m[1]}:${m[2] ?? '00'}` : '+00:00';
}

/**
 * Wartość pola datetime-local („2027-06-01T18:00”, czas kina) → ISO 8601 ze strefą („2027-06-01T18:00:00+02:00”),
 * bo backend tekst bez strefy traktuje jako UTC.
 */
export function cinemaInputToIso(value: string): string {
  const base = value.length === 16 ? `${value}:00` : value;
  // przesunięcie liczymy dla przybliżonej chwili; zmiana czasu wypada w nocy, więc seansów to nie dotyczy
  const offset = cinemaOffset(new Date(`${base}Z`));
  return `${base}${offset}`;
}

/** ISO z API (UTC) → wartość pola datetime-local w czasie kina. */
export function isoToCinemaInput(iso: string): string {
  return toCinemaLocal(iso).slice(0, 16);
}

/** Dzisiejsza data w strefie kina, RRRR-MM-DD, przesunięta o `days`. */
export function cinemaDate(days = 0): string {
  const d = new Date(Date.now() + days * 86_400_000);
  return new Intl.DateTimeFormat('sv-SE', { timeZone: CINEMA_TIMEZONE }).format(d);
}
