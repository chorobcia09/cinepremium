import { Component, OnInit, signal, computed, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { DecimalPipe, NgClass, DatePipe } from '@angular/common';
import { Router, ActivatedRoute, RouterLink } from '@angular/router'; // <-- Dodaj RouterLink tutaj
import { ReservationService } from '../../services/reservation.service';
import { AuthService } from '../../services/auth-service';


interface ApiSeat {
  id: number;
  row: number;
  spot: number;
  type: 'STANDARD' | 'PREMIUM' | 'VIP';
  is_available: boolean;
}

interface RoomRow {
  letter: string;
  seats: {
    id: number;
    number: number;
    isTaken: boolean;
    type: 'STANDARD' | 'PREMIUM' | 'VIP';
    rowNum: number;
  }[];
}

@Component({
  selector: 'app-seat-picker',
  standalone: true,
  imports: [DecimalPipe, NgClass, DatePipe, RouterLink],
  templateUrl: './seat-picker.component.html',
})
export class SeatPicker implements OnInit {
  private http = inject(HttpClient);
  private router = inject(Router);
  private route = inject(ActivatedRoute);
  private reservationService = inject(ReservationService);
  public authService = inject(AuthService);

  private readonly PRICE_LIST: Record<string, number> = {
    STANDARD: 25.00,
    PREMIUM: 35.00,
    VIP: 50.00
  };

  movieTitle = computed(() => this.reservationService.state().movieTitle);
  startTime = computed(() => this.reservationService.state().startTime);
  selectedSeats = computed(() => this.reservationService.state().selectedSeatIds);

  private rawSeats = signal<ApiSeat[]>([]);
  showId: number | null = null;

  // Odbiór stanu z Routera musi nastąpić w konstruktorze!
  constructor() {
    const navigation = this.router.getCurrentNavigation();
    const state = navigation?.extras.state as { movieTitle: string; startTime: string } | undefined;

    if (state) {
      this.reservationService.updateShowDetails(0, state.movieTitle, state.startTime);
    }
  }

  ngOnInit() {
    const idParam = this.route.snapshot.paramMap.get('id');
    if (idParam) {
      this.showId = +idParam;
    }

    // Zabezpieczenie na wypadek odświeżenia strony (F5)
    if (!this.movieTitle() || this.movieTitle() === 'Film') {
      this.reservationService.updateShowDetails(
        this.showId || 0,
        'Ładowanie danych seansu...',
        ''
      );
    }

    this.fetchSeats();
  }

  fetchSeats() {
    if (!this.showId) return;

    this.http.get<{ show_id: number; seats: ApiSeat[] }>(`http://127.0.0.1:8000/api/shows/${this.showId}/seats`)
      .subscribe({
        next: (data) => {
          this.rawSeats.set(data.seats);
          // Aktualizujemy dane w serwisie, zachowując pobrany z routera tytuł i godzinę
          this.reservationService.updateShowDetails(
            data.show_id,
            this.movieTitle() && this.movieTitle() !== 'Ładowanie danych seansu...' ? this.movieTitle() : 'Film',
            this.startTime() || ''
          );
        },
        error: (err) => {
          console.error('Błąd pobierania danych z API:', err);
        }
      });
  }

  private getRowLetter(rowNum: number): string {
    return String.fromCharCode(64 + rowNum);
  }

  roomRows = computed<RoomRow[]>(() => {
    const seats = this.rawSeats();
    if (seats.length === 0) return [];

    const rowsMap: Record<number, RoomRow['seats']> = {};

    seats.forEach(s => {
      if (!rowsMap[s.row]) rowsMap[s.row] = [];
      rowsMap[s.row].push({
        id: s.id,
        number: s.spot,
        isTaken: !s.is_available,
        type: s.type,
        rowNum: s.row
      });
    });

    Object.keys(rowsMap).forEach(rowKey => {
      rowsMap[Number(rowKey)].sort((a, b) => a.number - b.number);
    });

    return Object.keys(rowsMap)
      .map(Number)
      .sort((a, b) => b - a)
      .map(rowNum => ({
        letter: this.getRowLetter(rowNum),
        seats: rowsMap[rowNum]
      }));
  });

  selectedSeatsDetails = computed(() => {
    const seats = this.rawSeats();
    const selectedIds = this.selectedSeats();

    return seats
      .filter(s => selectedIds.includes(s.id))
      .map(s => ({
        id: s.id,
        row: this.getRowLetter(s.row),
        number: s.spot,
        type: s.type
      }));
  });

  totalPrice = computed(() => {
    const seats = this.rawSeats();
    const selectedIds = this.selectedSeats();

    return seats
      .filter(s => selectedIds.includes(s.id))
      .reduce((sum, seat) => sum + (this.PRICE_LIST[seat.type] || 0), 0);
  });

  isSelected(seatId: number): boolean {
    return this.selectedSeats().includes(seatId);
  }

  toggleSeat(seat: { id: number; isTaken: boolean }) {
    if (seat.isTaken) return;

    const currentIds = this.selectedSeats();
    const newIds = currentIds.includes(seat.id)
      ? currentIds.filter(id => id !== seat.id)
      : [...currentIds, seat.id];

    this.reservationService.updateSeats(newIds);
  }

  goToCheckout() {
    if (this.selectedSeats().length > 0 && this.showId) {
      this.router.navigate(['/checkout'], {
        state: {
          movieTitle: this.movieTitle(),
          startTime: this.startTime(),
          seats: this.selectedSeatsDetails(),
          totalPrice: this.totalPrice(),
          showId: this.showId
        }
      });
    }
  }
}
