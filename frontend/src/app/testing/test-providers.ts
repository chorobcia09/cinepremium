import { registerLocaleData } from '@angular/common';
import localePl from '@angular/common/locales/pl';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';
import { apiInterceptor } from '../core/api.interceptor';

// jak w app.config.ts: daty i kwoty w szablonach formatujemy po polsku
registerLocaleData(localePl);

/** Wspólne providery testów: router bez tras i HttpClient z interceptorem na atrapie backendu. */
export const testProviders = [
  provideRouter([]),
  provideHttpClient(withInterceptors([apiInterceptor])),
  provideHttpClientTesting(),
];

/** Film w kształcie używanym przez komponenty strony głównej (MovieService). */
export const sampleMovie = {
  id: 1,
  title: 'Echo nad Wisłą',
  description: 'Opis',
  rate: 8.1,
  genre: 'Dramat',
  duration: 128,
  releaseDate: '2026-12-15',
  posterUrl: 'https://example.com/p.jpg',
  bannerUrl: 'https://example.com/b.jpg',
  heroUrl: 'https://example.com/h.jpg',
  trailerUrl: null,
};
