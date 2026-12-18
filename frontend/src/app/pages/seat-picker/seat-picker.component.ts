import { Component, OnInit, signal, computed, inject } from '@angular/core';
import { DecimalPipe, NgClass, DatePipe } from '@angular/common';
import { Router, ActivatedRoute, RouterLink } from '@angular/router';
import { ReservationService } from '../../services/reservation.service';
import { AuthService } from '../../services/auth-service';
import { MovieService } from '../../services/movie-service';
import { BookingService, PlanSeat, SeatPlan, ZoneCode } from '../../services/booking.service';

type SeatType = 'STANDARD' | 'PREMIUM' | 'VIP';

/** Komórka siatki sali: miejsce albo przejście (puste pole planu, NFR-ROZ-03). */
interface GridCell {
  seat: { id: number; number: number; isTaken: boolean; type: SeatType } | null;
}

interface RoomRow {
  letter: string;
  cells: GridCell[];
}

const ZONE_TYPE: Record<ZoneCode, SeatType> = { normal: 'STANDARD', premium: 'PREMIUM', vip: 'VIP' };

@Component({
  selector: 'app-seat-picker',
  standalone: true,
  imports: [DecimalPipe, NgClass, DatePipe, RouterLink],
  templateUrl: './seat-picker.component.html',
})
export class SeatPicker implements OnInit {
  private router = inject(Router);
  private route = inject(ActivatedRoute);
  private reservationService = inject(ReservationService);
  private movieService = inject(MovieService);
  private booking = inject(BookingService);
  public authService = inject(AuthService);

  movieTitle = computed(() => this.reservationService.state().movieTitle);
  startTime = computed(() => this.reservationService.state().startTime);
  hallName = computed(() => this.reservationService.state().hallName);
  selectedSeats = computed(() => this.reservationService.state().selectedSeatIds);

  plan = signal<SeatPlan | null>(null);
  loadError = signal<string | null>(null);
  showId: number | null = null;

  /** Wybór miejsc jest zablokowany, gdy seans się rozpoczął lub jest odwołany (FR-RES-11). */
  bookable = computed(() => this.plan()?.bookable ?? false);

  async ngOnInit() {
    const idParam = this.route.snapshot.paramMap.get('id');
    if (!idParam) return;
    this.showId = +idParam;

    // Dane seansu z API, więc działa też po odświeżeniu strony (F5)
    const info = await this.movieService.getScreening(this.showId);
    if (!info) {
      this.loadError.set('Seans nie został znaleziony');
      return;
    }
    this.reservationService.updateShowDetails(info.id, info.movieTitle, info.startTime, info.hallName);

    await this.fetchSeats();
  }

  /** GET /screenings/{id}/seats: odświeża plan (np. po 409 z POST /orders). */
  async fetchSeats() {
    if (!this.showId) return;
    try {
      const plan = await this.booking.getSeatPlan(this.showId);
      this.plan.set(plan);
      // usuń z wyboru miejsca, które w międzyczasie przestały być wolne
      const free = new Set(plan.seats.filter((s) => s.availability === 'free').map((s) => s.id));
      const kept = this.selectedSeats().filter((id) => free.has(id));
      if (kept.length !== this.selectedSeats().length) this.reservationService.updateSeats(kept);
    } catch (err) {
      console.error('Błąd pobierania planu sali:', err);
      this.loadError.set('Nie udało się pobrać planu sali.');
    }
  }

  roomRows = computed<RoomRow[]>(() => {
    const plan = this.plan();
    if (!plan || plan.seats.length === 0) return [];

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
        for (let col = 1; col <= plan.gridColumns; col++) {
          const s = byColumn.get(col);
          cells.push({
            seat: s
              ? { id: s.id, number: s.seatNumber, isTaken: s.availability !== 'free', type: ZONE_TYPE[s.zoneCode] }
              : null,
          });
        }
        return { letter: seats[0].rowLabel, cells };
      });
  });

  selectedSeatsDetails = computed(() => {
    const selected = new Set(this.selectedSeats());
    return (this.plan()?.seats ?? [])
      .filter((s) => selected.has(s.id))
      .map((s) => ({ id: s.id, row: s.rowLabel, number: s.seatNumber, type: s.zoneLabel }));
  });

  /** Kwota orientacyjna z cen stref; ostateczną liczy serwer (NFR-BEZ-05). */
  totalPrice = computed(() => {
    const selected = new Set(this.selectedSeats());
    return (this.plan()?.seats ?? []).filter((s) => selected.has(s.id)).reduce((sum, s) => sum + Number(s.pricePln), 0);
  });

  zonePrice(code: ZoneCode): string {
    const zone = this.plan()?.zones.find((z) => z.code === code);
    return zone ? Number(zone.pricePln).toFixed(0) : '–';
  }

  isSelected(seatId: number): boolean {
    return this.selectedSeats().includes(seatId);
  }

  toggleSeat(seat: { id: number; isTaken: boolean }) {
    if (seat.isTaken || !this.bookable()) return;

    const currentIds = this.selectedSeats();
    if (!currentIds.includes(seat.id) && currentIds.length >= 10) return; // FR-RES-01: najwyżej 10 miejsc

    const newIds = currentIds.includes(seat.id) ? currentIds.filter((id) => id !== seat.id) : [...currentIds, seat.id];
    this.reservationService.updateSeats(newIds);
  }

  goToCheckout() {
    if (this.selectedSeats().length > 0 && this.showId) {
      this.router.navigate(['/checkout']);
    }
  }
}
