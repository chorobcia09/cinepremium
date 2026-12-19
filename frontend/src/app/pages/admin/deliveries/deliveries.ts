import { Component, OnInit, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { AdminOpsService, OrderDeliveries } from '../../../services/admin-ops.service';
import { NotificationService } from '../../../core/notification.service';
import { I18nService } from '../../../core/i18n/i18n.service';
import { TPipe } from '../../../core/i18n/t.pipe';
import { apiErrorMessage } from '../../../core/api-error';
import { plainLabel } from '../../../core/labels';
import { toCinemaLocal } from '../../../core/api.config';
import { Pager } from '../../../components/pager/pager';

/** Wysyłki biletów e-mailem (FR-ADM-05): status prób i ponowna wysyłka. */
@Component({
  selector: 'app-deliveries',
  imports: [DatePipe, FormsModule, TPipe, Pager],
  template: `
    <section class="flex flex-col gap-5" aria-labelledby="dl-title">
      <h1 id="dl-title" class="text-4xl font-black">{{ 'admin.deliveries.title' | t }}</h1>

      <form class="flex flex-wrap gap-3 items-end" (submit)="$event.preventDefault()" [attr.aria-label]="'admin.filter' | t">
        <div class="flex flex-col gap-1.5">
          <label for="dl-status" class="form-label">{{ 'admin.status' | t }}</label>
          <select id="dl-status" class="form-input" name="status" [ngModel]="status()" (ngModelChange)="status.set($event); load(1)">
            <option value="">{{ 'admin.all' | t }}</option>
            <option value="pending">{{ 'admin.deliveries.s.pending' | t }}</option>
            <option value="sent">{{ 'admin.deliveries.s.sent' | t }}</option>
            <option value="error">{{ 'admin.deliveries.s.error' | t }}</option>
          </select>
        </div>
      </form>

      @if (error()) {
        <p class="text-sm text-red-300" role="alert">{{ error() }}</p>
      } @else if (items() === null) {
        <p class="text-sm text-neutral-300" role="status">{{ 'admin.loading' | t }}</p>
      } @else {
        <div class="overflow-x-auto">
          <table class="w-full text-sm min-w-[720px]">
            <caption class="sr-only">{{ 'admin.deliveries.title' | t }}</caption>
            <thead class="text-left text-neutral-400 text-xs uppercase tracking-widest">
              <tr>
                <th scope="col" class="py-2">{{ 'admin.orders.number' | t }}</th>
                <th scope="col" class="py-2">{{ 'admin.deliveries.attempts' | t }}</th>
                <th scope="col" class="py-2"><span class="sr-only">{{ 'admin.actions' | t }}</span></th>
              </tr>
            </thead>
            <tbody>
              @for (o of items(); track o.orderId) {
                <tr class="border-t border-zinc-800 align-top">
                  <td class="py-3 font-bold tabular-nums">{{ o.orderNumber }}</td>
                  <td class="py-3">
                    <ul class="flex flex-col gap-1.5">
                      @for (d of o.deliveries; track d.id) {
                        <li class="flex flex-wrap items-center gap-2 text-xs">
                          <span class="status-badge" [attr.data-status]="d.status === 'sent' ? 'paid' : d.status === 'error' ? 'refund_failed' : 'pending_payment'">{{ label(d.statusLabel) }}</span>
                          <span class="text-neutral-300">{{ 'admin.deliveries.tries' | t: { n: d.attemptCount } }}</span>
                          @if (d.sentAt) { <span class="text-neutral-300">· {{ 'admin.deliveries.sentAt' | t }} {{ local(d.sentAt) | date: 'd.MM.yyyy HH:mm' }}</span> }
                          @if (d.nextAttemptAt) { <span class="text-neutral-300">· {{ 'admin.deliveries.next' | t }} {{ local(d.nextAttemptAt) | date: 'd.MM.yyyy HH:mm' }}</span> }
                          @if (d.errorCode) { <span class="text-red-300">· {{ d.errorCode }}</span> }
                        </li>
                      }
                    </ul>
                  </td>
                  <td class="py-3">
                    <div class="flex justify-end">
                      <button type="button" class="btn-secondary !min-h-10 !py-2" (click)="resend(o)" [disabled]="busyId() === o.orderId">
                        {{ (busyId() === o.orderId ? 'admin.deliveries.sending' : 'admin.deliveries.resend') | t }}<span class="sr-only">: {{ o.orderNumber }}</span>
                      </button>
                    </div>
                  </td>
                </tr>
              } @empty {
                <tr><td colspan="3" class="py-6 text-neutral-300">{{ 'admin.deliveries.none' | t }}</td></tr>
              }
            </tbody>
          </table>
        </div>
        <app-pager [page]="page()" [last]="lastPage()" (go)="load($event)" />
      }
    </section>
  `,
})
export class Deliveries implements OnInit {
  private api = inject(AdminOpsService);
  private notify = inject(NotificationService);
  private i18n = inject(I18nService);

  /** Czas z API (UTC) pokazujemy w strefie kina. */
  readonly local = toCinemaLocal;
  readonly label = plainLabel;
  status = signal('');
  items = signal<OrderDeliveries[] | null>(null);
  page = signal(1);
  lastPage = signal(1);
  error = signal<string | null>(null);
  busyId = signal<number | null>(null);
  private requestNo = 0;

  ngOnInit() {
    void this.load(1);
  }

  async load(page: number) {
    const no = ++this.requestNo;
    this.error.set(null);
    try {
      const res = await this.api.deliveries({ status: this.status(), page });
      if (no !== this.requestNo) return;
      this.items.set(res.data);
      this.page.set(res.meta.current_page);
      this.lastPage.set(res.meta.last_page);
    } catch (err) {
      if (no === this.requestNo) this.error.set(apiErrorMessage(err, this.i18n.t('admin.loadError')));
    }
  }

  async resend(o: OrderDeliveries) {
    this.busyId.set(o.orderId);
    try {
      await this.api.resend(o.orderId);
      this.notify.success(this.i18n.t('admin.deliveries.queued', { number: o.orderNumber }));
      await this.load(this.page());
    } catch (err) {
      this.notify.error(apiErrorMessage(err, this.i18n.t('admin.saveError')));
    } finally {
      this.busyId.set(null);
    }
  }
}
