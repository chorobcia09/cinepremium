import { TestBed } from '@angular/core/testing';
import { HttpTestingController } from '@angular/common/http/testing';
import { Orders, formatCountdown } from './orders';
import { Order } from '../../services/booking.service';
import { testProviders } from '../../testing/test-providers';

function order(over: Partial<Order> = {}): Order {
  return {
    id: 3, orderNumber: 'CP-261218-AAAAAA', status: 'paid', statusLabel: 'Opłacone',
    createdAt: '2026-12-18T15:00:00Z', expiresAt: '2026-12-18T15:17:00Z', paymentDeadline: '2026-12-18T15:15:00Z',
    amountPln: '100.00', refundStatus: null, refundStatusLabel: null,
    screening: { id: 50, startsAt: '2026-12-21T20:00:00Z', endsAt: '2026-12-21T21:52:00Z', status: 'scheduled', statusLabel: 'Zaplanowany',
      hall: { id: 3, name: 'Sala 3 – VIP' }, movie: { id: 2, title: 'Ostatni kurs', posterUrl: null, durationMin: 112 } },
    seats: [{ reservationId: 4, seatId: 221, rowLabel: 'A', seatNumber: 1, zoneCode: 'vip', zoneLabel: 'VIP', unitPricePln: '50.00' }],
    actions: [{ code: 'cancel', label: 'anuluj' }, { code: 'download_tickets', label: 'pobierz bilety' }],
    ...over,
  };
}

const tick = () => new Promise((r) => setTimeout(r));

describe('Orders', () => {
  it('formatuje odliczanie jako m:ss', () => {
    expect(formatCountdown(14 * 60_000 + 5_000)).toBe('14:05');
    expect(formatCountdown(-1000)).toBe('0:00');
  });

  it('pokazuje przyciski z pola actions i anuluje po potwierdzeniu', async () => {
    TestBed.configureTestingModule({ providers: testProviders });
    const fixture = TestBed.createComponent(Orders);
    const http = TestBed.inject(HttpTestingController);
    fixture.detectChanges();
    http.expectOne((r) => r.url.endsWith('/orders')).flush({ data: [order()] });
    await tick();
    fixture.detectChanges();

    const el: HTMLElement = fixture.nativeElement;
    const labels = () => [...el.querySelectorAll('button')].map((b) => b.textContent!.trim());
    expect(labels()).toEqual(['Pobierz bilety (PDF)', 'Wyślij bilety ponownie e-mailem', 'Anuluj zamówienie']);
    expect(el.textContent).not.toContain('Ponów płatność');

    [...el.querySelectorAll('button')].find((b) => b.textContent!.includes('Anuluj'))!.click();
    fixture.detectChanges();
    expect(el.textContent).toContain('pieniądze wrócą');

    [...el.querySelectorAll('button')].find((b) => b.textContent!.includes('Tak, anuluj'))!.click();
    const req = http.expectOne((r) => r.url.endsWith('/orders/3/cancel'));
    expect(req.request.method).toBe('POST');
    req.flush({ data: { orderNumber: 'CP-261218-AAAAAA', status: 'cancelled_refund_ordered', statusLabel: 'Anulowane (Zwrot zlecony)' } });
    await tick();
    http.expectOne((r) => r.url.endsWith('/orders')).flush({
      data: [order({ status: 'cancelled_refund_ordered', statusLabel: 'Anulowane (Zwrot zlecony)', refundStatus: 'ordered', refundStatusLabel: 'Zlecony', actions: [] })],
    });
    await tick();
    fixture.detectChanges();
    expect(el.textContent).toContain('Anulowane (Zwrot zlecony)');
    expect(el.textContent).not.toContain('Zwrot: Zlecony'); // status już mówi o zwrocie, bez dubla
    expect(el.querySelectorAll('button').length).toBe(0);
  });

  it('przy zamówieniu oczekującym pokazuje ponowienie płatności i czas', async () => {
    TestBed.configureTestingModule({ providers: testProviders });
    const fixture = TestBed.createComponent(Orders);
    const http = TestBed.inject(HttpTestingController);
    fixture.detectChanges();
    const deadline = new Date(Date.now() + 10 * 60_000).toISOString();
    http.expectOne((r) => r.url.endsWith('/orders')).flush({
      data: [order({ status: 'pending_payment', statusLabel: 'Oczekujące na płatność', paymentDeadline: deadline,
        actions: [{ code: 'retry_payment', label: 'ponów płatność' }, { code: 'cancel', label: 'anuluj' }] })],
    });
    await tick();
    fixture.detectChanges();
    const text = fixture.nativeElement.textContent;
    expect(text).toContain('Ponów płatność');
    expect(text).toMatch(/Na płatność zostało (9:5\d|10:0\d)/);
  });
});
