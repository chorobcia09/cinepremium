import { fileNameFrom } from './download';

describe('fileNameFrom', () => {
  it('reads plain and UTF-8 file names', () => {
    expect(fileNameFrom('attachment; filename="dane.json"')).toBe('dane.json');
    expect(fileNameFrom("attachment; filename*=UTF-8''dane%20klienta.pdf")).toBe('dane klienta.pdf');
    expect(fileNameFrom(null)).toBeNull();
  });
});
