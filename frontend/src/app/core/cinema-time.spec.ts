import { cinemaInputToIso, isoToCinemaInput } from './cinema-time';

describe('cinema-time', () => {
  it('dokleja strefę kina z uwzględnieniem czasu letniego', () => {
    expect(cinemaInputToIso('2026-12-20T18:00')).toBe('2026-12-20T18:00:00+01:00');
    expect(cinemaInputToIso('2027-06-01T18:00')).toBe('2027-06-01T18:00:00+02:00');
  });

  it('zamienia czas z API na wartość pola w czasie kina', () => {
    expect(isoToCinemaInput('2027-06-01T16:00:00Z')).toBe('2027-06-01T18:00');
    expect(isoToCinemaInput('2026-12-18T19:00:00Z')).toBe('2026-12-18T20:00');
  });
});
