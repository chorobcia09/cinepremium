import { Routes } from '@angular/router';

export const ADMIN_ROUTES: Routes = [
  {
    path: '',
    loadComponent: () => import('./admin-shell').then((m) => m.AdminShell),
    children: [
      { path: '', pathMatch: 'full', redirectTo: 'halls' },
      { path: 'halls', loadComponent: () => import('./halls/hall-list').then((m) => m.HallList) },
      { path: 'halls/new', loadComponent: () => import('./halls/hall-editor').then((m) => m.HallEditor) },
      { path: 'halls/:id', loadComponent: () => import('./halls/hall-editor').then((m) => m.HallEditor) },
      { path: 'movies', loadComponent: () => import('./movies/movie-list').then((m) => m.MovieList) },
      { path: 'movies/new', loadComponent: () => import('./movies/movie-form').then((m) => m.MovieForm) },
      { path: 'movies/:id', loadComponent: () => import('./movies/movie-form').then((m) => m.MovieForm) },
      { path: 'screenings', loadComponent: () => import('./screenings/screening-list').then((m) => m.ScreeningList) },
      { path: 'screenings/new', loadComponent: () => import('./screenings/screening-form').then((m) => m.ScreeningForm) },
      { path: 'screenings/:id', loadComponent: () => import('./screenings/screening-form').then((m) => m.ScreeningForm) },
      { path: 'orders', loadComponent: () => import('./orders/order-registry').then((m) => m.OrderRegistry) },
      { path: 'deliveries', loadComponent: () => import('./deliveries/deliveries').then((m) => m.Deliveries) },
      { path: 'staff', loadComponent: () => import('./staff/staff').then((m) => m.Staff) },
      { path: 'pricing', loadComponent: () => import('./pricing/pricing').then((m) => m.Pricing) },
    ],
  },
];
