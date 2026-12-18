import { Injectable } from '@angular/core';
import pl from './pl.json';

type Dict = { [key: string]: string | Dict };

/**
 * Teksty interfejsu w plikach tłumaczeń (NFR-UZY-08). Na razie jeden język (pl).
 * Klucze z kropkami: `t('auth.loginTitle')`, parametry jako `{nazwa}`.
 */
@Injectable({ providedIn: 'root' })
export class I18nService {
  private readonly dict = pl as unknown as Dict;

  t(key: string, params?: Record<string, string | number>): string {
    let node: string | Dict | undefined = this.dict;
    for (const part of key.split('.')) {
      node = typeof node === 'object' ? node[part] : undefined;
    }
    if (typeof node !== 'string') return key;
    if (!params) return node;
    return node.replace(/\{(\w+)\}/g, (match, name: string) => (name in params ? String(params[name]) : match));
  }
}
