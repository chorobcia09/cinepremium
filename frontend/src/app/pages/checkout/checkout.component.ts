import { Component, inject, computed, signal, OnInit } from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { ReservationService } from '../../services/reservation.service';
import { DatePipe, DecimalPipe } from '@angular/common';
import { Router } from '@angular/router';
import { AuthService } from '../../services/auth-service';
import { BookingService, SeatPlan } from '../../services/booking.service';
import { MovieService } from '../../services/movie-service';

interface TicketConfiguration {
  seatId: number;
  rowLetter: string;
  seatNumber: number;
  zoneLabel: string;
  price: number;
}

@Component({
  selector: 'app-checkout',
  standalone: true,
  imports: [DatePipe, DecimalPipe],
  templateUrl: './checkout.component.html',
})
export class CheckoutComponent implements OnInit {
  private router = inject(Router);
  private reservationService = inject(ReservationService);
  private booking = inject(BookingService);
  private movieService = inject(MovieService);
  public authService = inject(AuthService);

  showId = computed(() => this.reservationService.state().showId);
  movieTitle = computed(() => this.reservationService.state().movieTitle);
  startTime = computed(() => this.reservationService.state().startTime);
  hallName = computed(() => this.reservationService.state().hallName);
  selectedSeatIds = computed(() => this.reservationService.state().selectedSeatIds);

  private plan = signal<SeatPlan | null>(null);
  submitting = signal(false);
  errorMessage = signal<string | null>(null);

  /** Bilety z wybranych miejsc; cena to cena strefy z planu (orientacyjna, ostateczną liczy serwer). */
  tickets = computed<TicketConfiguration[]>(() => {
    const selected = new Set(this.selectedSeatIds());
    return (this.plan()?.seats ?? [])
      .filter((s) => selected.has(s.id))
      .map((s) => ({
        seatId: s.id,
        rowLetter: s.rowLabel,
        seatNumber: s.seatNumber,
        zoneLabel: s.zoneLabel,
        price: Number(s.pricePln),
      }))
      .sort((a, b) => a.rowLetter.localeCompare(b.rowLetter) || a.seatNumber - b.seatNumber);
  });

  totalPrice = computed(() => this.tickets().reduce((sum, ticket) => sum + ticket.price, 0));

  async ngOnInit() {
    const id = this.showId();
    if (!id) return;

    // po odświeżeniu strony uzupełnij dane seansu z API
    const info = await this.movieService.getScreening(id);
    if (info) this.reservationService.updateShowDetails(info.id, info.movieTitle, info.startTime, info.hallName);

    await this.fetchPlan();
  }

  private async fetchPlan() {
    const id = this.showId();
    if (!id) return;
    try {
      const plan = await this.booking.getSeatPlan(id);
      this.plan.set(plan);
      const free = new Set(plan.seats.filter((s) => s.availability === 'free').map((s) => s.id));
      const kept = this.selectedSeatIds().filter((seatId) => free.has(seatId));
      if (kept.length !== this.selectedSeatIds().length) this.reservationService.updateSeats(kept);
    } catch (err) {
      console.error('Błąd pobierania struktury sali:', err);
    }
  }

  removeTicket(seatId: number) {
    this.reservationService.updateSeats(this.selectedSeatIds().filter((id) => id !== seatId));
  }

  /** POST /orders → przekierowanie na stronę płatności Przelewy24 (FR-RES-09, FR-PAY-02). */
  async submitOrder() {
    const showId = this.showId();
    const seatIds = this.selectedSeatIds();
    if (!showId || seatIds.length === 0 || this.submitting()) return;

    this.submitting.set(true);
    this.errorMessage.set(null);

    try {
      const result = await this.booking.createOrder(showId, seatIds);
      this.reservationService.clearReservation();

      if (result.paymentUrl) {
        window.location.href = result.paymentUrl;
        return;
      }
      // chwilowy błąd bramki: zamówienie istnieje, strona wyniku pokaże przycisk „Ponów płatność” (FR-PAY-04)
      this.router.navigate(['/orders', result.order.id, 'payment-result']);
    } catch (err) {
      await this.handleOrderError(err);
    } finally {
      this.submitting.set(false);
    }
  }

  private async handleOrderError(err: unknown) {
    const e = err instanceof HttpErrorResponse ? err : null;
    console.error('Błąd składania rezerwacji:', err);

    if (e?.status === 401) {
      this.authService.clearSession();
      this.router.navigate(['/login']);
      return;
    }
    if (e?.status === 409) {
      // NFR-NIE-02: miejsce zajęte, odśwież plan i pokaż komunikat z backendu
      this.errorMessage.set(e.error?.message ?? 'Jedno lub więcej wybranych miejsc jest już zajętych!');
      await this.fetchPlan();
      return;
    }
    this.errorMessage.set(e?.error?.message ?? 'Nie udało się sfinalizować zamówienia.');
  }
}
