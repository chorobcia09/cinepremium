import { Component, DestroyRef, OnInit, computed, inject, signal } from '@angular/core';
import { DatePipe, DecimalPipe } from '@angular/common';
import { RouterLink } from '@angular/router';
import { BookingService, Order, OrderAction } from '../../services/booking.service';
import { TicketService } from '../../services/ticket.service';
import { NotificationService } from '../../core/notification.service';
import { I18nService } from '../../core/i18n/i18n.service';
import { TPipe } from '../../core/i18n/t.pipe';
import { apiErrorMessage, httpStatus } from '../../core/api-error';
import { toCinemaLocal } from '../../core/api.config';

type Busy = 'retry' | 'cancel' | 'pdf' | 'resend';

/** Pozostały czas jako „m:ss”. */
export function formatCountdown(ms: number): string {
  const total = Math.max(0, Math.ceil(ms / 1000));
  return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`;
}

/**
 * „Moje zamówienia” (FR-RES-12): numer, status, miejsca, kwota, status zwrotu.
 * Przyciski biorą się wyłącznie z pola `actions` z API: ponowienie płatności do `paymentDeadline` (FR-PAY-04),
 * anulowanie (FR-RES-13), PDF i ponowna wysyłka biletów (FR-TCK-08).
 */
@Component({
  selector: 'app-orders',
  imports: [DatePipe, DecimalPipe, RouterLink, TPipe],
  templateUrl: './orders.html',
})
export class Orders implements OnInit {
  private booking = inject(BookingService);
  private tickets = inject(TicketService);
  private notify = inject(NotificationService);
  private i18n = inject(I18nService);

  orders = signal<Order[] | null>(null);
  error = signal<string | null>(null);
  /** Zamówienie, dla którego pokazujemy potwierdzenie anulowania. */
  confirmCancelId = signal<number | null>(null);
  busy = signal<{ id: number; what: Busy } | null>(null);
  /** Komunikat błędu akcji przy konkretnym zamówieniu. */
  actionError = signal<{ id: number; text: string } | null>(null);

  private now = signal(Date.now());
  private reloadedFor = new Set<number>();

  constructor() {
    const timer = setInterval(() => this.tick(), 1000);
    inject(DestroyRef).onDestroy(() => clearInterval(timer));
  }

  ngOnInit() {
    void this.load();
  }

  async load() {
    this.error.set(null);
    try {
      this.orders.set(await this.booking.listOrders());
    } catch (err) {
      this.error.set(apiErrorMessage(err, this.i18n.t('orders.loadError')));
    }
  }

  local(iso: string): string {
    return toCinemaLocal(iso);
  }

  has(order: Order, code: OrderAction['code']): boolean {
    return order.actions.some((a) => a.code === code);
  }

  isBusy(order: Order, what: Busy): boolean {
    const b = this.busy();
    return !!b && b.id === order.id && b.what === what;
  }

  anyBusy = computed(() => this.busy() !== null);

  /** Ms do końca czasu na płatność; null, gdy zamówienia nie da się już opłacić. */
  msLeft(order: Order): number | null {
    if (!this.has(order, 'retry_payment')) return null;
    return new Date(order.paymentDeadline).getTime() - this.now();
  }

  countdown(order: Order): string {
    return formatCountdown(this.msLeft(order) ?? 0);
  }

  /** Po upływie terminu odświeżamy listę raz, żeby API zdjęło przycisk ponowienia. */
  private tick() {
    this.now.set(Date.now());
    for (const o of this.orders() ?? []) {
      const left = this.msLeft(o);
      if (left !== null && left <= 0 && !this.reloadedFor.has(o.id)) {
        this.reloadedFor.add(o.id);
        void this.load();
      }
    }
  }

  async retry(order: Order) {
    await this.run(order, 'retry', 'orders.retryError', async () => {
      const result = await this.booking.retryPayment(order.id);
      if (result.paymentUrl) {
        window.location.href = result.paymentUrl;
        return;
      }
      this.actionError.set({ id: order.id, text: result.paymentError ?? this.i18n.t('payment.gatewayDown') });
    });
  }

  async cancel(order: Order) {
    await this.run(order, 'cancel', 'orders.cancelError', async () => {
      await this.booking.cancelOrder(order.id);
      this.confirmCancelId.set(null);
      this.notify.success(this.i18n.t('orders.cancelled', { number: order.orderNumber }));
      await this.load();
    }, true);
  }

  async downloadPdf(order: Order) {
    await this.run(order, 'pdf', 'orders.pdfError', () => this.tickets.savePdf(order.id, order.orderNumber));
  }

  async resend(order: Order) {
    await this.run(order, 'resend', 'orders.resendError', async () => {
      await this.tickets.resend(order.id);
      this.notify.success(this.i18n.t('orders.resent'));
    });
  }

  /** Wspólna obsługa przycisku: blokada, komunikat błędu z API przy zamówieniu, 409 przy PDF i odświeżenie. */
  private async run(order: Order, what: Busy, fallbackKey: string, action: () => Promise<void>, reloadOnConflict = false) {
    if (this.busy()) return;
    this.busy.set({ id: order.id, what });
    this.actionError.set(null);
    try {
      await action();
    } catch (err) {
      const status = httpStatus(err);
      if (status === 401) return;
      const text = (what === 'pdf' || what === 'resend') && status === 409
        ? this.i18n.t('orders.pdfNotReady')
        : apiErrorMessage(err, this.i18n.t(fallbackKey));
      this.actionError.set({ id: order.id, text });
      if (status === 409 && (reloadOnConflict || what === 'retry')) {
        this.confirmCancelId.set(null);
        await this.load();
      }
    } finally {
      this.busy.set(null);
    }
  }
}
