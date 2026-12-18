import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
import { API_URL } from '../core/api.config';

/** Strona wyników z Laravela: `{data, links, meta}`. */
export interface Paged<T> {
  data: T[];
  meta: { current_page: number; last_page: number; total: number; per_page: number };
}

export interface AdminMovie {
  id: number;
  title: string;
  description: string | null;
  genre: string;
  durationMin: number;
  rating: number;
  releaseDate: string;
  posterUrl: string;
  bannerUrl: string;
  featuredImageUrl: string | null;
  trailerUrl: string;
  isActive: boolean;
  screeningCount: number;
}

export type MovieInput = Omit<AdminMovie, 'id' | 'isActive' | 'screeningCount'> & { isActive?: boolean };

export interface AdminScreening {
  id: number;
  movie: { id: number; title: string; durationMin: number };
  hall: { id: number; name: string };
  startsAt: string;
  endsAt: string;
  status: 'scheduled' | 'cancelled';
  statusLabel: string;
  reservedSeatCount: number;
  activeOrderCount: number;
  /** false: seans ma rezerwacje albo jest odwołany, więc sali, filmu i godziny nie zmienimy. */
  canChangeSchedule: boolean;
}

export interface ScreeningInput {
  movieId: number;
  hallId: number;
  startsAt: string;
  endsAt?: string;
}

export interface ScreeningCancellation {
  screening: AdminScreening;
  ordersCancelled: number;
  refundsOrdered: number;
}

type Query = Record<string, string | number | undefined | null>;

function clean(q: Query): Record<string, string> {
  return Object.fromEntries(Object.entries(q).filter(([, v]) => v !== undefined && v !== null && v !== '').map(([k, v]) => [k, String(v)]));
}

/** Filmy (FR-ADM-03) i seanse (FR-ADM-04) w panelu administratora. */
@Injectable({ providedIn: 'root' })
export class AdminCatalogService {
  private http = inject(HttpClient);

  movies(q: Query): Promise<Paged<AdminMovie>> {
    return firstValueFrom(this.http.get<Paged<AdminMovie>>(`${API_URL}/admin/movies`, { params: clean(q) }));
  }

  async movie(id: number): Promise<AdminMovie> {
    return (await firstValueFrom(this.http.get<{ data: AdminMovie }>(`${API_URL}/admin/movies/${id}`))).data;
  }

  async createMovie(input: MovieInput): Promise<AdminMovie> {
    return (await firstValueFrom(this.http.post<{ data: AdminMovie }>(`${API_URL}/admin/movies`, input))).data;
  }

  async updateMovie(id: number, input: MovieInput): Promise<AdminMovie> {
    return (await firstValueFrom(this.http.put<{ data: AdminMovie }>(`${API_URL}/admin/movies/${id}`, input))).data;
  }

  /** Film bez seansów jest usuwany, a z seansami archiwizowany. */
  async deleteMovie(id: number): Promise<{ result: 'deleted' | 'archived'; movie: AdminMovie | null }> {
    return (await firstValueFrom(this.http.delete<{ data: { result: 'deleted' | 'archived'; movie: AdminMovie | null } }>(`${API_URL}/admin/movies/${id}`))).data;
  }

  screenings(q: Query): Promise<Paged<AdminScreening>> {
    return firstValueFrom(this.http.get<Paged<AdminScreening>>(`${API_URL}/admin/screenings`, { params: clean(q) }));
  }

  async screening(id: number): Promise<AdminScreening> {
    return (await firstValueFrom(this.http.get<{ data: AdminScreening }>(`${API_URL}/admin/screenings/${id}`))).data;
  }

  async createScreening(input: ScreeningInput): Promise<AdminScreening> {
    return (await firstValueFrom(this.http.post<{ data: AdminScreening }>(`${API_URL}/admin/screenings`, input))).data;
  }

  async updateScreening(id: number, input: Partial<ScreeningInput>): Promise<AdminScreening> {
    return (await firstValueFrom(this.http.put<{ data: AdminScreening }>(`${API_URL}/admin/screenings/${id}`, input))).data;
  }

  async cancelScreening(id: number): Promise<ScreeningCancellation> {
    return (await firstValueFrom(this.http.post<{ data: ScreeningCancellation }>(`${API_URL}/admin/screenings/${id}/cancel`, { confirm: true }))).data;
  }
}
