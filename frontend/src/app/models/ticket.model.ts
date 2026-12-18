/** Bilet z GET /tickets (docs/api/frontend-contract.md). Czasy w UTC (ISO 8601). */
export interface ApiTicket {
  id: number;
  ticketCode: string;
  qrContent: string;
  status: 'active' | 'used' | 'expired' | 'cancelled';
  statusLabel: string;
  orderId: number;
  orderNumber: string;
  movie: { id: number; title: string; posterUrl: string | null; durationMin: number };
  hall: { id: number; name: string };
  startsAt: string;
  endsAt: string;
  seat: { id: number; rowLabel: string; seatNumber: number; zoneCode: string; zoneLabel: string };
}

export interface TicketsResponse {
  data: ApiTicket[];
}
