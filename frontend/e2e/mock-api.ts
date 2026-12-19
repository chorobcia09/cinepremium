import { Page, Route, expect } from '@playwright/test';

/** Atrapa API dla testów E2E: kształty jak w docs/api/frontend-contract.md, stan w pamięci jednego testu. */
export const API = 'http://localhost:8000/api';

const inDays = (d: number, h = 18) => {
  const t = new Date();
  t.setUTCDate(t.getUTCDate() + d);
  t.setUTCHours(h, 0, 0, 0);
  return t.toISOString().replace('.000', '');
};

const img = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==';
export const MOVIE = {
  id: 1, title: 'Echo nad Wisłą', description: 'Dramat o rodzinie znad Wisły.', genre: 'Dramat', durationMin: 128,
  rating: 8.1, releaseDate: '2026-12-01', posterUrl: img, bannerUrl: img, featuredImageUrl: img, trailerUrl: 'https://example.com/trailer',
};
const MOVIE2 = { ...MOVIE, id: 2, title: 'Kometa', genre: 'Sci-Fi', durationMin: 133, rating: 7.4 };
const HALL = { id: 1, name: 'Sala 1 – Główna' };
export const SCREENING = {
  id: 7, movieId: 1, startsAt: inDays(2), endsAt: inDays(2, 20), status: 'scheduled', statusLabel: 'Zaplanowany', bookable: true, hall: HALL,
};

const zones = [
  { code: 'normal', label: 'Normalny', pricePln: '25.00' },
  { code: 'vip', label: 'VIP', pricePln: '40.00' },
];
const seats = ['A', 'B', 'C'].flatMap((row, r) =>
  [1, 2, 3, 4, 5].map((n) => ({
    id: r * 10 + n, rowLabel: row, seatNumber: n, gridRow: r + 1, gridColumn: n,
    zoneCode: row === 'C' ? 'vip' : 'normal', zoneLabel: row === 'C' ? 'VIP' : 'Normalny', pricePln: row === 'C' ? '40.00' : '25.00',
    availability: row === 'A' && n === 1 ? 'taken' : 'free', availabilityLabel: row === 'A' && n === 1 ? 'zajęte' : 'wolne',
  })),
);

export type Role = 'client' | 'entry_staff' | 'admin';
const users: Record<string, { id: number; firstName: string; lastName: string; role: Role; roleLabel: string }> = {
  'klient@test.pl': { id: 3, firstName: 'Kasia', lastName: 'Klient', role: 'client', roleLabel: 'Klient' },
  'bileter@test.pl': { id: 2, firstName: 'Bartek', lastName: 'Bileter', role: 'entry_staff', roleLabel: 'Obsługa wejścia' },
  'admin@test.pl': { id: 1, firstName: 'Adam', lastName: 'Administrator', role: 'admin', roleLabel: 'Administrator' },
};
const userData = (email: string) => ({ ...users[email], email, emailVerified: true, isActive: true });

function order(status: 'pending_payment' | 'paid', seatIds: number[]) {
  const chosen = seats.filter((s) => seatIds.includes(s.id));
  return {
    id: 101, orderNumber: 'CP-E2E-0001', status, statusLabel: status === 'paid' ? 'Opłacone' : 'Oczekujące na płatność',
    createdAt: inDays(0, 10), expiresAt: inDays(0, 11), paymentDeadline: inDays(0, 11),
    amountPln: chosen.reduce((a, s) => a + Number(s.pricePln), 0).toFixed(2),
    screening: { ...SCREENING, movie: MOVIE },
    seats: chosen.map((s) => ({ reservationId: s.id, seatId: s.id, rowLabel: s.rowLabel, seatNumber: s.seatNumber, zoneCode: s.zoneCode, zoneLabel: s.zoneLabel, unitPricePln: s.pricePln, reservationStatus: 'reserved' })),
    refundStatus: null, refundStatusLabel: null,
    actions: status === 'paid' ? [{ code: 'download_tickets', label: 'pobierz bilety' }, { code: 'cancel', label: 'anuluj' }] : [{ code: 'cancel', label: 'anuluj' }],
  };
}

