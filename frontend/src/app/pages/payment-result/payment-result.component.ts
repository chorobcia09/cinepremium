import { Component, OnDestroy, OnInit, computed, inject, input, signal } from '@angular/core';
import { DecimalPipe } from '@angular/common';
import { RouterLink } from '@angular/router';
import { BookingService, Order } from '../../services/booking.service';

/**
 * Strona powrotu z płatności (FR-PAY-07): bramka odsyła klienta na /orders/{id}/payment-result.
 * Potwierdzenie z bramki (webhook) może dojść po kilku sekundach, więc przy „Oczekujące na płatność”
 * odpytujemy zamówienie co 2 s, najwyżej przez 30 s.
 */
@Component({
  selector: 'app-payment-result',
  standalone: true,
  imports: [DecimalPipe, RouterLink],
  template: `
    <div class="min-h-screen bg-[#09090b] text-white px-4 py-16 flex flex-col items-center font-sans">
      <div class="w-full max-w-lg bg-[#121214] border border-zinc-800/60 rounded-2xl p-8 shadow-2xl text-center flex flex-col gap-5">
        @if (error()) {
          <p class="text-red-400 text-sm" role="alert">{{ error() }}</p>
        } @else if (!order()) {
          <p class="text-zinc-400 text-sm">Sprawdzanie płatności…</p>
        } @else {
          <h1 class="text-2xl font-black tracking-tight">
            @switch (order()!.status) {
              @case ('paid') { Dziękujemy, zamówienie opłacone }
              @case ('completed') { Zamówienie zrealizowane }
              @case ('pending_payment') { Oczekujemy na potwierdzenie płatności }
              @case ('late_payment_refund') { Płatność przyszła za późno }
              @default { {{ order()!.statusLabel }} }
            }
          </h1>
          <p class="text-xs text-zinc-500 uppercase tracking-widest">Zamówienie {{ order()!.orderNumber }}</p>
          <p class="text-zinc-300 text-sm">Status: <span class="font-bold">{{ order()!.statusLabel }}</span></p>
          <p class="text-zinc-300 text-sm">Kwota: <span class="font-bold">{{ order()!.amountPln | number: '1.2-2' }} PLN</span></p>

          @if (isPaid()) {
            <p class="text-sm text-zinc-400">Bilety w formacie PDF wysłaliśmy na Twój adres e-mail. Znajdziesz je też w zakładce „Moje bilety”.</p>
            <a routerLink="/my-tickets" class="bg-red-600 hover:bg-red-500 rounded-xl py-3 text-xs font-extrabold uppercase tracking-wide">Moje bilety</a>
          } @else if (order()!.status === 'pending_payment') {
            @if (polling()) {
              <p class="text-xs text-zinc-500">Sprawdzamy status co kilka sekund…</p>
            }
            @if (canRetry()) {
              <button type="button" (click)="retry()" [disabled]="retrying()"
                      class="bg-red-600 hover:bg-red-500 disabled:opacity-40 rounded-xl py-3 text-xs font-extrabold uppercase tracking-wide">
                Ponów płatność
              </button>
            }
          } @else if (order()!.status === 'late_payment_refund') {
            <p class="text-sm text-zinc-400">Wpłata została zatwierdzona po czasie przewidzianym na płatność. Zwrócimy całą kwotę i wyślemy potwierdzenie e-mailem.</p>
          }
          @if (message()) {
            <p class="text-xs text-amber-400" role="alert">{{ message() }}</p>
          }
          <a routerLink="/" class="text-xs text-zinc-500 hover:text-zinc-300 underline">Wróć na stronę główną</a>
        }
      </div>
    </div>
  `,
})
export class PaymentResultComponent implements OnInit, OnDestroy {
  private booking = inject(BookingService);

  id = input.required<string>();

  order = signal<Order | null>(null);
  error = signal<string | null>(null);
  message = signal<string | null>(null);
  polling = signal(false);
  retrying = signal(false);

  private timer: ReturnType<typeof setInterval> | null = null;

  isPaid = computed(() => ['paid', 'completed'].includes(this.order()?.status ?? ''));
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
      console.error('Błąd pobierania zamówienia:', e);
      this.error.set('Nie udało się pobrać zamówienia.');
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
      this.message.set(result.paymentError ?? 'Bramka płatności jest chwilowo niedostępna. Spróbuj ponownie za chwilę.');
    } catch (e: any) {
      this.message.set(e?.error?.message ?? 'Nie można ponowić płatności.');
      await this.load();
    } finally {
      this.retrying.set(false);
    }
  }
}
