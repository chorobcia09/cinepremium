import { Routes } from '@angular/router';
import { authGuard, guestGuard, roleGuard } from './guards/auth.guard';

/**
 * Trasy ładowane leniwie, w trzech obszarach:
 * - klient i gość (repertuar, zakup, bilety),
 * - obsługa wejścia: /entry (rola entry_staff),
 * - administrator: /admin (rola admin).
 */
export const routes: Routes = [
  { path: '', loadComponent: () => import('./pages/home/home').then((m) => m.Home) },
  { path: 'login', canActivate: [guestGuard], loadComponent: () => import('./pages/login/login').then((m) => m.Login) },
  { path: 'movie/:id', loadComponent: () => import('./pages/movie-details/movie-details').then((m) => m.MovieDetails) },
  {
    path: 'show/:id', // plan sali seansu (screeningId), podgląd dla gości (FR-SEAT-06)
    loadComponent: () => import('./pages/seat-picker/seat-picker.component').then((m) => m.SeatPicker),
  },
  {
    path: 'checkout',
    canActivate: [roleGuard('client')],
    loadComponent: () => import('./pages/checkout/checkout.component').then((m) => m.CheckoutComponent),
  },
  {
    path: 'my-tickets',
    canActivate: [roleGuard('client')],
    loadComponent: () => import('./pages/tickets/active-tickets.component').then((m) => m.ActiveTicketsComponent),
  },
  {
    // strona powrotu z bramki płatności (FR-PAY-07): {FRONTEND_URL}/orders/{id}/payment-result
    path: 'orders/:id/payment-result',
    canActivate: [authGuard],
    loadComponent: () => import('./pages/payment-result/payment-result.component').then((m) => m.PaymentResultComponent),
  },
  {
    path: 'entry',
    canActivate: [roleGuard('entry_staff')],
    loadChildren: () => import('./pages/entry/entry.routes').then((m) => m.ENTRY_ROUTES),
  },
  {
    path: 'admin',
    canActivate: [roleGuard('admin')],
    loadChildren: () => import('./pages/admin/admin.routes').then((m) => m.ADMIN_ROUTES),
  },
  { path: '**', loadComponent: () => import('./pages/not-found/not-found').then((m) => m.NotFound) },
];
