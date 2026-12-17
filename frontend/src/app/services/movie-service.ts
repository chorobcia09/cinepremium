import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';

export interface MovieShow {
  id: number;
  movieId: number;
  startDate: string;
  endDate: string;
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

@Injectable({
  providedIn: 'root',
})
export class MovieService {
  private http = inject(HttpClient);
  private baseUrl = 'http://localhost:8000';

  async getHero(): Promise<Movie> {
    return firstValueFrom(this.http.get<Movie>(`${this.baseUrl}/api/movies/hero`));
  }

  async getNowPlaying(): Promise<Movie[]> {
    return firstValueFrom(this.http.get<Movie[]>(`${this.baseUrl}/api/movies/now-playing`));
  }

  async getUpcoming(): Promise<Movie[]> {
    return firstValueFrom(this.http.get<Movie[]>(`${this.baseUrl}/api/movies/upcoming`));
  }

  async getMovieById(id: string): Promise<Movie | undefined> {
    try {
      return await firstValueFrom(this.http.get<Movie>(`${this.baseUrl}/api/movies/${id}`));
    } catch (error) {
      console.error(`Nie udało się pobrać filmu o ID: ${id}`, error);
      return undefined;
    }
  }

  async getShowsByMovieId(movieId: number): Promise<MovieShow[]> {
    try {
      return await firstValueFrom(
        this.http.get<MovieShow[]>(`${this.baseUrl}/api/movies/${movieId}/shows`),
      );
    } catch (error) {
      console.error(`Nie udało się pobrać seansów dla filmu o ID: ${movieId}`, error);
      return [];
    }
  }
}
