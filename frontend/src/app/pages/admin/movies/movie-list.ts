import { Component, OnDestroy, OnInit, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { AdminCatalogService, AdminMovie } from '../../../services/admin-catalog.service';
import { NotificationService } from '../../../core/notification.service';
import { I18nService } from '../../../core/i18n/i18n.service';
import { TPipe } from '../../../core/i18n/t.pipe';
import { apiErrorMessage } from '../../../core/api-error';
import { Pager } from '../../../components/pager/pager';

/** Filmy (FR-ADM-03): wyszukiwanie, filtr statusu, archiwizacja/usunięcie z potwierdzeniem i przywracanie. */
@Component({
  selector: 'app-movie-list',
  imports: [DatePipe, FormsModule, RouterLink, TPipe, Pager],
  template: `
    <section class="flex flex-col gap-5" aria-labelledby="movies-title">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <h1 id="movies-title" class="text-3xl font-black">{{ 'admin.movies.title' | t }}</h1>
        <a routerLink="new" class="btn-primary">{{ 'admin.movies.new' | t }}</a>
      </div>

      <form class="flex flex-wrap gap-3 items-end" role="search" (submit)="$event.preventDefault()">
        <div class="flex flex-col gap-1.5">
          <label for="mv-search" class="form-label">{{ 'admin.movies.search' | t }}</label>
          <input id="mv-search" type="search" class="form-input w-64" name="search" [ngModel]="search()" (ngModelChange)="onSearch($event)" />
        </div>
        <div class="flex flex-col gap-1.5">
          <label for="mv-status" class="form-label">{{ 'admin.status' | t }}</label>
          <select id="mv-status" class="form-input" name="status" [ngModel]="status()" (ngModelChange)="status.set($event); load(1)">
            <option value="active">{{ 'admin.movies.active' | t }}</option>
            <option value="archived">{{ 'admin.movies.archived' | t }}</option>
            <option value="all">{{ 'admin.movies.all' | t }}</option>
          </select>
        </div>
      </form>

      @if (error()) {
        <p class="text-sm text-red-300" role="alert">{{ error() }}</p>
      } @else if (movies() === null) {
        <p class="text-sm text-neutral-300" role="status">{{ 'admin.loading' | t }}</p>
      } @else {
        <div class="overflow-x-auto">
          <table class="w-full text-sm min-w-[720px]">
            <caption class="sr-only">{{ 'admin.movies.title' | t }}</caption>
            <thead class="text-left text-neutral-400 text-xs uppercase tracking-widest">
              <tr>
                <th scope="col" class="py-2">{{ 'admin.movies.fTitle' | t }}</th>
                <th scope="col" class="py-2">{{ 'admin.movies.fGenre' | t }}</th>
                <th scope="col" class="py-2">{{ 'admin.movies.fRelease' | t }}</th>
                <th scope="col" class="py-2 text-right">{{ 'admin.movies.fDuration' | t }}</th>
                <th scope="col" class="py-2 text-right">{{ 'admin.movies.screenings' | t }}</th>
                <th scope="col" class="py-2">{{ 'admin.status' | t }}</th>
                <th scope="col" class="py-2"><span class="sr-only">{{ 'admin.actions' | t }}</span></th>
              </tr>
            </thead>
            <tbody>
              @for (m of movies(); track m.id) {
                <tr class="border-t border-zinc-800 align-top">
                  <td class="py-3 font-bold">{{ m.title }}</td>
                  <td class="py-3">{{ m.genre }}</td>
                  <td class="py-3 tabular-nums">{{ m.releaseDate | date: 'd.MM.yyyy' }}</td>
                  <td class="py-3 text-right tabular-nums">{{ m.durationMin }} min</td>
                  <td class="py-3 text-right tabular-nums">{{ m.screeningCount }}</td>
                  <td class="py-3"><span class="status-badge" [attr.data-status]="m.isActive ? 'paid' : null">{{ (m.isActive ? 'admin.movies.activeOne' : 'admin.movies.archivedOne') | t }}</span></td>
                  <td class="py-3">
                    @if (confirmId() === m.id) {
                      <div class="flex flex-col gap-2 items-end" role="group" [attr.aria-label]="m.title">
                        <p class="text-xs text-neutral-200 max-w-xs text-right">{{ (m.screeningCount > 0 ? 'admin.movies.archiveQ' : 'admin.movies.deleteQ') | t }}</p>
                        <div class="flex gap-2">
                          <button type="button" class="btn-primary !min-h-10 !py-2" (click)="remove(m)" [disabled]="busy()">{{ (m.screeningCount > 0 ? 'admin.movies.archive' : 'admin.movies.delete') | t }}</button>
                          <button type="button" class="btn-secondary !min-h-10 !py-2" (click)="confirmId.set(null)">{{ 'admin.cancel' | t }}</button>
                        </div>
                      </div>
                    } @else {
                      <div class="flex gap-2 justify-end flex-wrap">
                        <a [routerLink]="[m.id]" class="btn-secondary !min-h-10 !py-2">{{ 'admin.edit' | t }}<span class="sr-only">: {{ m.title }}</span></a>
                        @if (m.isActive) {
                          <button type="button" class="btn-secondary !min-h-10 !py-2" (click)="confirmId.set(m.id)">{{ (m.screeningCount > 0 ? 'admin.movies.archive' : 'admin.movies.delete') | t }}<span class="sr-only">: {{ m.title }}</span></button>
                        } @else {
                          <button type="button" class="btn-secondary !min-h-10 !py-2" (click)="restore(m)" [disabled]="busy()">{{ 'admin.movies.restore' | t }}<span class="sr-only">: {{ m.title }}</span></button>
                        }
                      </div>
                    }
                  </td>
                </tr>
              } @empty {
                <tr><td colspan="7" class="py-6 text-neutral-300">{{ 'admin.movies.none' | t }}</td></tr>
              }
            </tbody>
          </table>
        </div>
        <app-pager [page]="page()" [last]="lastPage()" (go)="load($event)" />
      }
    </section>
  `,
})
export class MovieList implements OnInit, OnDestroy {
  private api = inject(AdminCatalogService);
  private notify = inject(NotificationService);
  private i18n = inject(I18nService);

  search = signal('');
  status = signal<'active' | 'archived' | 'all'>('active');
  movies = signal<AdminMovie[] | null>(null);
  page = signal(1);
  lastPage = signal(1);
  error = signal<string | null>(null);
  confirmId = signal<number | null>(null);
  busy = signal(false);
  private debounce: ReturnType<typeof setTimeout> | null = null;
  private requestNo = 0;

  ngOnInit() {
    void this.load(1);
  }

  ngOnDestroy() {
    if (this.debounce) clearTimeout(this.debounce);
  }

  onSearch(v: string) {
    this.search.set(v);
    if (this.debounce) clearTimeout(this.debounce);
    this.debounce = setTimeout(() => void this.load(1), 300);
  }

  async load(page: number) {
    const no = ++this.requestNo;
    this.error.set(null);
    try {
      const res = await this.api.movies({ search: this.search().trim(), status: this.status(), perPage: 25, page });
      if (no !== this.requestNo) return;
      this.movies.set(res.data);
      this.page.set(res.meta.current_page);
      this.lastPage.set(res.meta.last_page);
    } catch (err) {
      if (no === this.requestNo) this.error.set(apiErrorMessage(err, this.i18n.t('admin.loadError')));
    }
  }

  async remove(m: AdminMovie) {
    this.busy.set(true);
    try {
      const res = await this.api.deleteMovie(m.id);
      this.notify.success(this.i18n.t(res.result === 'deleted' ? 'admin.movies.deleted' : 'admin.movies.archivedMsg', { title: m.title }));
      this.confirmId.set(null);
      await this.load(this.page());
    } catch (err) {
      this.notify.error(apiErrorMessage(err, this.i18n.t('admin.saveError')));
    } finally {
      this.busy.set(false);
    }
  }

  /** PUT z pełnymi danymi i isActive: true przywraca film z archiwum. */
  async restore(m: AdminMovie) {
    this.busy.set(true);
    try {
      const { id, isActive, screeningCount, ...fields } = m;
      void id; void isActive; void screeningCount;
      await this.api.updateMovie(m.id, { ...fields, isActive: true });
      this.notify.success(this.i18n.t('admin.movies.restored', { title: m.title }));
      await this.load(this.page());
    } catch (err) {
      this.notify.error(apiErrorMessage(err, this.i18n.t('admin.saveError')));
    } finally {
      this.busy.set(false);
    }
  }
}
