import { Component, OnDestroy, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { Movie, MovieService } from '../../services/movie-service';
import { MovieCard } from '../home/components/ui/movie-card/movie-card';
import { TPipe } from '../../core/i18n/t.pipe';
import { I18nService } from '../../core/i18n/i18n.service';
import { apiErrorMessage } from '../../core/api-error';

/**
 * Repertuar z wyszukiwaniem po tytule i filtrem gatunku (FR-MOV-07), dostępny bez logowania (FR-MOV-06).
 * Kryteria trzymamy w adresie (?search=&genre=), więc wynik można odświeżyć i udostępnić.
 */
@Component({
  selector: 'app-repertoire',
  imports: [FormsModule, MovieCard, TPipe],
  template: `
    <section class="min-h-screen bg-accent-foreground text-white px-4 sm:px-7 lg:px-30 py-10" aria-labelledby="rep-title">
      <h1 id="rep-title" class="text-3xl font-black mb-6">{{ 'repertoire.title' | t }}</h1>

      <form class="flex flex-col sm:flex-row gap-4 mb-8" role="search" (submit)="$event.preventDefault()">
        <div class="flex flex-col gap-1.5 flex-1">
          <label for="rep-search" class="form-label">{{ 'repertoire.searchLabel' | t }}</label>
          <input id="rep-search" type="search" class="form-input" name="search"
                 [placeholder]="'repertoire.searchPlaceholder' | t"
                 [ngModel]="search()" (ngModelChange)="onSearch($event)" />
        </div>
        <div class="flex flex-col gap-1.5 sm:w-64">
          <label for="rep-genre" class="form-label">{{ 'repertoire.genreLabel' | t }}</label>
          <select id="rep-genre" class="form-input" name="genre" [ngModel]="genre()" (ngModelChange)="onGenre($event)">
            <option value="">{{ 'repertoire.allGenres' | t }}</option>
            @for (g of genres(); track g) {
              <option [value]="g">{{ g }}</option>
            }
          </select>
        </div>
      </form>

      @if (error()) {
        <p class="text-red-400" role="alert">{{ error() }}</p>
      } @else if (movies(); as list) {
        <p class="sr-only" role="status">{{ 'repertoire.results' | t: { n: list.length } }}</p>
        @if (list.length === 0) {
          <p class="text-neutral-300">{{ 'repertoire.empty' | t }}</p>
        } @else {
          <ul class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-6 gap-4">
            @for (movie of list; track movie.id) {
              <li><app-movie-card class="block" [movieData]="movie" /></li>
            }
          </ul>
        }
      }
    </section>
  `,
})
export class Repertoire implements OnInit, OnDestroy {
  private movieService = inject(MovieService);
  private router = inject(Router);
  private route = inject(ActivatedRoute);
  private i18n = inject(I18nService);

  search = signal(this.route.snapshot.queryParamMap.get('search') ?? '');
  genre = signal(this.route.snapshot.queryParamMap.get('genre') ?? '');
  movies = signal<Movie[] | null>(null);
  genres = signal<string[]>([]);
  error = signal<string | null>(null);

  private debounce: ReturnType<typeof setTimeout> | null = null;
  private requestNo = 0;

  async ngOnInit() {
    await Promise.all([this.loadGenres(), this.load()]);
  }

  ngOnDestroy() {
    if (this.debounce) clearTimeout(this.debounce);
  }

  onSearch(value: string) {
    this.search.set(value);
    if (this.debounce) clearTimeout(this.debounce);
    this.debounce = setTimeout(() => this.apply(), 300);
  }

  onGenre(value: string) {
    this.genre.set(value);
    this.apply();
  }

  private apply() {
    void this.router.navigate([], {
      queryParams: { search: this.search() || null, genre: this.genre() || null },
      replaceUrl: true,
    });
    void this.load();
  }

  /** Lista gatunków z całego repertuaru (API nie ma osobnego słownika gatunków). */
  private async loadGenres() {
    try {
      const all = await this.movieService.searchMovies('', '');
      this.genres.set([...new Set(all.map((m) => m.genre))].sort((a, b) => a.localeCompare(b, 'pl')));
    } catch {
      // brak listy gatunków nie blokuje wyszukiwania po tytule
    }
  }

  private async load() {
    const no = ++this.requestNo;
    this.error.set(null);
    try {
      const list = await this.movieService.searchMovies(this.search(), this.genre());
      if (no === this.requestNo) this.movies.set(list);
    } catch (err) {
      if (no === this.requestNo) this.error.set(apiErrorMessage(err, this.i18n.t('repertoire.loadError')));
    }
  }
}
