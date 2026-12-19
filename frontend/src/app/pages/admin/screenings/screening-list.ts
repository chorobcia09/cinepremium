import { Component, OnInit, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { AdminCatalogService, AdminMovie, AdminScreening } from '../../../services/admin-catalog.service';
import { AdminHallsService, HallSummary } from '../../../services/admin-halls.service';
import { I18nService } from '../../../core/i18n/i18n.service';
import { TPipe } from '../../../core/i18n/t.pipe';
import { apiErrorMessage } from '../../../core/api-error';
import { toCinemaLocal } from '../../../core/api.config';
import { cinemaDate, cinemaInputToIso } from '../../../core/cinema-time';
import { Pager } from '../../../components/pager/pager';

/** Seanse (FR-ADM-04): lista z filtrami daty, sali, filmu i statusu. */
@Component({
  selector: 'app-screening-list',
  imports: [DatePipe, FormsModule, RouterLink, TPipe, Pager],
  template: `
    <section class="flex flex-col gap-5" aria-labelledby="scr-title">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <h1 id="scr-title" class="text-4xl font-black">{{ 'admin.screenings.title' | t }}</h1>
        <a routerLink="new" class="btn-primary">{{ 'admin.screenings.new' | t }}</a>
      </div>

      <form class="flex flex-wrap gap-3 items-end" (submit)="$event.preventDefault(); load(1)">
        <div class="flex flex-col gap-1.5">
          <label for="f-from" class="form-label">{{ 'admin.screenings.from' | t }}</label>
          <input id="f-from" type="date" class="form-input" name="from" [(ngModel)]="from" />
        </div>
        <div class="flex flex-col gap-1.5">
          <label for="f-to" class="form-label">{{ 'admin.screenings.to' | t }}</label>
          <input id="f-to" type="date" class="form-input" name="to" [(ngModel)]="to" />
        </div>
        <div class="flex flex-col gap-1.5">
          <label for="f-hall" class="form-label">{{ 'admin.screenings.hall' | t }}</label>
          <select id="f-hall" class="form-input" name="hall" [(ngModel)]="hallId">
            <option value="">{{ 'admin.all' | t }}</option>
            @for (h of halls(); track h.id) { <option [value]="h.id">{{ h.name }}</option> }
          </select>
        </div>
        <div class="flex flex-col gap-1.5">
          <label for="f-movie" class="form-label">{{ 'admin.screenings.movie' | t }}</label>
          <select id="f-movie" class="form-input max-w-56" name="movie" [(ngModel)]="movieId">
            <option value="">{{ 'admin.all' | t }}</option>
            @for (m of movies(); track m.id) { <option [value]="m.id">{{ m.title }}</option> }
          </select>
        </div>
        <div class="flex flex-col gap-1.5">
          <label for="f-status" class="form-label">{{ 'admin.status' | t }}</label>
          <select id="f-status" class="form-input" name="status" [(ngModel)]="status">
            <option value="">{{ 'admin.all' | t }}</option>
            <option value="scheduled">{{ 'admin.screenings.scheduled' | t }}</option>
            <option value="cancelled">{{ 'admin.screenings.cancelled' | t }}</option>
          </select>
        </div>
        <button type="submit" class="btn-secondary">{{ 'admin.filter' | t }}</button>
      </form>

      @if (error()) {
        <p class="text-sm text-red-300" role="alert">{{ error() }}</p>
      } @else if (screenings() === null) {
        <p class="text-sm text-neutral-300" role="status">{{ 'admin.loading' | t }}</p>
      } @else {
        <p class="sr-only" role="status">{{ 'admin.screenings.count' | t: { n: total() } }}</p>
        <div class="overflow-x-auto">
          <table class="w-full text-sm min-w-[760px]">
            <caption class="sr-only">{{ 'admin.screenings.title' | t }}</caption>
            <thead class="text-left text-neutral-400 text-xs uppercase tracking-widest">
              <tr>
                <th scope="col" class="py-2">{{ 'admin.screenings.when' | t }}</th>
                <th scope="col" class="py-2">{{ 'admin.screenings.movie' | t }}</th>
                <th scope="col" class="py-2">{{ 'admin.screenings.hall' | t }}</th>
                <th scope="col" class="py-2 text-right">{{ 'admin.screenings.reserved' | t }}</th>
                <th scope="col" class="py-2">{{ 'admin.status' | t }}</th>
                <th scope="col" class="py-2"><span class="sr-only">{{ 'admin.actions' | t }}</span></th>
              </tr>
            </thead>
            <tbody>
              @for (s of screenings(); track s.id) {
                <tr class="border-t border-zinc-800">
                  <td class="py-3 tabular-nums">{{ local(s.startsAt) | date: 'EEE d.MM.yyyy, HH:mm' : '' : 'pl' }}–{{ local(s.endsAt) | date: 'HH:mm' }}</td>
                  <td class="py-3 font-bold">{{ s.movie.title }}</td>
                  <td class="py-3">{{ s.hall.name }}</td>
                  <td class="py-3 text-right tabular-nums">{{ s.reservedSeatCount }}</td>
                  <td class="py-3"><span class="status-badge" [attr.data-status]="s.status === 'cancelled' ? 'refund_failed' : null">{{ s.statusLabel }}</span></td>
                  <td class="py-3 text-right"><a [routerLink]="[s.id]" class="btn-secondary !min-h-10 !py-2">{{ (s.status === 'cancelled' ? 'admin.details' : 'admin.edit') | t }}<span class="sr-only">: {{ s.movie.title }}</span></a></td>
                </tr>
              } @empty {
                <tr><td colspan="6" class="py-6 text-neutral-300">{{ 'admin.screenings.none' | t }}</td></tr>
              }
            </tbody>
          </table>
        </div>
        <app-pager [page]="page()" [last]="lastPage()" (go)="load($event)" />
      }
    </section>
  `,
})
export class ScreeningList implements OnInit {
  private api = inject(AdminCatalogService);
  private hallsApi = inject(AdminHallsService);
  private i18n = inject(I18nService);

  from = cinemaDate(0);
  to = cinemaDate(7);
  hallId = '';
  movieId = '';
  status = '';

  halls = signal<HallSummary[]>([]);
  movies = signal<AdminMovie[]>([]);
  screenings = signal<AdminScreening[] | null>(null);
  page = signal(1);
  lastPage = signal(1);
  total = signal(0);
  error = signal<string | null>(null);

  async ngOnInit() {
    void this.hallsApi.list().then((h) => this.halls.set(h)).catch(() => undefined);
    void this.api.movies({ status: 'all', perPage: 100 }).then((r) => this.movies.set(r.data)).catch(() => undefined);
    await this.load(1);
  }

  local(iso: string) {
    return toCinemaLocal(iso);
  }

  async load(page: number) {
    this.error.set(null);
    try {
      const res = await this.api.screenings({
        // granice dnia w czasie kina, wysłane jako UTC („+” w adresie zamieniłby się w spację)
        from: this.from ? new Date(cinemaInputToIso(`${this.from}T00:00`)).toISOString() : null,
        to: this.to ? new Date(cinemaInputToIso(`${this.to}T23:59:59`)).toISOString() : null,
        hallId: this.hallId,
        movieId: this.movieId,
        status: this.status,
        perPage: 50,
        page,
      });
      this.screenings.set(res.data);
      this.page.set(res.meta.current_page);
      this.lastPage.set(res.meta.last_page);
      this.total.set(res.meta.total);
    } catch (err) {
      this.error.set(apiErrorMessage(err, this.i18n.t('admin.loadError')));
    }
  }
}
