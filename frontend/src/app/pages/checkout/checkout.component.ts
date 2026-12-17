import { Component, inject, computed, signal, OnInit, effect } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { ReservationService } from '../../services/reservation.service';
import { DatePipe, DecimalPipe } from '@angular/common';
import { Router } from '@angular/router'; // <-- Dodajemy Router
import { AuthService } from '../../services/auth-service'; // <-- DODAJ TEN IMPORT

interface ApiSeat {
  id: number;
  row: number;
  spot: number;
  type: 'STANDARD' | 'PREMIUM' | 'VIP' | 'Premium' | 'Normalny'; // Wspieramy obie konwencje
  is_available: boolean;
}

interface TicketConfiguration {
  seatId: number;
  rowLetter: string;
  seatNumber: number;
  price: number;
}

@Component({
  selector: 'app-checkout',
  standalone: true,
  imports: [DatePipe, DecimalPipe, ],
  templateUrl: './checkout.component.html'
})
export class CheckoutComponent implements OnInit {
  private http = inject(HttpClient);
  private router = inject(Router); // <-- Wstrzyknięcie routera
  private reservationService = inject(ReservationService);
  public authService = inject(AuthService); // <-- Upewnij się, że to jest tutaj, a nie wyżej w imports!

  showId = computed(() => this.reservationService.state().showId);
  movieTitle = computed(() => this.reservationService.state().movieTitle);
  startTime = computed(() => this.reservationService.state().startTime);
  selectedSeatIds = computed(() => this.reservationService.state().selectedSeatIds);

  private rawSeats = signal<ApiSeat[]>([]);
  tickets = signal<TicketConfiguration[]>([]);

  // Słownik cen zgodny z Twoim kontrolerem w Laravelu
  private readonly PRICE_MAP: Record<string, number> = {
    'VIP': 50.00,
    'PREMIUM': 35.00,
    'Premium': 35.00,
    'STANDARD': 25.00,
    'Normalny': 25.00
  };

  // Dynamiczna łączna cena wyliczana jako suma cen poszczególnych biletów
  totalPrice = computed(() => {
    return this.tickets().reduce((sum, ticket) => sum + ticket.price, 0);
  });

  constructor() {
    effect(() => {
      const currentIds = this.selectedSeatIds();
      const seats = this.rawSeats();

      if (seats.length > 0) {
        // Filtrujemy bilety, które mogły zostać usunięte
        let updatedTickets = this.tickets().filter(t => currentIds.includes(t.seatId));

        currentIds.forEach(id => {
          if (!updatedTickets.some(t => t.seatId === id)) {
            const seatDetails = seats.find(s => s.id === id);
            if (seatDetails) {
              // Pobieramy cenę dynamicznie z mapy na podstawie typu fotela z bazy danych
              const ticketPrice = this.PRICE_MAP[seatDetails.type] || 25.00;

              updatedTickets.push({
                seatId: id,
                rowLetter: String.fromCharCode(64 + seatDetails.row),
                seatNumber: seatDetails.spot,
                price: ticketPrice
              });
            }
          }
        });

        updatedTickets.sort((a, b) => a.rowLetter.localeCompare(b.rowLetter) || a.seatNumber - b.seatNumber);

        if (JSON.stringify(this.tickets()) !== JSON.stringify(updatedTickets)) {
          this.tickets.set(updatedTickets);
        }
      }
    }, { allowSignalWrites: true });
  }

  ngOnInit() {
    this.fetchShowSeats();
  }

  fetchShowSeats() {
    const id = this.showId();
    if (!id) return;

    this.http.get<{ show_id?: number, seats: ApiSeat[] }>(`http://127.0.0.1:8000/api/shows/${id}/seats`)
      .subscribe({
        next: (data) => this.rawSeats.set(data.seats),
        error: (err) => console.error('Błąd pobierania struktury sali:', err)
      });
  }

  removeTicket(seatId: number) {
    const currentIds = this.selectedSeatIds();
    const updatedIds = currentIds.filter(id => id !== seatId);
    this.reservationService.updateSeats(updatedIds);
  }

  // NOWA METODA: Wysyłanie rezerwacji do bazy danych przez API Laravela
  submitOrder() {
    const showId = this.showId();
    const seatIds = this.selectedSeatIds();

    if (!showId || seatIds.length === 0) return;

    const requestBody = {
      showId: showId,
      seatIds: seatIds
    };

    const token = localStorage.getItem('user_token');

    // Konfigurujemy nagłówek autoryzacji dla Laravela
    const headers = {
      'Authorization': `Bearer ${token}`
    };

    this.http.post('http://127.0.0.1:8000/api/reservations', requestBody, { headers })
      .subscribe({
        next: (response: any) => {
          alert(response.message || 'Płatność udana! Bilety zostały wygenerowane.');
          this.reservationService.clearReservation();
          this.router.navigate(['/']);
        },
        error: (err) => {
          console.error('Błąd składania rezerwacji:', err);
          if (err.status === 401) {
            alert('Twoja sesja wygasła. Zaloguj się ponownie.');
            this.router.navigate(['/login']);
          } else {
            alert(err.error?.message || 'Nie udało się sfinalizować zamówienia.');
          }
        }
      });
  }
}
