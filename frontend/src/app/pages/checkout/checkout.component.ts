import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { DatePipe, DecimalPipe } from '@angular/common';
import { Router, RouterLink } from '@angular/router';
import { ReservationService } from '../../services/reservation.service';
import { BookingService, SeatPlan } from '../../services/booking.service';
import { MovieService } from '../../services/movie-service';
import { TPipe } from '../../core/i18n/t.pipe';
import { I18nService } from '../../core/i18n/i18n.service';
import { apiErrorMessage, httpStatus } from '../../core/api-error';

interface TicketLine {
  seatId: number;
  rowLetter: string;
  seatNumber: number;
  zoneLabel: string;
  price: number;
}

/**
 * Podsumowanie zamówienia (krok 3 z 4: karta filmu → godzina → plan sali → podsumowanie → płatność, NFR-UZY-06).
 * POST /orders → przekierowanie do Przelewy24 (FR-RES-09, FR-PAY-02). Metodę płatności wybiera się u operatora.
 */
@Component({
  selector: 'app-checkout',
  imports: [DatePipe, DecimalPipe, RouterLink, TPipe],
  templateUrl: './checkout.component.html',
})
export class CheckoutComponent implements OnInit {
  private router = inject(Router);
  private reservationService = inject(ReservationService);
  private booking = inject(BookingService);
  private movieService = inject(MovieService);
  private i18n = inject(I18nService);

  showId = computed(() => this.reservationService.state().showId);
  movieTitle = computed(() => this.reservationService.state().movieTitle);
  startTime = computed(() => this.reservationService.state().startTime);
  hallName = computed(() => this.reservationService.state().hallName);
  selectedSeatIds = computed(() => this.reservationService.state().selectedSeatIds);

  posterUrl = signal<string | null>(null);
  private plan = signal<SeatPlan | null>(null);
  submitting = signal(false);
  errorMessage = signal<string | null>(null);

  /** Bilety z wybranych miejsc; cena to cena strefy z planu (orientacyjna, ostateczną liczy serwer). */
  tickets = computed<TicketLine[]>(() => {
    const selected = new Set(this.selectedSeatIds());
    return (this.plan()?.seats ?? [])
      .filter((s) => selected.has(s.id))
      .map((s) => ({ seatId: s.id, rowLetter: s.rowLabel, seatNumber: s.seatNumber, zoneLabel: s.zoneLabel, price: Number(s.pricePln) }))
      .sort((a, b) => a.rowLetter.localeCompare(b.rowLetter) || a.seatNumber - b.seatNumber);
  });

  totalPrice = computed(() => this.tickets().reduce((sum, t) => sum + t.price, 0));

  async ngOnInit() {
    const id = this.showId();
    if (!id) return;
    try {
      // po odświeżeniu strony uzupełnij dane seansu z API
      const info = await this.movieService.getScreening(id);
      if (info) {
        this.reservationService.updateShowDetails(info.id, info.movieTitle, info.startTime, info.hallName);
        this.posterUrl.set(info.posterUrl);
      }
      await this.fetchPlan();
    } catch {
      // błąd sieci lub serwera pokazuje interceptor
    }
  }

  private async fetchPlan() {
    const id = this.showId();
    if (!id) return;
    const plan = await this.booking.getSeatPlan(id);
    this.plan.set(plan);
    const free = new Set(plan.seats.filter((s) => s.availability === 'free').map((s) => s.id));
    const kept = this.selectedSeatIds().filter((seatId) => free.has(seatId));
    if (kept.length !== this.selectedSeatIds().length) this.reservationService.updateSeats(kept);
  }

  removeTicket(seatId: number) {
    this.reservationService.updateSeats(this.selectedSeatIds().filter((id) => id !== seatId));
  }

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
      // chwilowy błąd bramki: zamówienie istnieje, strona wyniku pokaże podsumowanie i „Ponów płatność” (FR-RES-09)
      await this.router.navigate(['/orders', result.order.id, 'payment-result']);
    } catch (err) {
      await this.handleOrderError(err);
    } finally {
      this.submitting.set(false);
    }
  }

  private async handleOrderError(err: unknown) {
    const status = httpStatus(err);
    if (status === 401) return; // sesja wygasła: interceptor wylogowuje i przenosi do logowania
    if (status === 409) {
      // FR-RES-04: miejsce zajęte, komunikat z backendu i odświeżony plan
      this.errorMessage.set(apiErrorMessage(err, this.i18n.t('checkout.takenError')));
      await this.fetchPlan().catch(() => undefined);
      return;
    }
    if (status === 422 || status === 404) {
      // seans odwołany lub rozpoczęty, zły wybór miejsc, seans nie istnieje
      this.errorMessage.set(apiErrorMessage(err, this.i18n.t('checkout.fallbackError')));
      await this.fetchPlan().catch(() => undefined);
      return;
    }
    this.errorMessage.set(apiErrorMessage(err, this.i18n.t('checkout.fallbackError')));
  }
}
