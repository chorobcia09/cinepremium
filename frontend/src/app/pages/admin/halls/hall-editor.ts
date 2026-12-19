import { Component, ElementRef, HostListener, OnInit, computed, inject, input, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { AdminHallsService, PoolStatus } from '../../../services/admin-halls.service';
import { ZoneCode } from '../../../services/booking.service';
import { NotificationService } from '../../../core/notification.service';
import { I18nService } from '../../../core/i18n/i18n.service';
import { TPipe } from '../../../core/i18n/t.pipe';
import { apiErrorBody, apiErrorMessage, httpStatus } from '../../../core/api-error';
import {
  Layout,
  MAX_GRID,
  MAX_SEATS,
  SeatDraft,
  Tool,
  applyToCells,
  cloneLayout,
  deleteLines,
  duplicateLabels,
  fromHall,
  generate,
  insertCol,
  insertRow,
  key,
  parseKey,
  rectKeys,
  renumber,
  rowLabelAt,
  toInputs,
} from './hall-layout';

interface Cell {
  row: number;
  col: number;
  k: string;
  seat: SeatDraft | null;
}

interface GridRow {
  row: number;
  label: string | null;
  cells: Cell[];
}

const HISTORY_LIMIT = 100;

/**
 * Edytor sali (FR-ADM-01). Model „zaznacz, potem zmień”: klik, przeciągnięcie, Shift+klik, Ctrl+klik
 * albo klik w oznaczenie rzędu/kolumny zaznacza pola; panel obok zmienia strefę, pulę i układ zaznaczenia.
 * Ctrl+Z cofa, Ctrl+Y (Ctrl+Shift+Z) ponawia. Miejsca z rezerwacją na przyszły seans są zablokowane.
 * Zapis wysyła pełny docelowy układ.
 */
@Component({
  selector: 'app-hall-editor',
  imports: [FormsModule, RouterLink, TPipe],
  templateUrl: './hall-editor.html',
})
export class HallEditor implements OnInit {
  private api = inject(AdminHallsService);
  private router = inject(Router);
  private notify = inject(NotificationService);
  private i18n = inject(I18nService);

  /** :id z trasy; brak = nowa sala */
  id = input<string>();

  readonly maxGrid = MAX_GRID;
  readonly zones: ZoneCode[] = ['normal', 'premium', 'vip'];
  readonly pools: PoolStatus[] = ['online', 'box_office', 'disabled'];

  state = signal<'loading' | 'ready' | 'error'>('loading');
  loadError = signal('');
  hallId = signal<number | null>(null);
  name = signal('');
  savedName = '';
  layout = signal<Layout | null>(null);
  /** Licznik zmian układu (Map zmieniamy w miejscu). */
  private version = signal(0);
  layoutDirty = signal(false);
  dirty = computed(() => this.layoutDirty() || this.name().trim() !== this.savedName);
  saving = signal(false);
  saveError = signal<string | null>(null);
  conflictSeats = signal<string[]>([]);
  message = signal('');
  focused = signal<string>(key(1, 1));

  /** Zaznaczone pola siatki (miejsca i przejścia). */
  selection = signal<ReadonlySet<string>>(new Set());
  private anchor: string | null = null;
  private drag: { base: ReadonlySet<string>; from: string; pointerId: number } | null = null;

  private undoStack = signal<Layout[]>([]);
  private redoStack = signal<Layout[]>([]);
  canUndo = computed(() => this.undoStack().length > 0);
  canRedo = computed(() => this.redoStack().length > 0);

  // nowa sala: generator układu
  genRows = signal(8);
  genPerRow = signal(12);

  private gridEl = viewChild<ElementRef<HTMLElement>>('gridEl');

  isNew = computed(() => this.hallId() === null);

  grid = computed<GridRow[]>(() => {
    this.version();
    const l = this.layout();
    if (!l) return [];
    return Array.from({ length: l.rows }, (_, r) => ({
      row: r + 1,
      label: rowLabelAt(l, r + 1),
      cells: Array.from({ length: l.cols }, (_, c) => {
        const k = key(r + 1, c + 1);
        return { row: r + 1, col: c + 1, k, seat: l.seats.get(k) ?? null };
      }),
    }));
  });

  columns = computed(() => Array.from({ length: this.layout()?.cols ?? 0 }, (_, i) => i + 1));

  /** Podsumowanie zaznaczenia dla panelu. */
  sel = computed(() => {
    this.version();
    const l = this.layout();
    const keys = [...this.selection()];
    const seats = l ? keys.map((k) => l.seats.get(k)).filter((s): s is SeatDraft => !!s) : [];
    const rows = new Set(keys.map((k) => parseKey(k)[0]));
    const cols = new Set(keys.map((k) => parseKey(k)[1]));
    const all = <T,>(f: (s: SeatDraft) => T) => (seats.length && seats.every((s) => f(s) === f(seats[0])) ? f(seats[0]) : null);
    return {
      cells: keys.length,
      seats: seats.length,
      empty: keys.length - seats.length,
      locked: seats.filter((s) => s.locked).length,
      zone: all((s) => s.zoneCode),
      pool: all((s) => s.poolStatus),
      rows: [...rows].sort((a, b) => a - b),
      cols: [...cols].sort((a, b) => a - b),
    };
  });

  /** Krótki opis zaznaczenia, np. „Rząd E, miejsca 3–9”. */
  selTitle = computed(() => {
    const s = this.sel();
    const l = this.layout();
    if (!l || s.cells === 0) return '';
    const parts: string[] = [];
    if (s.seats) parts.push(this.plural('admin.halls.sel.seats', s.seats));
    if (s.empty) parts.push(this.plural('admin.halls.sel.aisles', s.empty));
    if (s.rows.length === 1 && s.seats) {
      const label = rowLabelAt(l, s.rows[0]);
      if (label) parts.push(this.i18n.t('admin.halls.sel.inRow', { row: label }));
    }
    return parts.join(', ');
  });

  stats = computed(() => {
    this.version();
    const seats = [...(this.layout()?.seats.values() ?? [])];
    const count = (f: (s: SeatDraft) => boolean) => seats.filter(f).length;
    return {
      total: seats.length,
      normal: count((s) => s.zoneCode === 'normal'),
      premium: count((s) => s.zoneCode === 'premium'),
      vip: count((s) => s.zoneCode === 'vip'),
      online: count((s) => s.poolStatus === 'online'),
      box_office: count((s) => s.poolStatus === 'box_office'),
      disabled: count((s) => s.poolStatus === 'disabled'),
      locked: count((s) => s.locked),
    };
  });

  duplicates = computed(() => {
    this.version();
    const l = this.layout();
    return l ? duplicateLabels(l) : [];
  });

  async ngOnInit() {
    const id = this.id();
    if (!id || id === 'new') {
      this.state.set('ready');
      return;
    }
    try {
      const hall = await this.api.get(Number(id));
      this.hallId.set(hall.id);
      this.name.set(hall.name);
      this.savedName = hall.name;
      this.setLayout(fromHall(hall));
      this.state.set('ready');
    } catch (err) {
      this.loadError.set(apiErrorMessage(err, this.i18n.t('admin.loadError')));
      this.state.set('error');
    }
  }

  private setLayout(l: Layout) {
    this.layout.set(l);
    this.version.update((v) => v + 1);
  }

  /** Zmiana układu z zapisem w historii; `fn` zmienia kopię albo zwraca nowy układ. */
  private change(fn: (l: Layout) => Layout | void | null): boolean {
    const current = this.layout();
    if (!current) return false;
    const before = cloneLayout(current);
    const result = fn(current);
    if (result === null) return false;
    if (result) this.layout.set(result);
    this.undoStack.update((s) => [...s, before].slice(-HISTORY_LIMIT));
    this.redoStack.set([]);
    this.version.update((v) => v + 1);
    this.layoutDirty.set(true);
    this.conflictSeats.set([]);
    this.dropSelectionOutside();
    return true;
  }

  undo() {
    const stack = this.undoStack();
    const current = this.layout();
    if (!stack.length || !current) return;
    this.redoStack.update((s) => [...s, cloneLayout(current)]);
    this.undoStack.set(stack.slice(0, -1));
    this.setLayout(stack[stack.length - 1]);
    this.layoutDirty.set(stack.length > 1 || this.isNew());
    this.dropSelectionOutside();
    this.message.set(this.i18n.t('admin.halls.undone'));
  }

  redo() {
    const stack = this.redoStack();
    const current = this.layout();
    if (!stack.length || !current) return;
    this.undoStack.update((s) => [...s, cloneLayout(current)]);
    this.redoStack.set(stack.slice(0, -1));
    this.setLayout(stack[stack.length - 1]);
    this.layoutDirty.set(true);
    this.dropSelectionOutside();
    this.message.set(this.i18n.t('admin.halls.redone'));
  }

  private dropSelectionOutside() {
    const l = this.layout();
    if (!l) return;
    const inside = [...this.selection()].filter((k) => {
      const [r, c] = parseKey(k);
      return r <= l.rows && c <= l.cols;
    });
    if (inside.length !== this.selection().size) this.selection.set(new Set(inside));
    const [fr, fc] = parseKey(this.focused());
    if (fr > l.rows || fc > l.cols) this.focused.set(key(Math.min(fr, l.rows), Math.min(fc, l.cols)));
  }

  generateLayout() {
    const rows = clamp(this.genRows(), 1, 26);
    const per = clamp(this.genPerRow(), 1, MAX_GRID);
    this.setLayout(generate(rows, per));
    this.undoStack.set([]);
    this.redoStack.set([]);
    this.layoutDirty.set(true);
  }

  // ——— zaznaczanie ———

  isSelected(k: string) {
    return this.selection().has(k);
  }

  onPointerDown(event: PointerEvent, cell: Cell) {
    if (event.button !== 0) return;
    event.preventDefault();
    this.focusCell(cell.k);
    const additive = event.ctrlKey || event.metaKey;
    if (event.shiftKey && this.anchor) {
      const base = additive ? this.selection() : new Set<string>();
      this.selection.set(new Set([...base, ...rectKeys(this.anchor, cell.k)]));
      return;
    }
    if (additive && this.selection().has(cell.k)) {
      const next = new Set(this.selection());
      next.delete(cell.k);
      this.selection.set(next);
      this.anchor = cell.k;
      return;
    }
    const base = additive ? this.selection() : new Set<string>();
    this.anchor = cell.k;
    this.drag = { base, from: cell.k, pointerId: event.pointerId };
    this.selection.set(new Set([...base, cell.k]));
  }

  onPointerMove(event: PointerEvent) {
    if (!this.drag || event.pointerId !== this.drag.pointerId) return;
    const el = document.elementFromPoint(event.clientX, event.clientY)?.closest<HTMLElement>('[data-cell]');
    const k = el?.dataset['cell'];
    if (!k) return;
    this.selection.set(new Set([...this.drag.base, ...rectKeys(this.drag.from, k)]));
  }

  @HostListener('window:pointerup')
  @HostListener('window:pointercancel')
  endDrag() {
    this.drag = null;
  }

  selectRow(row: number, event: MouseEvent) {
    const l = this.layout();
    if (!l) return;
    const fromRow = event.shiftKey && this.anchor ? parseKey(this.anchor)[0] : row;
    this.selectRect(key(fromRow, 1), key(row, l.cols), event, key(row, 1));
  }

  selectCol(col: number, event: MouseEvent) {
    const l = this.layout();
    if (!l) return;
    const fromCol = event.shiftKey && this.anchor ? parseKey(this.anchor)[1] : col;
    this.selectRect(key(1, fromCol), key(l.rows, col), event, key(1, col));
  }

  private selectRect(a: string, b: string, event: MouseEvent, anchor: string) {
    const base = event.ctrlKey || event.metaKey ? this.selection() : new Set<string>();
    this.selection.set(new Set([...base, ...rectKeys(a, b)]));
    if (!event.shiftKey) this.anchor = anchor;
  }

  selectAll() {
    const l = this.layout();
    if (!l) return;
    this.selection.set(new Set(rectKeys(key(1, 1), key(l.rows, l.cols))));
    this.anchor = key(1, 1);
  }

  clearSelection() {
    this.selection.set(new Set());
  }

  private focusCell(k: string) {
    this.focused.set(k);
    setTimeout(() => this.gridEl()?.nativeElement.querySelector<HTMLElement>(`[data-cell="${k}"]`)?.focus());
  }

  onCellKey(event: KeyboardEvent, cell: Cell) {
    const l = this.layout();
    if (!l) return;
    const moves: Record<string, [number, number]> = { ArrowUp: [-1, 0], ArrowDown: [1, 0], ArrowLeft: [0, -1], ArrowRight: [0, 1] };
    const m = moves[event.key];
    if (m) {
      event.preventDefault();
      const next = key(clamp(cell.row + m[0], 1, l.rows), clamp(cell.col + m[1], 1, l.cols));
      this.focusCell(next);
      if (event.shiftKey) {
        this.anchor ??= cell.k;
        this.selection.set(new Set(rectKeys(this.anchor, next)));
      }
      return;
    }
    if (event.key === ' ' || event.key === 'Enter') {
      event.preventDefault();
      const next = new Set(event.ctrlKey || event.metaKey ? this.selection() : []);
      if (next.has(cell.k) && (event.ctrlKey || event.metaKey)) next.delete(cell.k);
      else next.add(cell.k);
      this.selection.set(next);
      this.anchor = cell.k;
    }
  }

  /** Skróty całego edytora; nie przechwytują pisania w polach formularza. */
  onEditorKey(event: KeyboardEvent) {
    const target = event.target as HTMLElement;
    if (target.closest('input, textarea, select')) return;
    const mod = event.ctrlKey || event.metaKey;
    const k = event.key.toLowerCase();
    if (mod && k === 'z' && !event.shiftKey) {
      event.preventDefault();
      this.undo();
    } else if (mod && (k === 'y' || (k === 'z' && event.shiftKey))) {
      event.preventDefault();
      this.redo();
    } else if (mod && k === 'a' && target.closest('[role="grid"]')) {
      event.preventDefault();
      this.selectAll();
    } else if (event.key === 'Escape' && this.selection().size) {
      this.clearSelection();
    } else if ((event.key === 'Delete' || event.key === 'Backspace') && this.sel().seats) {
      event.preventDefault();
      this.applyTool('remove');
    }
  }

  // ——— akcje na zaznaczeniu ———

  applyTool(tool: Tool) {
    const keys = [...this.selection()];
    if (!keys.length) return;
    let res = { changed: 0, locked: 0 };
    this.change((l) => {
      res = applyToCells(l, keys, tool);
      return res.changed ? undefined : null;
    });
    const msgs: string[] = [];
    if (res.changed) msgs.push(this.i18n.t('admin.halls.changed', { n: res.changed }));
    if (res.locked) msgs.push(this.i18n.t('admin.halls.skippedLocked', { n: res.locked }));
    this.message.set(msgs.join(' ') || this.i18n.t('admin.halls.nothingChanged'));
  }

  insertRowAt(at: number) {
    const ok = this.change((l) => insertRow(l, at));
    this.message.set(this.i18n.t(ok ? 'admin.halls.rowInserted' : 'admin.halls.gridMax', { n: MAX_GRID }));
  }

  insertColAt(at: number) {
    const ok = this.change((l) => insertCol(l, at));
    this.message.set(this.i18n.t(ok ? 'admin.halls.colInserted' : 'admin.halls.gridMax', { n: MAX_GRID }));
  }

  deleteSelected(axis: 'row' | 'col') {
    const lines = axis === 'row' ? this.sel().rows : this.sel().cols;
    const ok = this.change((l) => deleteLines(l, axis, lines));
    if (ok) {
      this.clearSelection();
      this.message.set(this.i18n.t(axis === 'row' ? 'admin.halls.rowsDeleted' : 'admin.halls.colsDeleted', { n: lines.length }));
    } else {
      this.message.set(this.i18n.t('admin.halls.deleteBlocked'));
    }
  }

  renumberAll() {
    this.change((l) => renumber(l));
    this.message.set(this.i18n.t('admin.halls.renumbered'));
  }

  // ——— opisy ———

  private pluralRules = new Intl.PluralRules('pl');

  /** Odmiana przez liczbę: klucz z końcówką .one / .few / .many. */
  plural(base: string, n: number): string {
    const form = this.pluralRules.select(n);
    return this.i18n.t(`${base}.${form === 'one' || form === 'few' ? form : 'many'}`, { n });
  }

  label(seat: SeatDraft) {
    return seat.rowLabel + seat.seatNumber;
  }

  /** Opis dla czytnika, np. „Rząd A, miejsce 1, Premium, Kasa, zablokowane” (zawiera widoczny numer). */
  describe(seat: SeatDraft): string {
    const parts = [
      this.i18n.t('admin.halls.seatName', { row: seat.rowLabel, n: seat.seatNumber }),
      this.i18n.t('admin.halls.tool.' + seat.zoneCode),
      this.i18n.t('admin.halls.tool.' + seat.poolStatus),
    ];
    if (seat.locked) parts.push(this.i18n.t('admin.halls.locked'));
    if (this.conflictSeats().includes(this.label(seat))) parts.push(this.i18n.t('admin.halls.conflict'));
    return parts.join(', ');
  }

  cellLabel(cell: Cell): string {
    return cell.seat ? this.describe(cell.seat) : this.i18n.t('admin.halls.emptyCell', { row: cell.row, col: cell.col });
  }

  async save() {
    const l = this.layout();
    const name = this.name().trim();
    this.saveError.set(null);
    this.conflictSeats.set([]);
    if (!name) {
      this.saveError.set(this.i18n.t('admin.halls.nameRequired'));
      return;
    }
    if (!l || l.seats.size === 0) {
      this.saveError.set(this.i18n.t('admin.halls.noSeats'));
      return;
    }
    if (l.seats.size > MAX_SEATS) {
      this.saveError.set(this.i18n.t('admin.halls.tooMany', { n: MAX_SEATS }));
      return;
    }
    if (this.duplicates().length) {
      this.saveError.set(this.i18n.t('admin.halls.duplicates', { labels: this.duplicates().join(', ') }));
      return;
    }

    this.saving.set(true);
    try {
      const id = this.hallId();
      let hall;
      if (id === null) {
        hall = await this.api.create(name, toInputs(l));
      } else {
        if (name !== this.savedName) await this.api.rename(id, name);
        hall = await this.api.saveSeats(id, toInputs(l));
      }
      this.hallId.set(hall.id);
      this.savedName = hall.name;
      this.name.set(hall.name);
      this.setLayout(fromHall(hall));
      this.undoStack.set([]);
      this.redoStack.set([]);
      this.layoutDirty.set(false);
      this.notify.success(this.i18n.t('admin.halls.saved', { name: hall.name }));
      if (id === null) void this.router.navigate(['/admin/halls', hall.id], { replaceUrl: true });
    } catch (err) {
      const seats = (apiErrorBody(err)?.errors?.['seats'] ?? []) as string[];
      if (httpStatus(err) === 409 && seats.length) this.conflictSeats.set(seats);
      this.saveError.set(apiErrorMessage(err, this.i18n.t('admin.saveError')) + (seats.length ? ` (${seats.join(', ')})` : ''));
    } finally {
      this.saving.set(false);
    }
  }

  /** Odrzuca niezapisane zmiany: wczytuje salę ponownie. */
  async discard() {
    this.undoStack.set([]);
    this.redoStack.set([]);
    this.clearSelection();
    this.layoutDirty.set(false);
    this.conflictSeats.set([]);
    this.saveError.set(null);
    this.message.set('');
    const id = this.hallId();
    if (id === null) {
      this.layout.set(null);
      this.name.set('');
      return;
    }
    this.state.set('loading');
    await this.ngOnInit();
  }
}

function clamp(n: number, min: number, max: number) {
  return Math.min(max, Math.max(min, Math.round(Number(n) || min)));
}