const paged = <T>(data: T[]) => ({ data, links: {}, meta: { current_page: 1, last_page: 1, total: data.length, per_page: 25 } });

/** Zapisane w teście żądania modyfikujące (metoda + ścieżka + body). */
/** Sala w odpowiedzi /admin/halls/{id}; miejsce A1 ma rezerwację na przyszły seans. */
function hallFrom(seats: { rowLabel: string; seatNumber: number; gridRow: number; gridColumn: number; zoneCode: string; poolStatus: string }[]) {
  return {
    ...HALL,
    seatCount: seats.length,
    gridRows: Math.max(...seats.map((s) => s.gridRow)),
    gridColumns: Math.max(...seats.map((s) => s.gridColumn)),
    seats: seats.map((s, i) => ({ ...s, id: i + 1, zoneLabel: s.zoneCode, poolStatusLabel: s.poolStatus, locked: s.rowLabel === 'A' && s.seatNumber === 1 })),
  };
}

export interface ApiLog {
  writes: { method: string; path: string; body: unknown }[];
}

export async function mockApi(page: Page): Promise<ApiLog> {
  const log: ApiLog = { writes: [] };
  let placed: number[] = [];
  let paid = false;
  let hall = hallFrom(
    Array.from({ length: 4 * 6 }, (_, i) => ({ rowLabel: 'ABCD'[Math.floor(i / 6)], seatNumber: (i % 6) + 1, gridRow: Math.floor(i / 6) + 1, gridColumn: (i % 6) + 1, zoneCode: 'normal', poolStatus: 'online' })),
  );
  const reports: { date: string; ticketCount: number; revenuePln: string; enteredById: number }[] = [];

  await page.route(/https:\/\/(www\.youtube|img\.youtube|placehold)/, (r) => r.abort());
  await page.route(`${API}/**`, async (route: Route) => {
    const req = route.request();
    const url = new URL(req.url());
    const path = url.pathname.replace('/api', '');
    const method = req.method();
    const body = req.postData() ? JSON.parse(req.postData()!) : null;
    const json = (status: number, data: unknown) =>
      route.fulfill({ status, contentType: 'application/json', headers: { 'Access-Control-Allow-Origin': '*' }, body: JSON.stringify(data) });
    if (method === 'OPTIONS') {
      return route.fulfill({ status: 204, headers: { 'Access-Control-Allow-Origin': '*', 'Access-Control-Allow-Headers': '*', 'Access-Control-Allow-Methods': '*' } });
    }
    if (method !== 'GET') log.writes.push({ method, path, body });

    // publiczne
    if (path === '/home') return json(200, { data: { featured: MOVIE, nowPlaying: [MOVIE2], upcoming: [] } });
    if (path === '/movies') return json(200, { data: [MOVIE, MOVIE2].filter((m) => m.title.toLowerCase().includes((url.searchParams.get('search') ?? '').toLowerCase())) });
    if (/^\/movies\/\d+$/.test(path)) return json(200, { data: Number(path.split('/')[2]) === 2 ? MOVIE2 : MOVIE });
    if (/^\/movies\/\d+\/screenings$/.test(path)) return json(200, { data: [SCREENING], meta: { message: null } });
    if (path === `/screenings/${SCREENING.id}`) return json(200, { data: { ...SCREENING, movie: MOVIE } });
    if (path === `/screenings/${SCREENING.id}/seats`) {
      return json(200, { data: { screening: SCREENING, hall: HALL, bookable: true, gridRows: 3, gridColumns: 5, zones, seats } });
    }
    if (path === '/analytics/events') return route.fulfill({ status: 204, headers: { 'Access-Control-Allow-Origin': '*' } });
    if (path.startsWith('/advisor')) return json(503, { message: 'Doradca chwilowo niedostępny.' });

    // konto
    if (path === '/auth/login') {
      if (!users[body.email] || body.password !== 'Haslo1234') return json(401, { message: 'Niepoprawne dane logowania.' });
      return json(200, { data: { accessToken: `e2e|${body.email}`, tokenType: 'Bearer', expiresAt: inDays(1), user: userData(body.email) } });
    }
    const token = (await req.headerValue('authorization'))?.replace('Bearer e2e|', '');
    if (!token || !users[token]) return json(401, { message: 'Brak autoryzacji.' });
    if (path === '/auth/logout') return json(200, { message: 'Pomyślnie wylogowano' });
    if (path === '/me') return json(200, { data: userData(token) });

    // klient
    if (path === '/orders' && method === 'POST') {
      placed = body.seatIds;
      return json(201, { data: { order: order('pending_payment', placed), paymentUrl: 'http://localhost:4300/orders/101/payment-result', paymentError: null } });
    }
    if (path === '/orders/101') {
      paid = true;
      return json(200, { data: order('paid', placed.length ? placed : [2]) });
    }
    if (path === '/orders') return json(200, { data: paid ? [order('paid', placed)] : [] });
    if (path === '/tickets') return json(200, paged([]));

    // obsługa wejścia
    if (path === '/entry/screenings') return json(200, { data: [{ id: SCREENING.id, movieTitle: MOVIE.title, hall: HALL, startsAt: SCREENING.startsAt, endsAt: SCREENING.endsAt }] });
    if (path === '/entry/verify' || path === '/entry/admit') {
      const ok = String(body.code).replace(/[\s-]/g, '').toUpperCase().endsWith('TKABCDE12345');
      return json(200, {
        data: ok
          ? { result: 'valid', label: 'Ważny – wpuść na salę', ticketCode: 'TK-ABCDE-12345', seat: { rowLabel: 'B', seatNumber: 3, zoneCode: 'normal', zoneLabel: 'Normalny' }, scannedAt: null }
          : { result: 'invalid', label: 'Nieważny lub na inny seans', scannedAt: null },
      });
    }

    // administrator
    if (path === '/admin/kpi') {
      return json(200, { data: {
        period: { from: url.searchParams.get('from'), to: url.searchParams.get('to') },
        onlineShare: { value: reports.length ? 0.25 : null, noData: !reports.length, display: reports.length ? null : 'brak danych', details: { onlineTickets: 3, boxOfficeTickets: 9, reportDays: reports.length } },
        conversion: { value: 0.5, noData: false, display: null, details: { paidSessions: 4, visitSessions: 8 } },
        averagePurchaseTimeSec: { value: 150, noData: false, display: null },
        averageTicketPricePln: { value: '27.50', noData: false, display: null, details: { onlineTickets: 4 } },
        advisorEffectiveness: { value: 0.25, noData: false, display: null, details: { clicks: 2, opens: 8 } },
      } });
    }
    if (path === '/admin/box-office-reports') return json(200, { data: reports });
    if (path.startsWith('/admin/box-office-reports/') && method === 'PUT') {
      const r = { date: path.split('/').pop()!, ...body, enteredById: 1 };
      reports.unshift(r);
      return json(201, { data: r });
    }
    if (path === '/admin/movies' && method === 'GET') return json(200, paged([MOVIE, MOVIE2].map((m) => ({ ...m, isActive: true, screeningCount: 1 }))));
    if (path === '/admin/movies' && method === 'POST') return json(201, { data: { ...body, id: 3, isActive: true, screeningCount: 0 } });
    if (path === '/admin/halls' && method === 'GET') return json(200, { data: [{ ...HALL, seatCount: hall.seats.length }] });
    if (path === `/admin/halls/${HALL.id}` && method === 'GET') return json(200, { data: hall });
    if (path === `/admin/halls/${HALL.id}/seats` && method === 'PUT') {
      hall = hallFrom(body.seats);
      return json(200, { data: hall });
    }
    if (path === '/admin/staff') return json(200, { data: Object.keys(users).filter((e) => users[e].role !== 'client').map(userData) });

    return json(404, { message: `Atrapa E2E nie zna ${method} ${path}` });
  });
  return log;
}

/** Logowanie przez formularz. */
export async function login(page: Page, email: string) {
  await page.goto('/login');
  await page.getByLabel('E-mail').fill(email);
  await page.getByLabel('Hasło', { exact: true }).fill('Haslo1234');
  await page.getByRole('button', { name: 'Zaloguj się' }).last().click();
  // czekamy, aż sesja się zapisze i nastąpi przekierowanie, zanim test przejdzie dalej
  await expect(page).not.toHaveURL(/\/login/);
}
