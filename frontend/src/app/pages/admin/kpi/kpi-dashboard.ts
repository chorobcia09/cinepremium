import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { AdminAnalyticsService, Kpi } from '../../../services/admin-analytics.service';
import { I18nService } from '../../../core/i18n/i18n.service';
import { TPipe } from '../../../core/i18n/t.pipe';
import { apiErrorMessage } from '../../../core/api-error';
import { cinemaDate } from '../../../core/cinema-time';
import { formatDuration, formatPercent, periodDays } from './kpi-format';

interface Card {
  key: string;
  value: string | null;
  details: string | null;
}

/** Pulpit KPI (proces 7.0, FR-ADM-07): pięć wskaźników za wybrany okres. */
@Component({
  selector: 'app-kpi-dashboard',
  imports: [DatePipe, FormsModule, RouterLink, TPipe],
  template: `
    <section class="flex flex-col gap-5" aria-labelledby="kpi-title">
      <h1 id="kpi-title" class="text-4xl font-black">{{ 'admin.kpi.title' | t }}</h1>

      <form class="flex flex-wrap gap-3 items-end" (ngSubmit)="apply()" [attr.aria-label]="'admin.kpi.period' | t" novalidate>
        <div class="flex flex-wrap gap-2" role="group" [attr.aria-label]="'admin.kpi.presets' | t">
          @for (d of presets; track d) {
            <button type="button" class="btn-secondary !min-h-10 !py-2" [attr.aria-pressed]="preset() === d" (click)="usePreset(d)"
                    [class.!border-red-500]="preset() === d">{{ 'admin.kpi.lastDays' | t: { n: d } }}</button>
          }
        </div>
        <div class="flex flex-col gap-1.5">
          <label for="kpi-from" class="form-label">{{ 'admin.kpi.from' | t }}</label>
          <input id="kpi-from" type="date" class="form-input" name="from" [(ngModel)]="fromInput" [attr.aria-describedby]="'kpi-err'" />
        </div>
        <div class="flex flex-col gap-1.5">
          <label for="kpi-to" class="form-label">{{ 'admin.kpi.to' | t }}</label>
          <input id="kpi-to" type="date" class="form-input" name="to" [(ngModel)]="toInput" [attr.aria-describedby]="'kpi-err'" />
        </div>
        <button type="submit" class="btn-primary">{{ 'admin.kpi.show' | t }}</button>
        <p id="kpi-err" class="form-error basis-full" aria-live="polite">{{ periodError() }}</p>
      </form>

      @if (error()) {
        <p class="text-sm text-red-300" role="alert">{{ error() }}</p>
      } @else if (kpi() === null) {
        <p class="text-sm text-neutral-300" role="status">{{ 'admin.loading' | t }}</p>
      } @else {
        <p class="text-sm text-neutral-300" aria-live="polite">
          {{ 'admin.kpi.periodLabel' | t }}: <strong class="text-white tabular-nums">{{ kpi()!.period.from | date: 'd.MM.yyyy' }} – {{ kpi()!.period.to | date: 'd.MM.yyyy' }}</strong>
        </p>
        <ul class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
          @for (c of cards(); track c.key) {
            <li class="rounded-2xl border border-zinc-800 bg-zinc-900/60 p-5 flex flex-col gap-2">
              <h2 class="text-sm font-bold uppercase tracking-widest text-neutral-300">{{ 'admin.kpi.k.' + c.key | t }}</h2>
              <p class="text-4xl font-black tabular-nums" [class.text-neutral-400]="c.value === null">{{ c.value ?? ('admin.kpi.noData' | t) }}</p>
              @if (c.details) { <p class="text-xs text-neutral-300">{{ c.details }}</p> }
              <p class="text-xs text-neutral-400">{{ 'admin.kpi.h.' + c.key | t }}</p>
            </li>
          }
        </ul>
        @if (kpi()!.onlineShare.noData) {
          <p class="text-sm text-amber-200">{{ 'admin.kpi.needReports' | t }} <a routerLink="/admin/reports" class="link">{{ 'admin.kpi.goReports' | t }}</a></p>
        }
      }
    </section>
  `,
})
export class KpiDashboard implements OnInit {
  private api = inject(AdminAnalyticsService);
  private i18n = inject(I18nService);

  readonly presets = [7, 30, 90];
  preset = signal<number | null>(30);
  fromInput = cinemaDate(-29);
  toInput = cinemaDate(0);
  kpi = signal<Kpi | null>(null);
  error = signal<string | null>(null);
  periodError = signal<string | null>(null);
  private requestNo = 0;

  cards = computed<Card[]>(() => {
    const k = this.kpi();
    if (!k) return [];
    const t = (key: string, p: Record<string, string | number>) => this.i18n.t(key, p);
    const pct = (v: number | null) => (v === null ? null : formatPercent(v));
    return [
      {
        key: 'onlineShare',
        value: pct(k.onlineShare.value),
        details: k.onlineShare.details ? t('admin.kpi.d.onlineShare', { ...k.onlineShare.details }) : null,
      },
      {
        key: 'conversion',
        value: pct(k.conversion.value),
        details: k.conversion.details ? t('admin.kpi.d.conversion', { ...k.conversion.details }) : null,
      },
      {
        key: 'averagePurchaseTimeSec',
        value: k.averagePurchaseTimeSec.value === null ? null : formatDuration(k.averagePurchaseTimeSec.value),
        details: null,
      },
      {
        key: 'averageTicketPricePln',
        value: k.averageTicketPricePln.value === null ? null : `${k.averageTicketPricePln.value.replace('.', ',')} zł`,
        details: k.averageTicketPricePln.details ? t('admin.kpi.d.averageTicketPricePln', { ...k.averageTicketPricePln.details }) : null,
      },
      {
        key: 'advisorEffectiveness',
        value: pct(k.advisorEffectiveness.value),
        details: k.advisorEffectiveness.details ? t('admin.kpi.d.advisorEffectiveness', { ...k.advisorEffectiveness.details }) : null,
      },
    ];
  });

  ngOnInit() {
    void this.load();
  }

  usePreset(days: number) {
    this.preset.set(days);
    this.fromInput = cinemaDate(-(days - 1));
    this.toInput = cinemaDate(0);
    void this.load();
  }

  apply() {
    this.preset.set(null);
    void this.load();
  }

  async load() {
    this.periodError.set(null);
    const days = periodDays(this.fromInput, this.toInput);
    if (!this.fromInput || !this.toInput || Number.isNaN(days)) return this.periodError.set(this.i18n.t('admin.kpi.errDates'));
    if (days < 1) return this.periodError.set(this.i18n.t('admin.kpi.errOrder'));
    if (days > 366) return this.periodError.set(this.i18n.t('admin.kpi.errLong'));
    const no = ++this.requestNo;
    this.error.set(null);
    try {
      const k = await this.api.kpi(this.fromInput, this.toInput);
      if (no === this.requestNo) this.kpi.set(k);
    } catch (err) {
      if (no === this.requestNo) this.error.set(apiErrorMessage(err, this.i18n.t('admin.loadError')));
    }
  }
}
