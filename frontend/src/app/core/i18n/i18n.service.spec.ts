import { TestBed } from '@angular/core/testing';
import { I18nService } from './i18n.service';

describe('I18nService', () => {
  it('returns texts by dotted key and the key itself when missing', () => {
    const i18n = TestBed.inject(I18nService);
    expect(i18n.t('nav.login')).toBe('Zaloguj się');
    expect(i18n.t('nope.missing')).toBe('nope.missing');
  });
});
