import { formatDuration, formatPercent, parseAmount, periodDays } from './kpi-format';

describe('kpi-format', () => {
  it('formatuje procenty', () => {
    expect(formatPercent(0.25)).toBe('25%');
    expect(formatPercent(1 / 3)).toBe('33,3%');
    expect(formatPercent(0)).toBe('0%');
  });

  it('formatuje czas zakupu', () => {
    expect(formatDuration(3.8)).toBe('3,8 s');
    expect(formatDuration(150)).toBe('2 min 30 s');
    expect(formatDuration(120)).toBe('2 min');
    expect(formatDuration(3900)).toBe('1 h 5 min');
  });

  it('liczy dni okresu włącznie', () => {
    expect(periodDays('2027-03-01', '2027-03-10')).toBe(10);
    expect(periodDays('2027-03-01', '2027-03-01')).toBe(1);
    expect(periodDays('2027-03-02', '2027-03-01')).toBe(0);
  });

  it('parsuje kwotę z raportu kasowego', () => {
    expect(parseAmount('3600,5')).toBe('3600.50');
    expect(parseAmount('0')).toBe('0.00');
    expect(parseAmount('12 000')).toBe('12000.00');
    expect(parseAmount('-5')).toBeNull();
    expect(parseAmount('1,234')).toBeNull();
    expect(parseAmount('')).toBeNull();
  });
});
