/** Ułamek 0–1 → „25%” albo „33,3%”. */
export function formatPercent(v: number): string {
  const pct = Math.round(v * 1000) / 10;
  return `${String(pct).replace('.', ',')}%`;
}

/** Sekundy → „3,8 s”, „2 min 30 s”, „1 h 5 min”. */
export function formatDuration(sec: number): string {
  if (sec < 60) return `${String(Math.round(sec * 10) / 10).replace('.', ',')} s`;
  const total = Math.round(sec);
  const h = Math.floor(total / 3600);
  const m = Math.floor((total % 3600) / 60);
  const s = total % 60;
  if (h > 0) return `${h} h ${m} min`;
  return s ? `${m} min ${s} s` : `${m} min`;
}

/** Liczba dni w okresie od–do włącznie (daty RRRR-MM-DD). */
export function periodDays(from: string, to: string): number {
  return Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86_400_000) + 1;
}

/** Kwota z pola („3600,5”) → tekst dla API („3600.50”); null, gdy niepoprawna. Zero jest dozwolone. */
export function parseAmount(text: string): string | null {
  const normalized = text.trim().replace(/\s/g, '').replace(',', '.');
  if (!/^\d{1,10}(\.\d{1,2})?$/.test(normalized)) return null;
  return Number(normalized).toFixed(2);
}
