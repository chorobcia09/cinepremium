import { Routes } from '@angular/router';

export const ENTRY_ROUTES: Routes = [
  { path: '', loadComponent: () => import('./entry-home').then((m) => m.EntryHome) },
];
