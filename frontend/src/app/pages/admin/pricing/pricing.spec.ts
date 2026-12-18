import { parsePrice } from './pricing';

describe('parsePrice', () => {
  it('przyjmuje przecinek i kropkę, odrzuca zero, ujemne i trzy miejsca po przecinku', () => {
    expect(parsePrice('27,5')).toBe(27.5);
    expect(parsePrice(' 99999.99 ')).toBe(99999.99);
    expect(parsePrice('0')).toBeNull();
    expect(parsePrice('-5')).toBeNull();
    expect(parsePrice('25,005')).toBeNull();
    expect(parsePrice('100000')).toBeNull();
    expect(parsePrice('abc')).toBeNull();
  });
});
