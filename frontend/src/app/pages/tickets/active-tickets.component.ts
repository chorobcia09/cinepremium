import { Component, OnInit, inject, signal, computed } from '@angular/core';
import { CommonModule, DatePipe, NgFor, NgIf } from '@angular/common';
import { TicketService } from '../../services/ticket.service';
import { ActiveTicket } from '../../models/ticket.model';

// Definiujemy nowy interfejs dla pogrupowanego zamówienia
interface GroupedOrder {
  order_id: number;
  movie_title: string;
  movie_poster: string | null;
  movie_duration: number;
  show_start: string;
  seats: {
    reservation_id: number;
    seat_row: number;
    seat_spot: number;
    seat_type: string;
  }[];
}

@Component({
  selector: 'app-active-tickets',
  standalone: true,
  imports: [NgIf, NgFor, DatePipe],
  templateUrl: './active-tickets.component.html'
})
export class ActiveTicketsComponent implements OnInit {
  private ticketService = inject(TicketService);

  // Surowa lista z API
  private rawTickets = signal<ActiveTicket[]>([]);
  
  isLoading = signal<boolean>(true);
  errorMsg = signal<string | null>(null);

  // Dynamicznie pogrupowane zamówienia przy użyciu computed
  groupedOrders = computed<GroupedOrder[]>(() => {
    const tickets = this.rawTickets();
    const ordersMap = new Map<number, GroupedOrder>();

    tickets.forEach(ticket => {
      if (!ordersMap.has(ticket.order_id)) {
        ordersMap.set(ticket.order_id, {
          order_id: ticket.order_id,
          movie_title: ticket.movie_title,
          movie_poster: ticket.movie_poster,
          movie_duration: ticket.movie_duration,
          show_start: ticket.show_start,
          seats: []
        });
      }

      ordersMap.get(ticket.order_id)!.seats.push({
        reservation_id: ticket.reservation_id,
        seat_row: ticket.seat_row,
        seat_spot: ticket.seat_spot,
        seat_type: ticket.seat_type
      });
    });

    // Sortujemy fotele wewnątrz zamówienia po rzędzie i miejscu
    ordersMap.forEach(order => {
      order.seats.sort((a, b) => a.seat_row - b.seat_row || a.seat_spot - b.seat_spot);
    });

    return Array.from(ordersMap.values());
  });

  ngOnInit(): void {
    this.loadTickets();
  }

  loadTickets(): void {
    this.ticketService.getActiveTickets().subscribe({
      next: (response) => {
        if (response.success) {
          this.rawTickets.set(response.data);
        }
        this.isLoading.set(false);
      },
      error: (err) => {
        console.error('Błąd pobierania biletów:', err);
        this.errorMsg.set('Nie udało się załadować aktywnych biletów.');
        this.isLoading.set(false);
      }
    });
  }

  getRowLetter(rowNumber: number): string {
    return String.fromCharCode(64 + rowNumber);
  }
}
