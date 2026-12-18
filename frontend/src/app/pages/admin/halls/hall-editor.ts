import { Component, ElementRef, OnInit, computed, inject, input, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { AdminHallsService } from '../../../services/admin-halls.service';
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
  applyTool,
  duplicateLabels,
  fromHall,
  generate,
  key,
  renumber,
  resize,
  toInputs,
} from './hall-layout';

interface Cell {
  row: number;
  col: number;
  seat: SeatDraft | null;
}

const ZONE_SHORT: Record<string, string> = { normal: 'N', premium: 'P', vip: 'V' };

/**
 * Edytor sali (FR-ADM-01): nazwa, siatka rzędów i kolumn, miejsca ze strefą i pulą (online, kasa, wyłączone).
 * Klik (albo Enter/spacja) na polu stosuje wybrane narzędzie; strzałki przechodzą po siatce.
 * Miejsca z rezerwacją na przyszły seans są zablokowane. Zapis wysyła pełny docelowy układ.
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
  readonly tools: { value: Tool; key: string }[] = [
    { value: 'normal', key: 'admin.halls.tool.normal' },
    { value: 'premium', key: 'admin.halls.tool.premium' },
    { value: 'vip', key: 'admin.halls.tool.vip' },
    { value: 'online', key: 'admin.halls.tool.online' },
    { value: 'box_office', key: 'admin.halls.tool.box_office' },
    { value: 'disabled', key: 'admin.halls.tool.disabled' },
    { value: 'add', key: 'admin.halls.tool.add' },
    { value: 'remove', key: 'admin.halls.tool.remove' },
  ];

  state = signal<'loading' | 'ready' | 'error'>('loading');
  loadError = signal('');
  hallId = signal<number | null>(null);
  name = signal('');
  savedName = '';
  layout = signal<Layout | null>(null);
  /** Licznik zmian układu (Map zmieniamy w miejscu). */
  private version = signal(0);
  tool = signal<Tool>('premium');
  dirty = signal(false);
  saving = signal(false);
  saveError = signal<string | null>(null);
  conflictSeats = signal<string[]>([]);
  message = signal('');
  focused = signal<string>(key(1, 1));

  // nowa sala: generator układu
  genRows = signal(8);
  genPerRow = signal(12);
  // zmiana rozmiaru siatki
  sizeRows = signal(1);
  sizeCols = signal(1);

  private gridEl = viewChild<ElementRef<HTMLElement>>('grid');

  isNew = computed(() => this.hallId() === null);

  rows = computed<Cell[][]>(() => {
    this.version();
    const l = this.layout();
    if (!l) return [];
    return Array.from({ length: l.rows }, (_, r) =>
      Array.from({ length: l.cols }, (_, c) => ({ row: r + 1, col: c + 1, seat: l.seats.get(key(r + 1, c + 1)) ?? null })),
    );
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
    this.sizeRows.set(l.rows);
    this.sizeCols.set(l.cols);
    this.version.update((v) => v + 1);
  }

  private touch() {
    this.version.update((v) => v + 1);
    this.dirty.set(true);
    this.conflictSeats.set([]);
  }

  generateLayout() {
    const rows = clamp(this.genRows(), 1, 26);
    const per = clamp(this.genPerRow(), 1, MAX_GRID);
    this.setLayout(generate(rows, per));
    this.dirty.set(true);
  }

  applySize() {
    const l = this.layout();
    if (!l) return;
    const next = resize(l, clamp(this.sizeRows(), 1, MAX_GRID), clamp(this.sizeCols(), 1, MAX_GRID));
    if (!next) {
      this.message.set(this.i18n.t('admin.halls.resizeLocked'));
      return;
    }
    this.setLayout(next);
    this.touch();
  }

  renumberAll() {
    const l = this.layout();
    if (!l) return;
    renumber(l);
    this.touch();
    this.message.set(this.i18n.t('admin.halls.renumbered'));
  }

  apply(cell: Cell) {
    const l = this.layout();
    if (!l) return;
    this.focused.set(key(cell.row, cell.col));
    const result = applyTool(l, cell.row, cell.col, this.tool());
    if (result === 'locked') this.message.set(this.i18n.t('admin.halls.lockedSeat', { label: this.label(cell.seat!) }));
    else if (result === 'changed') {
      this.touch();
      const seat = l.seats.get(key(cell.row, cell.col));
      this.message.set(seat ? this.describe(seat) : this.i18n.t('admin.halls.aisle'));
    }
  }

  onKey(event: KeyboardEvent, cell: Cell) {
    const l = this.layout();
    if (!l) return;
    const moves: Record<string, [number, number]> = { ArrowUp: [-1, 0], ArrowDown: [1, 0], ArrowLeft: [0, -1], ArrowRight: [0, 1] };
    const m = moves[event.key];
    if (!m) return;
    event.preventDefault();
    const row = clamp(cell.row + m[0], 1, l.rows);
    const col = clamp(cell.col + m[1], 1, l.cols);
    this.focused.set(key(row, col));
    setTimeout(() => this.gridEl()?.nativeElement.querySelector<HTMLElement>(`[data-cell="${key(row, col)}"]`)?.focus());
  }

  label(seat: SeatDraft) {
    return seat.rowLabel + seat.seatNumber;
  }

  short(seat: SeatDraft) {
    return ZONE_SHORT[seat.zoneCode];
  }

  /** Opis dla czytnika, np. „A1, Premium, Kasa, zablokowane”. */
  describe(seat: SeatDraft): string {
    const parts = [
      this.label(seat),
      this.i18n.t('admin.halls.tool.' + seat.zoneCode),
      this.i18n.t('admin.halls.tool.' + seat.poolStatus),
    ];
    if (seat.locked) parts.push(this.i18n.t('admin.halls.locked'));
    if (this.conflictSeats().includes(this.label(seat))) parts.push(this.i18n.t('admin.halls.conflict'));
    return parts.join(', ');
  }

  cellLabel(cell: Cell): string {
    return cell.seat
      ? this.describe(cell.seat)
      : this.i18n.t('admin.halls.emptyCell', { row: cell.row, col: cell.col });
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
      this.dirty.set(false);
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
    const id = this.hallId();
    if (id === null) {
      this.layout.set(null);
      this.dirty.set(false);
      return;
    }
    this.state.set('loading');
    await this.ngOnInit();
    this.dirty.set(false);
    this.conflictSeats.set([]);
    this.saveError.set(null);
  }
}

function clamp(n: number, min: number, max: number) {
  return Math.min(max, Math.max(min, Math.round(Number(n) || min)));
}
