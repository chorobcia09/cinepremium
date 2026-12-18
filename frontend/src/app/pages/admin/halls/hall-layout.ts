import { ZoneCode } from '../../../services/booking.service';
import { Hall, PoolStatus, SeatInput } from '../../../services/admin-halls.service';

export interface SeatDraft {
  rowLabel: string;
  seatNumber: number;
  zoneCode: ZoneCode;
  poolStatus: PoolStatus;
  /** Rezerwacja na przyszły seans: bez zmiany strefy, puli i usuwania. */
  locked: boolean;
  /** Miejsce zapisane w bazie (może mieć historię rezerwacji, więc oznaczenia zmieniamy ostrożnie). */
  saved: boolean;
}

/** Układ sali na siatce: klucz „wiersz:kolumna” (od 1); brak klucza to przejście. */
export interface Layout {
  rows: number;
  cols: number;
  seats: Map<string, SeatDraft>;
}

export type Tool = ZoneCode | PoolStatus | 'add' | 'remove';

export const MAX_GRID = 60;
export const MAX_SEATS = 2000;

export const key = (row: number, col: number) => `${row}:${col}`;

/** 1 → A, 26 → Z, 27 → AA (oznaczenie rzędu: 1–3 znaki A–Z0–9). */
export function rowLetter(n: number): string {
  let s = '';
  while (n > 0) {
    const r = (n - 1) % 26;
    s = String.fromCharCode(65 + r) + s;
    n = Math.floor((n - 1) / 26);
  }
  return s;
}

export function fromHall(hall: Hall): Layout {
  const seats = new Map<string, SeatDraft>();
  for (const s of hall.seats) {
    seats.set(key(s.gridRow, s.gridColumn), {
      rowLabel: s.rowLabel,
      seatNumber: s.seatNumber,
      zoneCode: s.zoneCode,
      poolStatus: s.poolStatus,
      locked: s.locked,
      saved: true,
    });
  }
  return { rows: Math.max(hall.gridRows, 1), cols: Math.max(hall.gridColumns, 1), seats };
}

/** Nowa sala: `rows` rzędów po `perRow` miejsc, strefa normalna, sprzedaż online. */
export function generate(rows: number, perRow: number): Layout {
  const seats = new Map<string, SeatDraft>();
  for (let r = 1; r <= rows; r++) {
    for (let c = 1; c <= perRow; c++) {
      seats.set(key(r, c), { rowLabel: rowLetter(r), seatNumber: c, zoneCode: 'normal', poolStatus: 'online', locked: false, saved: false });
    }
  }
  return { rows, cols: perRow, seats };
}

/** Zmiana rozmiaru siatki. Miejsc zablokowanych poza nową siatką nie usuwa: wtedy zwraca null. */
export function resize(layout: Layout, rows: number, cols: number): Layout | null {
  const seats = new Map<string, SeatDraft>();
  for (const [k, s] of layout.seats) {
    const [r, c] = k.split(':').map(Number);
    if (r <= rows && c <= cols) seats.set(k, s);
    else if (s.locked) return null;
  }
  return { rows, cols, seats };
}

/** Rząd i numer dla nowego miejsca: oznaczenie jak sąsiedzi w wierszu, numer o 1 większy od największego. */
function newSeatLabel(layout: Layout, row: number): { rowLabel: string; seatNumber: number } {
  const inRow = [...layout.seats.entries()].filter(([k]) => Number(k.split(':')[0]) === row).map(([, s]) => s);
  const rowLabel = inRow[0]?.rowLabel ?? rowLetter(row);
  const used = [...layout.seats.values()].filter((s) => s.rowLabel === rowLabel).map((s) => s.seatNumber);
  return { rowLabel, seatNumber: used.length ? Math.max(...used) + 1 : 1 };
}

export type ApplyResult = 'changed' | 'unchanged' | 'locked';

/** Narzędzie na jednym polu siatki; zmienia `layout.seats` w miejscu. */
export function applyTool(layout: Layout, row: number, col: number, tool: Tool): ApplyResult {
  const k = key(row, col);
  const seat = layout.seats.get(k);
  if (tool === 'add') {
    if (seat) return 'unchanged';
    layout.seats.set(k, { ...newSeatLabel(layout, row), zoneCode: 'normal', poolStatus: 'online', locked: false, saved: false });
    return 'changed';
  }
  if (!seat) return 'unchanged';
  if (seat.locked) return 'locked';
  if (tool === 'remove') {
    layout.seats.delete(k);
    return 'changed';
  }
  if (tool === 'normal' || tool === 'premium' || tool === 'vip') {
    if (seat.zoneCode === tool) return 'unchanged';
    seat.zoneCode = tool;
  } else {
    if (seat.poolStatus === tool) return 'unchanged';
    seat.poolStatus = tool;
  }
  return 'changed';
}

/**
 * Przenumerowanie: rzędy A, B, C… z góry na dół (pomijając puste wiersze), miejsca 1…n od lewej.
 * Miejscom zapisanym w bazie backend może nie pozwolić zmienić oznaczenia (409), wtedy pokażemy listę.
 */
export function renumber(layout: Layout): void {
  const byRow = new Map<number, [number, SeatDraft][]>();
  for (const [k, s] of layout.seats) {
    const [r, c] = k.split(':').map(Number);
    byRow.set(r, [...(byRow.get(r) ?? []), [c, s]]);
  }
  [...byRow.keys()]
    .sort((a, b) => a - b)
    .forEach((r, i) => {
      byRow
        .get(r)!
        .sort((a, b) => a[0] - b[0])
        .forEach(([, s], n) => {
          s.rowLabel = rowLetter(i + 1);
          s.seatNumber = n + 1;
        });
    });
}

/** Oznaczenia powtórzone w układzie, np. ["A1"] (backend rozpoznaje miejsca po rzędzie i numerze). */
export function duplicateLabels(layout: Layout): string[] {
  const seen = new Set<string>();
  const dup = new Set<string>();
  for (const s of layout.seats.values()) {
    const label = s.rowLabel + s.seatNumber;
    if (seen.has(label)) dup.add(label);
    seen.add(label);
  }
  return [...dup];
}

export function toInputs(layout: Layout): SeatInput[] {
  return [...layout.seats.entries()].map(([k, s]) => {
    const [gridRow, gridColumn] = k.split(':').map(Number);
    return { rowLabel: s.rowLabel, seatNumber: s.seatNumber, gridRow, gridColumn, zoneCode: s.zoneCode, poolStatus: s.poolStatus };
  });
}
