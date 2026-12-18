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
      { path: 'pricing', loadComponent: () => import('./pricing/pricing').then((m) => m.Pricing) },
    ],
  },
];
