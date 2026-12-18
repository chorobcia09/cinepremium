import { Component, ElementRef, OnInit, computed, inject, signal, viewChild } from '@angular/core';
import { DatePipe, DecimalPipe } from '@angular/common';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { ReservationService } from '../../services/reservation.service';
import { AuthService } from '../../services/auth-service';
import { MovieService } from '../../services/movie-service';
import { BookingService, PlanSeat, SeatPlan } from '../../services/booking.service';
import { TPipe } from '../../core/i18n/t.pipe';
import { I18nService } from '../../core/i18n/i18n.service';
import { apiErrorMessage } from '../../core/api-error';

export const MAX_SEATS = 10; // FR-RES-01

type SeatState = 'free' | 'selected' | 'taken' | 'unavailable';

/** Komórka siatki: miejsce albo przejście (puste pole planu). */
interface GridCell {
  seat: PlanSeat | null;
}

interface RoomRow {
  gridRow: number;
  label: string;
  cells: GridCell[];
}

type Direction = 'left' | 'right' | 'up' | 'down';

/**
 * Plan sali seansu (FR-SEAT-01…06) z wyborem 1–10 miejsc (FR-RES-01).
 * Dostępność (NFR-UZY-02…04): jedno miejsce w kolejności Tab, strzałki przenoszą między fotelami,
 * Enter i spacja wybierają; czytnik ekranu dostaje pełny opis fotela; status ma też kształt (✓, ×, –);
 * fotel ma 44×44 px, a szeroki plan przewija się w swoim polu, nie cała strona.
 */
@Component({
  selector: 'app-seat-picker',
  imports: [DecimalPipe, DatePipe, RouterLink, TPipe],
  templateUrl: './seat-picker.component.html',
})
export class SeatPicker implements OnInit {
  private router = inject(Router);
  private route = inject(ActivatedRoute);
  private reservationService = inject(ReservationService);
  private movieService = inject(MovieService);
  private booking = inject(BookingService);
  private i18n = inject(I18nService);
  public authService = inject(AuthService);

  private planEl = viewChild<ElementRef<HTMLElement>>('planGrid');

  readonly maxSeats = MAX_SEATS;
  movieTitle = computed(() => this.reservationService.state().movieTitle);
  startTime = computed(() => this.reservationService.state().startTime);
  hallName = computed(() => this.reservationService.state().hallName);
  selectedSeats = computed(() => this.reservationService.state().selectedSeatIds);

  plan = signal<SeatPlan | null>(null);
  state = signal<'loading' | 'ready' | 'not-found' | 'error'>('loading');
  errorMessage = signal('');
  movieId = signal<number | null>(null);
  showId: number | null = null;

  /** Komunikat dla czytnika ekranu i limit 10 miejsc. */
  announcement = signal('');
  limitReached = signal(false);
  /** Miejsce, które jest w kolejności Tab (roving tabindex). */
  focusedSeatId = signal<number | null>(null);

  /** Wybór miejsc jest zablokowany, gdy seans się rozpoczął lub jest odwołany (FR-RES-11). */
  bookable = computed(() => this.plan()?.bookable ?? false);
  isClient = computed(() => this.authService.isLoggedIn() && this.authService.role() === 'client');
  isStaff = computed(() => this.authService.isLoggedIn() && !!this.authService.role() && this.authService.role() !== 'client');

  async ngOnInit() {
    const idParam = this.route.snapshot.paramMap.get('id');
    const id = Number(idParam);
    if (!idParam || !Number.isInteger(id) || id <= 0) {
      this.state.set('not-found');
      return;
    }
    this.showId = id;

    try {
      // dane seansu z API, więc działa też po odświeżeniu strony (F5)
      const info = await this.movieService.getScreening(id);
      if (!info) {
        this.state.set('not-found');
        return;
      }
      this.movieId.set(info.movieId);
      this.reservationService.updateShowDetails(info.id, info.movieTitle, info.startTime, info.hallName);
      await this.fetchSeats();
      this.state.set('ready');
    } catch (err) {
      this.errorMessage.set(apiErrorMessage(err, this.i18n.t('seats.loadError')));
      this.state.set('error');
    }
  }

  /** GET /screenings/{id}/seats; usuwa z wyboru miejsca, które w międzyczasie przestały być wolne. */
  async fetchSeats() {
    if (!this.showId) return;
    const plan = await this.booking.getSeatPlan(this.showId);
    this.plan.set(plan);
    const free = new Set(plan.seats.filter((s) => s.availability === 'free').map((s) => s.id));
    const kept = this.selectedSeats().filter((id) => free.has(id));
    if (kept.length !== this.selectedSeats().length) this.reservationService.updateSeats(kept);
    if (!this.focusedSeatId() || !plan.seats.some((s) => s.id === this.focusedSeatId())) {
      this.focusedSeatId.set((plan.seats.find((s) => s.availability === 'free') ?? this.orderedSeats()[0])?.id ?? null);
    }
  }

