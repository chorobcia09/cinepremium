import { Component, OnInit, inject, signal, computed } from '@angular/core';
import { DatePipe, NgIf } from '@angular/common';
import { TicketService } from '../../services/ticket.service';
import { ApiTicket } from '../../models/ticket.model';
import { toCinemaLocal } from '../../core/api.config';

interface TicketSeat {
  ticketId: number;
  ticketCode: string;
  rowLabel: string;
  seatNumber: number;
  zoneCode: string;
  zoneLabel: string;
  qrImage: string | null;
}

// Zamówienie z biletami (bilety pogrupowane po orderId)
interface GroupedOrder {
  orderId: number;
  orderNumber: string;
  movieTitle: string;
  moviePoster: string | null;
  movieDuration: number;
  showStart: string;
  hallName: string;
  seats: TicketSeat[];
}

@Component({
  selector: 'app-active-tickets',
  standalone: true,
  imports: [NgIf, DatePipe],
  templateUrl: './active-tickets.component.html',
})
export class ActiveTicketsComponent implements OnInit {
  private ticketService = inject(TicketService);

  private rawTickets = signal<ApiTicket[]>([]);
  private qrImages = signal<Record<number, string>>({});

  isLoading = signal<boolean>(true);
  errorMsg = signal<string | null>(null);

  groupedOrders = computed<GroupedOrder[]>(() => {
    const images = this.qrImages();
    const ordersMap = new Map<number, GroupedOrder>();

    // backend zwraca bilety rosnąco wg startu seansu (FR-TCK-04), kolejność zamówień zostaje
    for (const t of this.rawTickets()) {
      if (!ordersMap.has(t.orderId)) {
        ordersMap.set(t.orderId, {
          orderId: t.orderId,
          orderNumber: t.orderNumber,
          movieTitle: t.movie.title,
          moviePoster: t.movie.posterUrl,
          movieDuration: t.movie.durationMin,
          showStart: toCinemaLocal(t.startsAt),
          hallName: t.hall.name,
          seats: [],
        });
      }
      ordersMap.get(t.orderId)!.seats.push({
        ticketId: t.id,
        ticketCode: t.ticketCode,
        rowLabel: t.seat.rowLabel,
        seatNumber: t.seat.seatNumber,
        zoneCode: t.seat.zoneCode,
        zoneLabel: t.seat.zoneLabel,
        qrImage: images[t.id] ?? null,
      });
    }

    ordersMap.forEach((order) => order.seats.sort((a, b) => a.rowLabel.localeCompare(b.rowLabel) || a.seatNumber - b.seatNumber));
    return Array.from(ordersMap.values());
  });

  ngOnInit(): void {
    this.loadTickets();
  }

  loadTickets(): void {
    this.ticketService.getActiveTickets().subscribe({
      next: async (response) => {
        this.rawTickets.set(response.data);
        this.isLoading.set(false);
        await this.renderQrCodes(response.data);
      },
      error: (err) => {
        console.error('Błąd pobierania biletów:', err);
        this.errorMsg.set('Nie udało się załadować aktywnych biletów.');
        this.isLoading.set(false);
      },
    });
  }

  /** Kod QR rysujemy z qrContent po stronie przeglądarki (kontrakt API); biblioteka ładowana leniwie. */
  private async renderQrCodes(tickets: ApiTicket[]) {
    if (tickets.length === 0) return;
    const { toDataURL } = await import('qrcode');
    const images: Record<number, string> = {};
    for (const t of tickets) {
      images[t.id] = await toDataURL(t.qrContent, { margin: 1, width: 160 });
    }
    this.qrImages.set(images);
  }

  /** PDF ze wszystkimi biletami zamówienia (FR-TCK-08). */
  downloadPdf(orderId: number, orderNumber: string): void {
    this.ticketService.downloadPdf(orderId).subscribe({
      next: (blob) => {
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `bilety-${orderNumber}.pdf`;
        a.click();
        URL.revokeObjectURL(url);
      },
      error: () => this.errorMsg.set('Nie udało się pobrać pliku PDF.'),
    });
  }
}
