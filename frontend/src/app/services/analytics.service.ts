import { Injectable } from '@angular/core';
import { analyticsSession } from '../core/api.interceptor';
import { API_URL } from '../core/api.config';

/**
 * Zdarzenie „wizyta” (F41, FR-ADM-07). Front wysyła tylko `visit`; rejestrację, start zakupu, opłacenie
 * i zdarzenia doradcy AI zapisuje serwer (docs/api/frontend-contract.md, „Analityka i KPI”).
 * `fetch` z `keepalive`, żeby zdarzenie doszło także przy zamykaniu karty (sendBeacon nie wysyła nagłówków).
 */
@Injectable({ providedIn: 'root' })
export class AnalyticsService {
  recordVisit(durationSec: number): void {
    const body = JSON.stringify({ type: 'visit', durationSec: Math.min(86400, Math.max(0, Math.round(durationSec))) });
    try {
      void fetch(`${API_URL}/analytics/events`, {
        method: 'POST',
        keepalive: true,
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Analytics-Session': analyticsSession(),
        },
        body,
      }).catch(() => undefined);
    } catch {
      // analityka nigdy nie przerywa pracy użytkownika
    }
  }
}
