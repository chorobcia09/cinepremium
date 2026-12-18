import { Component } from '@angular/core';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { TPipe } from '../../core/i18n/t.pipe';

/** Układ panelu administratora: menu sekcji i treść. Sekcje dochodzą w częściach etapu 6. */
export const ADMIN_SECTIONS = [
  { path: 'kpi', key: 'admin.nav.kpi' },
  { path: 'reports', key: 'admin.nav.reports' },
  { path: 'halls', key: 'admin.nav.halls' },
  { path: 'pricing', key: 'admin.nav.pricing' },
  { path: 'movies', key: 'admin.nav.movies' },
  { path: 'screenings', key: 'admin.nav.screenings' },
  { path: 'orders', key: 'admin.nav.orders' },
  { path: 'deliveries', key: 'admin.nav.deliveries' },
  { path: 'staff', key: 'admin.nav.staff' },
];

@Component({
  selector: 'app-admin-shell',
  imports: [RouterLink, RouterLinkActive, RouterOutlet, TPipe],
  template: `
    <div class="min-h-[80vh] bg-accent-foreground text-white px-4 sm:px-7 lg:px-12 py-6 flex flex-col gap-6">
      <nav [attr.aria-label]="'admin.nav.label' | t" class="flex flex-wrap gap-2 border-b border-zinc-800 pb-3">
        @for (s of sections; track s.path) {
          <a [routerLink]="s.path" routerLinkActive="!border-red-500/60 !text-white bg-red-500/10" ariaCurrentWhenActive="page" class="nav-link">
            {{ s.key | t }}
          </a>
        }
      </nav>
      <router-outlet />
    </div>
  `,
})
export class AdminShell {
  sections = ADMIN_SECTIONS;
}
