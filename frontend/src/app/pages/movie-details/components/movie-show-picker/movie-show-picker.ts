import { Component, computed, inject, input, OnInit, signal } from '@angular/core';
import { HlmCardImports } from '@spartan-ng/helm/card';
import { MovieService, MovieShow } from '../../../../services/movie-service';
import { Router, RouterLink } from '@angular/router';
import { AuthService } from '../../../../services/auth-service';
import { HlmButtonImports } from '@spartan-ng/helm/button';

@Component({
  selector: 'app-movie-show-picker',
  standalone: true,
  imports: [HlmCardImports, RouterLink, HlmButtonImports],
  templateUrl: './movie-show-picker.html',
  styleUrl: './movie-show-picker.css',
})
export class MovieShowPicker implements OnInit {
  private movieService = inject(MovieService);
  private router = inject(Router);

  movieId = input.required<any>();
  movieTitle = input<string>('Film'); // <-- Pobieramy tytuł z komponentu wyżej

  public authService = inject(AuthService);

  allShows = signal<MovieShow[]>([]);
  selectedDate = signal<string | null>(null);
  selectedShowId = signal<number | null>(null);

  async ngOnInit() {
    const data = await this.movieService.getShowsByMovieId(this.movieId());
    this.allShows.set(data);

    const dates = this.availableDates();
    if (dates.length > 0) {
      this.selectDate(dates[0].rawDate);
    }
  }

  availableDates = computed(() => {
    const datesMap = new Map<string, string>();

    this.allShows().forEach((show) => {
      if (show.startDate) {
        const datePart = show.startDate.substring(0, 10);
        datesMap.set(datePart, show.startDate);
      }
    });

    const sortedEntries = Array.from(datesMap.entries()).sort((a, b) => a[0].localeCompare(b[0]));
    const limitedEntries = sortedEntries.slice(0, 5);

    const now = new Date();
    const todayStr = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;

    return limitedEntries.map(([rawDate, fullString]) => {
      const dateObj = new Date(fullString);
      const days = ['ND', 'PN', 'WT', 'ŚR', 'CZ', 'PT', 'SO'];
      const months = ['STY', 'LUT', 'MAR', 'KWI', 'MAJ', 'CZE', 'LIP', 'SIE', 'WRE', 'PAŹ', 'LIS', 'GRU'];

      const isToday = rawDate === todayStr;

      return {
        rawDate,
        dayLabel: isToday ? 'DZIŚ' : days[dateObj.getDay()],
        dayNum: dateObj.getDate().toString(),
        monthLabel: months[dateObj.getMonth()],
      };
    });
  });

  showsForSelectedDate = computed(() => {
    const currentDate = this.selectedDate();
    if (!currentDate) return [];

    const formattedShows = this.allShows()
      .filter((show) => show.startDate && show.startDate.startsWith(currentDate))
      .map((show) => {
        const timePart = show.startDate.substring(11, 16);
        return {
          id: show.id,
          time: timePart,
        };
      });

    formattedShows.sort((a, b) => a.time.localeCompare(b.time));
    return formattedShows.slice(0, 5);
  });

  selectDate(date: string) {
    this.selectedDate.set(date);
    this.selectedShowId.set(null);
  }

  selectShow(showId: number) {
    this.selectedShowId.set(showId);
  }

  confirmReservation() {
    const showId = this.selectedShowId();
    if (!showId) return;

    const originalShow = this.allShows().find(s => s.id === showId);

    // 👇 DODAJ TEGO CONSOLE LOGA 👇
    console.log('WYSYŁAM STAN:', { title: this.movieTitle(), time: originalShow?.startDate });

    if (showId) {
      this.router.navigate(['/show', showId], {
        state: {
          movieTitle: this.movieTitle(),
          startTime: originalShow ? originalShow.startDate : ''
        }
      });
    }
  }
}
