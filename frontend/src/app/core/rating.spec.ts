import { formatRating } from './rating';

describe('formatRating', () => {
  it('formatuje ocenę po polsku', () => {
    expect(formatRating(7)).toBe('7,0');
    expect(formatRating(8.4)).toBe('8,4');
  });
  it('ukrywa brak oceny', () => {
    expect(formatRating(0)).toBeNull();
    expect(formatRating(null)).toBeNull();
  });
});
