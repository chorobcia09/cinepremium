import { groupTickets } from './active-tickets.component';
import { ApiTicket } from '../../models/ticket.model';

function ticket(id: number, orderId: number, row: string, seat: number): ApiTicket {
  return {
    id, ticketCode: `TK-${id}`, qrContent: `CPTK1.TK-${id}`, status: 'active', statusLabel: 'Aktywny',
    orderId, orderNumber: `CP-${orderId}`,
    movie: { id: 1, title: 'Echo', posterUrl: null, durationMin: 100 }, hall: { id: 1, name: 'Sala 1' },
    startsAt: '2026-12-21T20:00:00Z', endsAt: '2026-12-21T21:40:00Z',
    seat: { id: id, rowLabel: row, seatNumber: seat, zoneCode: 'normal', zoneLabel: 'Normalna' },
  };
}

describe('groupTickets', () => {
  it('grupuje bilety po zamówieniu w kolejności z API i sortuje miejsca', () => {
    const groups = groupTickets([ticket(1, 7, 'B', 2), ticket(2, 5, 'A', 1), ticket(3, 7, 'A', 9), ticket(4, 7, 'B', 1)]);
    expect(groups.map((g) => g.orderId)).toEqual([7, 5]);
    expect(groups[0].seats.map((s) => `${s.rowLabel}${s.seatNumber}`)).toEqual(['A9', 'B1', 'B2']);
    expect(groups[0].showStart).toBe('2026-12-21T21:00:00');
  });
});
