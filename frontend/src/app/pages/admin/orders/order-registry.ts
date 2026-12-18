import { Component, OnInit, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { AdminOpsService, RefundAlert, RegistryOrder } from '../../../services/admin-ops.service';
import { NotificationService } from '../../../core/notification.service';
import { I18nService } from '../../../core/i18n/i18n.service';
import { TPipe } from '../../../core/i18n/t.pipe';
import { apiErrorMessage } from '../../../core/api-error';
import { plainLabel } from '../../../core/labels';
import { toCinemaLocal } from '../../../core/api.config';
import { Pager } from '../../../components/pager/pager';

/** Rejestr zamówień (proces 5.4): płatności i zwroty, alerty nieudanych zwrotów, ręczny zwrot i rozliczenie. */
@Component({
  selector: 'app-order-registry',
  imports: [DatePipe, TPipe, Pager],
  template: `
    <section class="flex flex-col gap-5" aria-labelledby="reg-title">
      <h1 id="reg-title" class="text-3xl font-black">{{ 'admin.orders.title' | t }}</h1>
      <p class="text-sm text-neutral-300 max-w-3xl">{{ 'admin.orders.intro' | t }}</p>

      @if (alerts().length) {
        <section class="rounded-2xl border border-red-900 bg-red-950/30 p-5 flex flex-col gap-3" aria-labelledby="reg-alerts-title" role="region">
          <h2 id="reg-alerts-title" class="text-lg font-bold text-red-200">{{ 'admin.orders.alertsTitle' | t: { n: alerts().length } }}</h2>
          <p class="text-sm text-neutral-200">{{ 'admin.orders.alertsHint' | t }}</p>
          <ul class="flex flex-col gap-2">
            @for (a of alerts(); track a.refundId) {
              <li class="flex flex-wrap items-center justify-between gap-3 border-t border-red-900/60 pt-2">
                <span class="text-sm"><strong class="tabular-nums">{{ a.orderNumber }}</strong> · {{ 'admin.orders.reason.' + a.reason | t }} · {{ 'admin.orders.attempts' | t: { n: a.attemptCount } }}</span>
                @if (settleId() === a.refundId) {
                  <span class="flex flex-wrap items-center gap-2" role="group" [attr.aria-label]="a.orderNumber">
                    <span class="text-xs text-neutral-200">{{ 'admin.orders.settleQ' | t }}</span>
                    <button type="button" class="btn-primary !min-h-10 !py-2" (click)="settle(a)" [disabled]="busy()">{{ 'admin.orders.settle' | t }}</button>
                    <button type="button" class="btn-secondary !min-h-10 !py-2" (click)="settleId.set(null)">{{ 'admin.cancel' | t }}</button>
                  </span>
                } @else {
                  <button type="button" class="btn-secondary !min-h-10 !py-2" (click)="settleId.set(a.refundId)">{{ 'admin.orders.settle' | t }}<span class="sr-only">: {{ a.orderNumber }}</span></button>
                }
              </li>
            }
          </ul>
        </section>
      }

      @if (error()) {
        <p class="text-sm text-red-300" role="alert">{{ error() }}</p>
      } @else if (orders() === null) {
        <p class="text-sm text-neutral-300" role="status">{{ 'admin.loading' | t }}</p>
      } @else {
        <div class="overflow-x-auto">
          <table class="w-full text-sm min-w-[860px]">
            <caption class="sr-only">{{ 'admin.orders.title' | t }}</caption>
            <thead class="text-left text-neutral-400 text-xs uppercase tracking-widest">
              <tr>
                <th scope="col" class="py-2">{{ 'admin.orders.number' | t }}</th>
                <th scope="col" class="py-2">{{ 'admin.orders.created' | t }}</th>
                <th scope="col" class="py-2">{{ 'admin.orders.ids' | t }}</th>
                <th scope="col" class="py-2 pr-4 text-right">{{ 'admin.orders.amount' | t }}</th>
                <th scope="col" class="py-2">{{ 'admin.status' | t }}</th>
                <th scope="col" class="py-2">{{ 'admin.orders.payments' | t }}</th>
                <th scope="col" class="py-2"><span class="sr-only">{{ 'admin.actions' | t }}</span></th>
              </tr>
            </thead>
            <tbody>
              @for (o of orders(); track o.id) {
                <tr class="border-t border-zinc-800 align-top">
                  <td class="py-3 font-bold tabular-nums">{{ o.orderNumber }}</td>
                  <td class="py-3 tabular-nums">{{ local(o.createdAt) | date: 'd.MM.yyyy HH:mm' }}</td>
                  <td class="py-3 text-xs text-neutral-300">{{ 'admin.orders.idsValue' | t: { user: o.userId, screening: o.screeningId } }}</td>
                  <td class="py-3 pr-4 text-right tabular-nums whitespace-nowrap">{{ o.amountPln.replace('.', ',') }} zł</td>
                  <td class="py-3"><span class="status-badge" [attr.data-status]="o.status">{{ label(o.statusLabel) }}</span></td>
                  <td class="py-3">
                    <ul class="flex flex-col gap-1 text-xs">
                      @for (p of o.payments; track p.id) {
                        <li>
                          <span class="text-neutral-200">{{ label(p.statusLabel) }}</span>
                          @if (p.p24OrderId) { <span class="text-neutral-400"> · P24 {{ p.p24OrderId }}</span> }
                          @if (p.refund; as r) {
                            <br /><span [class.text-red-300]="r.status === 'failed'" [class.text-neutral-300]="r.status !== 'failed'">
                              {{ 'admin.orders.refund' | t }}: {{ label(r.statusLabel) }} ({{ label(r.reasonLabel) }})
                            </span>
                          }
                        </li>
                      } @empty {
                        <li class="text-neutral-400">{{ 'admin.orders.noPayments' | t }}</li>
                      }
                    </ul>
                  </td>
                  <td class="py-3">
                    @if (o.status === 'paid') {
                      @if (refundId() === o.id) {
                        <div class="flex flex-col gap-2 items-end" role="group" [attr.aria-label]="o.orderNumber">
                          <p class="text-xs text-neutral-200 max-w-xs text-right">{{ 'admin.orders.refundQ' | t: { amount: o.amountPln.replace('.', ',') } }}</p>
                          <div class="flex gap-2">
                            <button type="button" class="btn-primary !min-h-10 !py-2" (click)="refund(o)" [disabled]="busy()">{{ 'admin.orders.doRefund' | t }}</button>
                            <button type="button" class="btn-secondary !min-h-10 !py-2" (click)="refundId.set(null)">{{ 'admin.cancel' | t }}</button>
                          </div>
                        </div>
                      } @else {
                        <div class="flex justify-end">
                          <button type="button" class="btn-secondary !min-h-10 !py-2" (click)="refundId.set(o.id)">{{ 'admin.orders.doRefund' | t }}<span class="sr-only">: {{ o.orderNumber }}</span></button>
                        </div>
                      }
                    }
                  </td>
                </tr>
              } @empty {
                <tr><td colspan="7" class="py-6 text-neutral-300">{{ 'admin.orders.none' | t }}</td></tr>
              }
            </tbody>
          </table>
        </div>
        <app-pager [page]="page()" [last]="lastPage()" (go)="load($event)" />
      }
    </section>
  `,
})
export class OrderRegistry implements OnInit {
  private api = inject(AdminOpsService);
  private notify = inject(NotificationService);
  private i18n = inject(I18nService);

  /** Czas z API (UTC) pokazujemy w strefie kina. */
  readonly local = toCinemaLocal;
  readonly label = plainLabel;
  orders = signal<RegistryOrder[] | null>(null);
  alerts = signal<RefundAlert[]>([]);
  page = signal(1);
  lastPage = signal(1);
  error = signal<string | null>(null);
  refundId = signal<number | null>(null);
  settleId = signal<number | null>(null);
  busy = signal(false);
  private requestNo = 0;

  ngOnInit() {
    void this.load(1);
  }

  async load(page: number) {
    const no = ++this.requestNo;
    this.error.set(null);
    try {
      const res = await this.api.orders(page);
      if (no !== this.requestNo) return;
      this.orders.set(res.data);
      this.alerts.set(res.alerts ?? []);
      this.page.set(res.meta.current_page);
      this.lastPage.set(res.meta.last_page);
    } catch (err) {
      if (no === this.requestNo) this.error.set(apiErrorMessage(err, this.i18n.t('admin.loadError')));
    }
  }

  async refund(o: RegistryOrder) {
    this.busy.set(true);
    try {
      const res = await this.api.refundOrder(o.id);
      this.notify.success(this.i18n.t('admin.orders.refunded', { number: res.orderNumber, status: plainLabel(res.statusLabel) }));
      this.refundId.set(null);
      await this.load(this.page());
    } catch (err) {
      this.notify.error(apiErrorMessage(err, this.i18n.t('admin.saveError')));
    } finally {
      this.busy.set(false);
    }
  }

  async settle(a: RefundAlert) {
    this.busy.set(true);
    try {
      await this.api.settleRefund(a.refundId);
      this.notify.success(this.i18n.t('admin.orders.settled', { number: a.orderNumber }));
      this.settleId.set(null);
      await this.load(this.page());
    } catch (err) {
      this.notify.error(apiErrorMessage(err, this.i18n.t('admin.saveError')));
    } finally {
      this.busy.set(false);
    }
  }
}
