import { Component, OnDestroy, OnInit, computed, inject, input, signal } from '@angular/core';
import { DecimalPipe } from '@angular/common';
import { RouterLink } from '@angular/router';
import { BookingService, Order } from '../../services/booking.service';
import { TPipe } from '../../core/i18n/t.pipe';
import { I18nService } from '../../core/i18n/i18n.service';
import { apiErrorMessage } from '../../core/api-error';
import { CINEMA_TIMEZONE } from '../../core/api.config';

/**
 * Strona powrotu z płatności (FR-PAY-07): bramka odsyła klienta na /orders/{id}/payment-result.
 * Potwierdzenie z bramki (webhook) może dojść po kilku sekundach, więc przy „Oczekujące na płatność”
 * odpytujemy zamówienie co 2 s, najwyżej przez 30 s.
 */
@Component({
  selector: 'app-payment-result',
  imports: [DecimalPipe, RouterLink, TPipe],
  template: `
    <div class="min-h-screen bg-accent-foreground text-white px-4 py-16 flex flex-col items-center">
      <div class="w-full max-w-lg bg-[#161010] border border-zinc-800/60 rounded-2xl p-8 shadow-2xl text-center flex flex-col gap-5" aria-live="polite">
        @if (error()) {
          <p class="text-red-300 text-sm" role="alert">{{ error() }}</p>
          <a routerLink="/orders" class="link text-sm">{{ 'nav.myOrders' | t }}</a>
          <a routerLink="/" class="link text-sm">{{ 'common.backHome' | t }}</a>
        } @else if (!order()) {
          <p class="text-neutral-300 text-sm">{{ 'payment.checking' | t }}</p>
        } @else {
          <h1 class="text-2xl font-black tracking-tight">
            @switch (order()!.status) {
              @case ('paid') { {{ 'payment.titlePaid' | t }} }
              @case ('completed') { {{ 'payment.titleCompleted' | t }} }
              @case ('pending_payment') { {{ 'payment.titlePending' | t }} }
              @case ('late_payment_refund') { {{ 'payment.titleLate' | t }} }
              @default { {{ order()!.statusLabel }} }
            }
          </h1>
          <p class="text-xs text-neutral-400 uppercase tracking-widest">{{ 'payment.order' | t: { number: order()!.orderNumber } }}</p>
          <p class="text-neutral-200 text-sm">{{ 'payment.status' | t }}: <span class="font-bold">{{ order()!.statusLabel }}</span></p>
          <p class="text-neutral-200 text-sm">{{ 'payment.amount' | t }}: <span class="font-bold">{{ order()!.amountPln | number: '1.2-2' : 'pl' }} zł</span></p>

          @if (isPaid()) {
            <p class="text-sm text-neutral-300">{{ 'payment.paidInfo' | t }}</p>
            <a routerLink="/my-tickets" class="btn-primary">{{ 'payment.myTickets' | t }}</a>
          } @else if (order()!.status === 'pending_payment') {
            @if (polling()) {
              <p class="text-xs text-neutral-400">{{ 'payment.pollingInfo' | t }}</p>
            }
            @if (canRetry()) {
              <p class="text-sm text-neutral-300">{{ 'payment.pendingInfo' | t: { time: deadline() } }}</p>
              <button type="button" class="btn-primary" (click)="retry()" [disabled]="retrying()">
                {{ (retrying() ? 'payment.retrying' : 'payment.retry') | t }}
              </button>
            }
          } @else if (order()!.status === 'late_payment_refund') {
            <p class="text-sm text-neutral-300">{{ 'payment.lateInfo' | t }}</p>
          }
          @if (message()) {
            <p class="text-sm text-amber-300" role="alert">{{ message() }}</p>
          }
          <a routerLink="/orders" class="link text-sm">{{ 'nav.myOrders' | t }}</a>
          <a routerLink="/" class="link text-sm">{{ 'common.backHome' | t }}</a>
        }
      </div>
    </div>
  `,})
export class PaymentResultComponent implements OnInit, OnDestroy {
  private booking = inject(BookingService);
  private i18n = inject(I18nService);

  id = input.required<string>();

  order = signal<Order | null>(null);
  error = signal<string | null>(null);
  message = signal<string | null>(null);
  polling = signal(false);
  retrying = signal(false);

  private timer: ReturnType<typeof setInterval> | null = null;

  isPaid = computed(() => ['paid', 'completed'].includes(this.order()?.status ?? ''));
  /** Termin płatności (15 min od utworzenia) w czasie kina, np. „14:35”. */
  deadline = computed(() => {
    const iso = this.order()?.paymentDeadline;
    return iso
      ? new Intl.DateTimeFormat('pl-PL', { hour: '2-digit', minute: '2-digit', timeZone: CINEMA_TIMEZONE }).format(new Date(iso))
      : '';
  });
  canRetry = computed(() => !!this.order()?.actions.some((a) => a.code === 'retry_payment'));

  async ngOnInit() {
    await this.load();
    if (this.order()?.status === 'pending_payment') this.startPolling();
  }

  ngOnDestroy() {
    this.stopPolling();
  }

  private async load() {
    try {
      this.order.set(await this.booking.getOrder(+this.id()));
    } catch (e) {
      this.error.set(apiErrorMessage(e, this.i18n.t('payment.loadError')));
    }
  }

  private startPolling() {
    let attempts = 0;
    this.polling.set(true);
    this.timer = setInterval(async () => {
      attempts++;
      await this.load();
      if (this.order()?.status !== 'pending_payment' || attempts >= 15) this.stopPolling();
    }, 2000);
  }

  private stopPolling() {
    if (this.timer) clearInterval(this.timer);
    this.timer = null;
    this.polling.set(false);
  }

  /** POST /orders/{id}/payments: nowa próba, dozwolona do 15 min od utworzenia zamówienia. */
  async retry() {
    this.retrying.set(true);
    this.message.set(null);
    try {
      const result = await this.booking.retryPayment(+this.id());
      if (result.paymentUrl) {
        window.location.href = result.paymentUrl;
        return;
      }
      this.message.set(result.paymentError ?? this.i18n.t('payment.gatewayDown'));
    } catch (e) {
      this.message.set(apiErrorMessage(e, this.i18n.t('payment.retryError')));
      await this.load();
    } finally {
      this.retrying.set(false);
    }
  }
}
