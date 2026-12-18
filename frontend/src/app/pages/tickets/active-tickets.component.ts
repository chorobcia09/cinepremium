import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { TicketService } from '../../services/ticket.service';
import { ApiTicket, TicketScope } from '../../models/ticket.model';
import { toCinemaLocal } from '../../core/api.config';
import { NotificationService } from '../../core/notification.service';
import { I18nService } from '../../core/i18n/i18n.service';
import { TPipe } from '../../core/i18n/t.pipe';
import { apiErrorMessage, httpStatus } from '../../core/api-error';

interface TicketSeat {
  ticketId: number;
  ticketCode: string;
  rowLabel: string;
  seatNumber: number;
  zoneCode: string;
  zoneLabel: string;
  status: ApiTicket['status'];
  statusLabel: string;
  qrImage: string | null;
}

/** Bilety jednego zamówienia (API zwraca bilety pojedynczo). */
export interface GroupedOrder {
  orderId: number;
  orderNumber: string;
  movieTitle: string;
  moviePoster: string | null;
  movieDuration: number;
  showStart: string;
  hallName: string;
  seats: TicketSeat[];
}

/** Grupuje bilety po zamówieniu, z zachowaniem kolejności z API; miejsca w zamówieniu rosnąco. */
export function groupTickets(tickets: ApiTicket[], qr: Record<number, string> = {}): GroupedOrder[] {
  const orders = new Map<number, GroupedOrder>();
  for (const t of tickets) {
    let group = orders.get(t.orderId);
    if (!group) {
      group = {
        orderId: t.orderId,
        orderNumber: t.orderNumber,
        movieTitle: t.movie.title,
        moviePoster: t.movie.posterUrl,
        movieDuration: t.movie.durationMin,
        showStart: toCinemaLocal(t.startsAt),
        hallName: t.hall.name,
        seats: [],
      };
      orders.set(t.orderId, group);
    }
    group.seats.push({
      ticketId: t.id,
      ticketCode: t.ticketCode,
      rowLabel: t.seat.rowLabel,
      seatNumber: t.seat.seatNumber,
      zoneCode: t.seat.zoneCode,
      zoneLabel: t.seat.zoneLabel,
      status: t.status,
      statusLabel: t.statusLabel,
      qrImage: qr[t.id] ?? null,
    });
  }
  for (const g of orders.values()) {
    g.seats.sort((a, b) => a.rowLabel.localeCompare(b.rowLabel) || a.seatNumber - b.seatNumber);
  }
  return [...orders.values()];
}

/**
 * „Moje bilety”: aktywne z kodem QR (FR-TCK-04) i historia (FR-TCK-05), PDF i ponowna wysyłka e-maila (FR-TCK-08).
 * Zakładka jest w adresie (?scope=history), więc działa przycisk „wstecz”.
 */
@Component({
  selector: 'app-active-tickets',
  imports: [DatePipe, RouterLink, TPipe],
  templateUrl: './active-tickets.component.html',
})
export class ActiveTicketsComponent implements OnInit {
  private ticketService = inject(TicketService);
  private notify = inject(NotificationService);
  private i18n = inject(I18nService);
  private route = inject(ActivatedRoute);
  private router = inject(Router);

  scope = signal<TicketScope>(this.route.snapshot.queryParamMap.get('scope') === 'history' ? 'history' : 'active');
  private rawTickets = signal<ApiTicket[] | null>(null);
  private qrImages = signal<Record<number, string>>({});
  errorMsg = signal<string | null>(null);
  busy = signal<{ orderId: number; what: 'pdf' | 'resend' } | null>(null);

  isLoading = computed(() => this.rawTickets() === null && !this.errorMsg());
  groupedOrders = computed(() => groupTickets(this.rawTickets() ?? [], this.qrImages()));

  private requestNo = 0;

  ngOnInit(): void {
    void this.load();
  }

  selectScope(scope: TicketScope) {
    if (scope === this.scope()) return;
    this.scope.set(scope);
    void this.router.navigate([], { queryParams: { scope: scope === 'history' ? 'history' : null }, replaceUrl: true });
    void this.load();
  }

  /** Strzałki w lewo/prawo przełączają zakładki (wzorzec ARIA „tabs”). */
  onTabKey(event: KeyboardEvent) {
    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
    event.preventDefault();
    const next: TicketScope = this.scope() === 'active' ? 'history' : 'active';
    this.selectScope(next);
    setTimeout(() => document.getElementById(`tab-${next}`)?.focus());
  }

  async load() {
    const no = ++this.requestNo;
    this.rawTickets.set(null);
    this.qrImages.set({});
    this.errorMsg.set(null);
    try {
      const tickets = await this.ticketService.getTickets(this.scope());
      if (no !== this.requestNo) return;
      this.rawTickets.set(tickets);
      // kod QR tylko dla ważnych biletów; w historii pokazujemy sam kod. Błąd QR nie chowa listy (kod jest też tekstem).
      if (this.scope() === 'active') await this.renderQrCodes(tickets, no).catch(() => undefined);
    } catch (err) {
      if (no === this.requestNo) this.errorMsg.set(apiErrorMessage(err, this.i18n.t('tickets.loadError')));
    }
  }

  /** Kod QR rysujemy z qrContent po stronie przeglądarki (kontrakt API); biblioteka ładowana leniwie. */
  private async renderQrCodes(tickets: ApiTicket[], no: number) {
    if (tickets.length === 0) return;
    // qrcode to moduł CommonJS: po zbudowaniu funkcje są w `default`, w testach bywają na górze
    const mod: any = await import('qrcode');
    const toDataURL: (text: string, opts: object) => Promise<string> = mod.toDataURL ?? mod.default.toDataURL;
    const images: Record<number, string> = {};
    for (const t of tickets) {
      images[t.id] = await toDataURL(t.qrContent, { margin: 1, width: 160 });
    }
    if (no === this.requestNo) this.qrImages.set(images);
  }

  isBusy(orderId: number, what: 'pdf' | 'resend') {
    const b = this.busy();
    return !!b && b.orderId === orderId && b.what === what;
  }

  async downloadPdf(order: GroupedOrder) {
    await this.run(order, 'pdf', () => this.ticketService.savePdf(order.orderId, order.orderNumber), 'orders.pdfError');
  }

  async resend(order: GroupedOrder) {
    await this.run(order, 'resend', async () => {
      await this.ticketService.resend(order.orderId);
      this.notify.success(this.i18n.t('orders.resent'));
    }, 'orders.resendError');
  }

  private async run(order: GroupedOrder, what: 'pdf' | 'resend', action: () => Promise<void>, fallbackKey: string) {
    if (this.busy()) return;
    this.busy.set({ orderId: order.orderId, what });
    try {
      await action();
    } catch (err) {
      const status = httpStatus(err);
      if (status === 401) return;
      this.notify.error(status === 409 ? this.i18n.t('orders.pdfNotReady') : apiErrorMessage(err, this.i18n.t(fallbackKey)));
    } finally {
      this.busy.set(null);
    }
  }
}
