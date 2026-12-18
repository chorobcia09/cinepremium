import { Component, computed, effect, inject, input, signal, untracked } from '@angular/core';
import { DatePipe } from '@angular/common';
import { RouterLink } from '@angular/router';
import { Movie, MovieService } from '../../services/movie-service';
import { LucideClock, LucideStar } from '@lucide/angular';
import { MovieShowPicker } from './components/movie-show-picker/movie-show-picker';
import { HlmSpinner } from '@spartan-ng/helm/spinner';
import { TPipe } from '../../core/i18n/t.pipe';
import { I18nService } from '../../core/i18n/i18n.service';
import { apiErrorMessage } from '../../core/api-error';
import { formatRating } from '../../core/rating';

/** Karta filmu (FR-MOV-04, 05) z listą nadchodzących seansów (FR-SHW-02…04). Dostępna bez logowania. */
@Component({
  selector: 'app-movie-details',
  imports: [LucideStar, LucideClock, MovieShowPicker, HlmSpinner, TPipe, RouterLink, DatePipe],
  templateUrl: './movie-details.html',
  styleUrl: './movie-details.css',
})
export class MovieDetails {
  readonly rating = formatRating;
  private movieService = inject(MovieService);
  private i18n = inject(I18nService);

  id = input.required<string>();

  movieData = signal<Movie | undefined>(undefined);
  state = signal<'loading' | 'ready' | 'not-found' | 'error'>('loading');
  errorMessage = signal('');

  movieDuration = computed(() => {
    const total = this.movieData()?.duration ?? 0;
    return this.i18n.t('movie.durationValue', { h: Math.floor(total / 60), m: total % 60 });
  });

  constructor() {
    // przejście między filmami (ten sam komponent, inne :id) ładuje nowy film
    // untracked: zapytanie HTTP czyta sygnały (token, licznik ładowania) i bez tego efekt odpalałby się w kółko
    effect(() => {
      const value = this.id();
      untracked(() => void this.load(value));
    });
  }

  private async load(id: string) {
    this.state.set('loading');
    try {
      const movie = await this.movieService.getMovieById(id);
      if (movie) {
        this.movieData.set(movie);
        this.state.set('ready');
      } else {
        this.state.set('not-found');
      }
    } catch (err) {
      this.errorMessage.set(apiErrorMessage(err, this.i18n.t('movie.loadError')));
      this.state.set('error');
    }
  }
}
