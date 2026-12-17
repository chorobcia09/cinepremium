export interface ActiveTicket {
  reservation_id: number;
  order_id: number;
  movie_id: number;
  movie_title: string;
  movie_poster: string | null;
  movie_duration: number;
  show_start: string;
  show_end: string;
  seat_row: number;
  seat_spot: number;
  seat_type: 'STANDARD' | 'PREMIUM' | 'VIP' | 'Premium' | 'Normalny';
}

export interface ActiveTicketsResponse {
  success: boolean;
  data: ActiveTicket[];
}
