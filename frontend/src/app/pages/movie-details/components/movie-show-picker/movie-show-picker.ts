import { Component, computed, effect, inject, input, signal, untracked } from '@angular/core';
import { RouterLink } from '@angular/router';
import { MovieService, MovieShow } from '../../../../services/movie-service';
import { TPipe } from '../../../../core/i18n/t.pipe';
import { I18nService } from '../../../../core/i18n/i18n.service';

interface DayOption {
  rawDate: string;
  dayLabel: string;
  dayNum: string;
  monthLabel: string;
  fullLabel: string;
}

const DAYS = ['ND', 'PN', 'WT', 'ŚR', 'CZ', 'PT', 'SO'];
const MONTHS = ['STY', 'LUT', 'MAR', 'KWI', 'MAJ', 'CZE', 'LIP', 'SIE', 'WRZ', 'PAŹ', 'LIS', 'GRU'];

/**
 * Nadchodzące seanse filmu pogrupowane po dniach (FR-SHW-02, 04), z nazwą sali przy godzinie (FR-SHW-01).
 * Godzina prowadzi od razu do planu sali, który mogą oglądać też goście (FR-SEAT-06).
 */
@Component({
  selector: 'app-movie-show-picker',
  imports: [RouterLink, TPipe],
  templateUrl: './movie-show-picker.html',
})
export class MovieShowPicker {
  private movieService = inject(MovieService);
  private i18n = inject(I18nService);

  movieId = input.required<number>();

  allShows = signal<MovieShow[]>([]);
  emptyMessage = signal<string | null>(null);
  loaded = signal(false);
  selectedDate = signal<string | null>(null);

  constructor() {
    // untracked: zapytanie HTTP czyta sygnały (token, licznik ładowania) i bez tego efekt odpalałby się w kółko
    effect(() => {
      const value = this.movieId();
      untracked(() => void this.load(value));
    });
  }

  private async load(movieId: number) {
    this.loaded.set(false);
    try {
      const list = await this.movieService.getShowsByMovieId(movieId);
      this.allShows.set(list.shows);
      this.emptyMessage.set(list.message);
      this.selectedDate.set(this.days()[0]?.rawDate ?? null);
    } catch {
      this.allShows.set([]);
    } finally {
      this.loaded.set(true);
    }
  }

  days = computed<DayOption[]>(() => {
    const today = this.cinemaToday();
    const unique = [...new Set(this.allShows().map((s) => s.startDate.substring(0, 10)))].sort();
    return unique.map((rawDate) => {
      const [y, m, d] = rawDate.split('-').map(Number);
      const date = new Date(y, m - 1, d);
      const fullLabel = date.toLocaleDateString('pl-PL', { weekday: 'long', day: 'numeric', month: 'long' });
      return {
        rawDate,
        dayLabel: rawDate === today ? this.i18n.t('shows.today').toUpperCase() : DAYS[date.getDay()],
        dayNum: String(d),
        monthLabel: MONTHS[m - 1],
        fullLabel,
      };
    });
  });

  showsForSelectedDate = computed(() => {
    const day = this.selectedDate();
    return this.allShows()
      .filter((s) => day && s.startDate.startsWith(day))
      .map((s) => ({ id: s.id, time: s.startDate.substring(11, 16), hallName: s.hallName, bookable: s.bookable }))
      .sort((a, b) => a.time.localeCompare(b.time));
  });

  selectDate(date: string) {
    this.selectedDate.set(date);
  }

  /** Dzisiejsza data w strefie kina (Europe/Warsaw), w formacie RRRR-MM-DD. */
  private cinemaToday(): string {
    return new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Warsaw' }).format(new Date());
  }
}
