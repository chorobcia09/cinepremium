import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
import { API_URL, toCinemaLocal } from '../core/api.config';

/** Seans w czasie kina (bez strefy), np. "2026-12-17T19:00:00". */
export interface MovieShow {
  id: number;
  movieId: number;
  startDate: string;
  endDate: string;
  hallName: string;
  bookable: boolean;
}

export interface Movie {
  id: number;
  title: string;
  description: string;
  rate: number;
  genre: string;
  duration: number;
  releaseDate: string;
  posterUrl: string;
  bannerUrl: string;
  heroUrl: string;
  trailerUrl: string | null;
}

export interface HomeData {
  hero: Movie | null;
  nowPlaying: Movie[];
  upcoming: Movie[];
}

interface ApiMovie {
  id: number;
  title: string;
  description: string;
  rating: number;
  genre: string;
  durationMin: number;
  releaseDate: string;
  posterUrl: string;
  bannerUrl: string;
  featuredImageUrl: string | null;
  trailerUrl: string | null;
}

interface ApiScreening {
  id: number;
  movieId: number;
  startsAt: string;
  endsAt: string;
  bookable: boolean;
  hall: { id: number; name: string } | null;
  movie?: ApiMovie;
}

export interface ScreeningInfo {
  id: number;
  movieId: number;
  movieTitle: string;
  posterUrl: string | null;
  startTime: string;
  hallName: string;
  bookable: boolean;
}

export interface ShowList {
  shows: MovieShow[];
  /** Komunikat z API dla pustej listy (FR-SHW-03). */
  message: string | null;
}

/** 404 z API: brak zasobu. Inne błędy (sieć, 5xx) rzucamy dalej, żeby ekran pokazał błąd, a nie „nie znaleziono”. */
function isNotFound(err: unknown): boolean {
  return err instanceof HttpErrorResponse && err.status === 404;
}

function mapMovie(m: ApiMovie): Movie {
  return {
    id: m.id,
    title: m.title,
    description: m.description,
    rate: m.rating,
    genre: m.genre,
    duration: m.durationMin,
    releaseDate: m.releaseDate,
    posterUrl: m.posterUrl,
    bannerUrl: m.bannerUrl,
    heroUrl: m.featuredImageUrl ?? m.bannerUrl,
    trailerUrl: m.trailerUrl,
  };
}

@Injectable({
  providedIn: 'root',
})
export class MovieService {
  private http = inject(HttpClient);

  /** GET /home: film wyróżniony (może być null), aktualnie grane i zapowiedzi. */
  async getHome(): Promise<HomeData> {
    const res = await firstValueFrom(
      this.http.get<{ data: { featured: ApiMovie | null; nowPlaying: ApiMovie[]; upcoming: ApiMovie[] } }>(`${API_URL}/home`),
    );
    return {
      hero: res.data.featured ? mapMovie(res.data.featured) : null,
      nowPlaying: res.data.nowPlaying.map(mapMovie),
      upcoming: res.data.upcoming.map(mapMovie),
    };
  }

  /** GET /movies?search=&genre= (FR-MOV-07): aktywne filmy. */
  async searchMovies(search: string, genre: string): Promise<Movie[]> {
    const params: Record<string, string> = {};
    if (search.trim()) params['search'] = search.trim();
    if (genre) params['genre'] = genre;
    const res = await firstValueFrom(this.http.get<{ data: ApiMovie[] }>(`${API_URL}/movies`, { params }));
    return res.data.map(mapMovie);
  }

  /** GET /movies/{id}. `null` = film nie istnieje (404, FR-MOV-04). */
  async getMovieById(id: string | number): Promise<Movie | null> {
    try {
      const res = await firstValueFrom(this.http.get<{ data: ApiMovie }>(`${API_URL}/movies/${id}`));
      return mapMovie(res.data);
    } catch (err) {
      if (isNotFound(err)) return null;
      throw err;
    }
  }

  /** GET /movies/{id}/screenings: nadchodzące seanse, godziny przeliczone na czas kina. */
  async getShowsByMovieId(movieId: number): Promise<ShowList> {
    const res = await firstValueFrom(
      this.http.get<{ data: ApiScreening[]; meta?: { message: string | null } }>(`${API_URL}/movies/${movieId}/screenings`),
    );
    return {
      shows: res.data.map((s) => ({
        id: s.id,
        movieId: s.movieId,
        startDate: toCinemaLocal(s.startsAt),
        endDate: toCinemaLocal(s.endsAt),
        hallName: s.hall?.name ?? '',
        bookable: s.bookable,
      })),
      message: res.meta?.message ?? null,
    };
  }

  /** GET /screenings/{id}: tytuł, godzina i sala (działa też po odświeżeniu strony). `null` = seans nie istnieje. */
  async getScreening(id: number): Promise<ScreeningInfo | null> {
    try {
      const res = await firstValueFrom(this.http.get<{ data: ApiScreening }>(`${API_URL}/screenings/${id}`));
      return {
        id: res.data.id,
        movieId: res.data.movieId,
        movieTitle: res.data.movie?.title ?? '',
        posterUrl: res.data.movie?.posterUrl ?? null,
        startTime: toCinemaLocal(res.data.startsAt),
        hallName: res.data.hall?.name ?? '',
        bookable: res.data.bookable,
      };
    } catch (err) {
      if (isNotFound(err)) return null;
      throw err;
    }
  }
}
