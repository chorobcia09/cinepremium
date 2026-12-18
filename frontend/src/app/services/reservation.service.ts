import { Injectable, signal, effect } from '@angular/core';

export interface ReservationState {
  showId: number | null;
  movieTitle: string;
  startTime: string | null;
  hallName: string;
  selectedSeatIds: number[];
}

@Injectable({
  providedIn: 'root',
})
export class ReservationService {
  // Inicializacja stanu z sessionStorage (jeśli istnieje) lub wartościami domyślnymi
  private readonly STORAGE_KEY = 'cinema_reservation';
  
  state = signal<ReservationState>(this.loadFromStorage());

  constructor() {
    // Automatyczny zapis do sessionStorage przy każdej zmianie stanu sygnału
    effect(() => {
      sessionStorage.setItem(this.STORAGE_KEY, JSON.stringify(this.state()));
    });
  }

  updateSeats(seatIds: number[]) {
    this.state.update((current) => ({ ...current, selectedSeatIds: seatIds }));
  }

  updateShowDetails(showId: number, movieTitle: string, startTime: string | null, hallName = '') {
    this.state.update((current) => ({
      ...current,
      // zmiana seansu czyści wybór miejsc z poprzedniego seansu
      selectedSeatIds: current.showId === showId ? current.selectedSeatIds : [],
      showId,
      movieTitle,
      startTime,
      hallName,
    }));
  }

  clearReservation() {
    this.state.set({
      showId: null,
      movieTitle: 'Ładowanie filmu...',
      startTime: null,
      hallName: '',
      selectedSeatIds: [],
    });
  }

  private loadFromStorage(): ReservationState {
    const stored = sessionStorage.getItem(this.STORAGE_KEY);
    return stored
      ? { hallName: '', ...JSON.parse(stored) }
      : { showId: null, movieTitle: 'Ładowanie filmu...', startTime: null, hallName: '', selectedSeatIds: [] };
  }
}