  roomRows = computed<RoomRow[]>(() => {
    const plan = this.plan();
    if (!plan) return [];
    const byRow = new Map<number, PlanSeat[]>();
    for (const s of plan.seats) {
      if (!byRow.has(s.gridRow)) byRow.set(s.gridRow, []);
      byRow.get(s.gridRow)!.push(s);
    }
    return [...byRow.keys()]
      .sort((a, b) => a - b)
      .map((gridRow) => {
        const seats = byRow.get(gridRow)!;
        const byColumn = new Map(seats.map((s) => [s.gridColumn, s]));
        const cells: GridCell[] = [];
        for (let col = 1; col <= plan.gridColumns; col++) cells.push({ seat: byColumn.get(col) ?? null });
        return { gridRow, label: seats[0].rowLabel, cells };
      });
  });

  private orderedSeats = computed(() =>
    [...(this.plan()?.seats ?? [])].sort((a, b) => a.gridRow - b.gridRow || a.gridColumn - b.gridColumn),
  );

  selectedSeatsDetails = computed(() => {
    const selected = new Set(this.selectedSeats());
    return this.orderedSeats().filter((s) => selected.has(s.id));
  });

  /** Kwota orientacyjna z cen stref; ostateczną liczy serwer (NFR-BEZ-05). */
  totalPrice = computed(() => this.selectedSeatsDetails().reduce((sum, s) => sum + Number(s.pricePln), 0));

  seatState(seat: PlanSeat): SeatState {
    if (seat.availability === 'taken') return 'taken';
    if (seat.availability === 'unavailable') return 'unavailable';
    return this.selectedSeats().includes(seat.id) ? 'selected' : 'free';
  }

  seatLabel(seat: PlanSeat): string {
    const state = this.seatState(seat);
    const key = { free: 'seats.stateFree', selected: 'seats.stateSelected', taken: 'seats.stateTaken', unavailable: 'seats.stateUnavailable' }[state];
    return this.i18n.t('seats.seatLabel', {
      hall: this.hallName(),
      row: seat.rowLabel,
      seat: seat.seatNumber,
      zone: seat.zoneLabel,
      price: Number(seat.pricePln).toFixed(2).replace('.', ','),
      state: this.i18n.t(key),
    });
  }

  seatSymbol(seat: PlanSeat): string {
    return { free: String(seat.seatNumber), selected: '✓', taken: '×', unavailable: '–' }[this.seatState(seat)];
  }

  toggleSeat(seat: PlanSeat) {
    this.focusedSeatId.set(seat.id);
    if (seat.availability !== 'free' || !this.bookable()) return;

    const current = this.selectedSeats();
    const labelParams = { row: seat.rowLabel, seat: seat.seatNumber };
    if (current.includes(seat.id)) {
      this.reservationService.updateSeats(current.filter((id) => id !== seat.id));
      this.limitReached.set(false);
      this.announcement.set(this.i18n.t('seats.announceRemoved', labelParams));
      return;
    }
    if (current.length >= MAX_SEATS) {
      this.limitReached.set(true);
      this.announcement.set(this.i18n.t('seats.limit'));
      return;
    }
    this.reservationService.updateSeats([...current, seat.id]);
    this.announcement.set(this.i18n.t('seats.announceAdded', labelParams));
  }

  removeSeat(seat: PlanSeat) {
    this.reservationService.updateSeats(this.selectedSeats().filter((id) => id !== seat.id));
    this.limitReached.set(false);
  }

  onSeatKey(event: KeyboardEvent, seat: PlanSeat) {
    const dir: Record<string, Direction> = { ArrowLeft: 'left', ArrowRight: 'right', ArrowUp: 'up', ArrowDown: 'down' };
    const d = dir[event.key];
    if (d) {
      event.preventDefault();
      const next = this.neighbour(seat, d);
      if (next) this.focusSeat(next.id);
    } else if (event.key === 'Home' || event.key === 'End') {
      event.preventDefault();
      const seats = this.orderedSeats();
      const target = event.key === 'Home' ? seats[0] : seats[seats.length - 1];
      if (target) this.focusSeat(target.id);
    }
  }

  /** Najbliższe miejsce w danym kierunku: w rzędzie następne po kolumnie, w pionie najbliższa kolumna w sąsiednim rzędzie. */
  neighbour(seat: PlanSeat, dir: Direction): PlanSeat | null {
    const seats = this.orderedSeats();
    if (dir === 'left' || dir === 'right') {
      const row = seats.filter((s) => s.gridRow === seat.gridRow);
      const sorted = dir === 'right' ? row : [...row].reverse();
      return sorted.find((s) => (dir === 'right' ? s.gridColumn > seat.gridColumn : s.gridColumn < seat.gridColumn)) ?? null;
    }
    const rows = [...new Set(seats.map((s) => s.gridRow))].sort((a, b) => a - b);
    const idx = rows.indexOf(seat.gridRow) + (dir === 'down' ? 1 : -1);
    if (idx < 0 || idx >= rows.length) return null;
    const candidates = seats.filter((s) => s.gridRow === rows[idx]);
    return candidates.reduce<PlanSeat | null>(
      (best, s) => (!best || Math.abs(s.gridColumn - seat.gridColumn) < Math.abs(best.gridColumn - seat.gridColumn) ? s : best),
      null,
    );
  }

  private focusSeat(id: number) {
    this.focusedSeatId.set(id);
    setTimeout(() => this.planEl()?.nativeElement.querySelector<HTMLElement>(`[data-seat-id="${id}"]`)?.focus());
  }

  goToCheckout() {
    if (this.selectedSeats().length > 0 && this.showId && this.bookable()) this.router.navigate(['/checkout']);
  }
}
