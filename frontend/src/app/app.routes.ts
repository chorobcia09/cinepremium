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
  {
    path: 'register',
    canActivate: [guestGuard],
    loadComponent: () => import('./pages/register/register').then((m) => m.Register),
  },
  {
    path: 'forgot-password',
    loadComponent: () => import('./pages/forgot-password/forgot-password').then((m) => m.ForgotPassword),
  },
  // linki z e-maili (docs/api/frontend-contract.md): /reset-password?token=…, /verify-email?token=…
  {
    path: 'reset-password',
    loadComponent: () => import('./pages/reset-password/reset-password').then((m) => m.ResetPassword),
  },
  {
    path: 'verify-email',
    loadComponent: () => import('./pages/verify-email/verify-email').then((m) => m.VerifyEmail),
  },
  {
    path: 'account',
    canActivate: [roleGuard('client')],
    loadComponent: () => import('./pages/account/account').then((m) => m.Account),
  },
  { path: 'terms', data: { kind: 'terms' }, loadComponent: () => import('./pages/legal/legal-page').then((m) => m.LegalPage) },
  { path: 'privacy', data: { kind: 'privacy' }, loadComponent: () => import('./pages/legal/legal-page').then((m) => m.LegalPage) },
  { path: 'movies', loadComponent: () => import('./pages/repertoire/repertoire').then((m) => m.Repertoire) },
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
    path: 'orders',
    canActivate: [roleGuard('client')],
    loadComponent: () => import('./pages/orders/orders').then((m) => m.Orders),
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
