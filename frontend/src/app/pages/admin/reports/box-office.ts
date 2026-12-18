import { Component, OnInit, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { AdminAnalyticsService, BoxOfficeReport } from '../../../services/admin-analytics.service';
import { NotificationService } from '../../../core/notification.service';
import { I18nService } from '../../../core/i18n/i18n.service';
import { TPipe } from '../../../core/i18n/t.pipe';
import { apiErrorMessage, apiFieldErrors, httpStatus } from '../../../core/api-error';
import { cinemaDate } from '../../../core/cinema-time';
import { parseAmount } from '../kpi/kpi-format';

/** Raporty kasowe: dzienna sprzedaż w kasie (bilety i przychód), jeden raport na dzień, z możliwością poprawy. */
@Component({
  selector: 'app-box-office',
  imports: [DatePipe, FormsModule, TPipe],
  template: `
    <section class="flex flex-col gap-6" aria-labelledby="bo-title">
      <h1 id="bo-title" class="text-3xl font-black">{{ 'admin.reports.title' | t }}</h1>
      <p class="text-sm text-neutral-300 max-w-3xl">{{ 'admin.reports.intro' | t }}</p>

      <form (ngSubmit)="save()" novalidate aria-labelledby="bo-form-title"
            class="max-w-2xl grid grid-cols-1 sm:grid-cols-3 gap-4 rounded-2xl border border-zinc-800 bg-zinc-900/60 p-5">
        <h2 id="bo-form-title" class="sm:col-span-3 text-xl font-bold">
          {{ (existing() ? 'admin.reports.editTitle' : 'admin.reports.newTitle') | t }}
        </h2>
        <div class="flex flex-col gap-1.5">
          <label for="bo-date" class="form-label">{{ 'admin.reports.date' | t }}</label>
          <input id="bo-date" type="date" class="form-input" name="date" [max]="today" [ngModel]="date()" (ngModelChange)="pick($event)"
                 [attr.aria-invalid]="!!errors()['date']" aria-describedby="bo-date-err" />
          <p id="bo-date-err" class="form-error">{{ errors()['date'] }}</p>
        </div>
        <div class="flex flex-col gap-1.5">
          <label for="bo-tickets" class="form-label">{{ 'admin.reports.tickets' | t }}</label>
          <input id="bo-tickets" type="number" min="0" step="1" inputmode="numeric" class="form-input" name="tickets" [(ngModel)]="tickets"
                 [attr.aria-invalid]="!!errors()['ticketCount']" aria-describedby="bo-tickets-err" />
          <p id="bo-tickets-err" class="form-error">{{ errors()['ticketCount'] }}</p>
        </div>
        <div class="flex flex-col gap-1.5">
          <label for="bo-revenue" class="form-label">{{ 'admin.reports.revenue' | t }}</label>
          <input id="bo-revenue" type="text" inputmode="decimal" class="form-input" name="revenue" [(ngModel)]="revenue"
                 [attr.aria-invalid]="!!errors()['revenuePln']" aria-describedby="bo-revenue-err" />
          <p id="bo-revenue-err" class="form-error">{{ errors()['revenuePln'] }}</p>
        </div>
        @if (existing()) {
          <p class="sm:col-span-3 text-xs text-amber-200">{{ 'admin.reports.existsHint' | t }}</p>
        }
        @if (formError()) {
          <p class="sm:col-span-3 text-sm text-red-300 bg-red-950/30 border border-red-900 rounded-lg p-3" role="alert">{{ formError() }}</p>
        }
        <div class="sm:col-span-3">
          <button type="submit" class="btn-primary" [disabled]="saving()">{{ (saving() ? 'admin.saving' : 'admin.save') | t }}</button>
        </div>
      </form>

      <section class="flex flex-col gap-3" aria-labelledby="bo-list-title">
        <h2 id="bo-list-title" class="text-xl font-bold">{{ 'admin.reports.listTitle' | t }}</h2>
        @if (loadError()) {
          <p class="text-sm text-red-300" role="alert">{{ loadError() }}</p>
        } @else if (reports() === null) {
          <p class="text-sm text-neutral-300" role="status">{{ 'admin.loading' | t }}</p>
        } @else {
          <div class="overflow-x-auto max-w-2xl">
            <table class="w-full text-sm">
              <caption class="sr-only">{{ 'admin.reports.listTitle' | t }}</caption>
              <thead class="text-left text-neutral-400 text-xs uppercase tracking-widest">
                <tr>
                  <th scope="col" class="py-2">{{ 'admin.reports.date' | t }}</th>
                  <th scope="col" class="py-2 pr-4 text-right">{{ 'admin.reports.tickets' | t }}</th>
                  <th scope="col" class="py-2 pr-4 text-right">{{ 'admin.reports.revenue' | t }}</th>
                  <th scope="col" class="py-2"><span class="sr-only">{{ 'admin.actions' | t }}</span></th>
                </tr>
              </thead>
              <tbody>
                @for (r of reports(); track r.date) {
                  <tr class="border-t border-zinc-800">
                    <td class="py-3 tabular-nums">{{ r.date | date: 'EEE d.MM.yyyy' : '' : 'pl' }}</td>
                    <td class="py-3 pr-4 text-right tabular-nums">{{ r.ticketCount }}</td>
                    <td class="py-3 pr-4 text-right tabular-nums whitespace-nowrap">{{ r.revenuePln.replace('.', ',') }} zł</td>
                    <td class="py-3 text-right">
                      <button type="button" class="btn-secondary !min-h-10 !py-2" (click)="pick(r.date)">{{ 'admin.edit' | t }}<span class="sr-only">: {{ r.date }}</span></button>
                    </td>
                  </tr>
                } @empty {
                  <tr><td colspan="4" class="py-6 text-neutral-300">{{ 'admin.reports.none' | t }}</td></tr>
                }
              </tbody>
            </table>
          </div>
        }
      </section>
    </section>
  `,
})
export class BoxOffice implements OnInit {
  private api = inject(AdminAnalyticsService);
  private notify = inject(NotificationService);
  private i18n = inject(I18nService);

  readonly today = cinemaDate(0);
  date = signal(cinemaDate(-1));
  tickets: number | null = null;
  revenue = '';
  reports = signal<BoxOfficeReport[] | null>(null);
  existing = signal<BoxOfficeReport | null>(null);
  errors = signal<Record<string, string>>({});
  formError = signal<string | null>(null);
  loadError = signal<string | null>(null);
  saving = signal(false);

  async ngOnInit() {
    await this.load();
    this.pick(this.date());
  }

  /** Lista z ostatnich 90 dni. */
  async load() {
    this.loadError.set(null);
    try {
      this.reports.set(await this.api.reports(cinemaDate(-89), this.today));
    } catch (err) {
      this.loadError.set(apiErrorMessage(err, this.i18n.t('admin.loadError')));
    }
  }

  /** Wybór dnia: gdy raport już jest, wypełniamy formularz do poprawy. */
  pick(date: string) {
    this.date.set(date);
    this.errors.set({});
    this.formError.set(null);
    const r = (this.reports() ?? []).find((x) => x.date === date) ?? null;
    this.existing.set(r);
    this.tickets = r ? r.ticketCount : null;
    this.revenue = r ? r.revenuePln.replace('.', ',') : '';
  }

  async save() {
    const errors: Record<string, string> = {};
    const date = this.date();
    if (!date) errors['date'] = this.i18n.t('form.required');
    else if (date > this.today) errors['date'] = this.i18n.t('admin.reports.errFuture');
    const tickets = this.tickets;
    if (tickets === null || (tickets as unknown) === '') errors['ticketCount'] = this.i18n.t('form.required');
    else if (!Number.isInteger(Number(tickets)) || Number(tickets) < 0) errors['ticketCount'] = this.i18n.t('admin.reports.errTickets');
    const amount = parseAmount(this.revenue);
    if (!this.revenue.trim()) errors['revenuePln'] = this.i18n.t('form.required');
    else if (amount === null) errors['revenuePln'] = this.i18n.t('admin.reports.errRevenue');
    this.errors.set(errors);
    this.formError.set(null);
    if (Object.keys(errors).length) return;

    this.saving.set(true);
    try {
      const saved = await this.api.saveReport(date, { ticketCount: Number(tickets), revenuePln: amount! });
      this.notify.success(this.i18n.t(this.existing() ? 'admin.reports.updated' : 'admin.reports.created', { date: saved.date.split('-').reverse().join('.') }));
      await this.load();
      this.pick(saved.date);
    } catch (err) {
      if (httpStatus(err) === 422) this.errors.set(apiFieldErrors(err));
      this.formError.set(apiErrorMessage(err, this.i18n.t('admin.saveError')));
    } finally {
      this.saving.set(false);
    }
  }
}
