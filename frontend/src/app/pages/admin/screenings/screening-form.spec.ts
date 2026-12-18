import { addMinutes } from './screening-form';

describe('addMinutes', () => {
  it('liczy koniec seansu także przez północ', () => {
    expect(addMinutes('2026-12-20T18:00', 112)).toBe('2026-12-20T19:52');
    expect(addMinutes('2026-12-31T23:30', 92)).toBe('2027-01-01T01:02');
  });
});
