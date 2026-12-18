import { plainLabel } from './labels';

describe('plainLabel', () => {
  it('zamienia podkreślenia na spacje', () => {
    expect(plainLabel('Obsługa_wejścia')).toBe('Obsługa wejścia');
    expect(plainLabel('Opłacone')).toBe('Opłacone');
    expect(plainLabel(null)).toBe('');
  });
});
