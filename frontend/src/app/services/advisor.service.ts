import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpHeaders } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
import { API_URL } from '../core/api.config';
import { analyticsSession } from '../core/api.interceptor';
import { SseParser } from '../core/sse';

export interface Recommendation {
  screeningId: number;
  title: string;
  hallName: string;
  startsAt: string;
  reason: string;
}

export interface AdvisorMessage {
  role: 'user' | 'assistant';
  text: string;
  createdAt?: string;
  recommendations?: Recommendation[];
}

export interface AdvisorSession {
  sessionId: string;
  expiresAt: string;
  notice?: string;
  greeting?: string;
  messages: AdvisorMessage[];
}

export interface StreamHandlers {
  delta(text: string): void;
  recommendations(items: Recommendation[]): void;
}

/** Błąd rozmowy: kod HTTP (0 = sieć, 200 = zdarzenie `error` w strumieniu) i komunikat z API. */
export class AdvisorError extends Error {
  constructor(
    readonly status: number,
    message: string,
    readonly fallbackSearch = false,
  ) {
    super(message);
  }
}

// błędy czatu pokazujemy w oknie czatu, nie w rogu ekranu
const SILENT = { headers: new HttpHeaders({ 'X-Silent-Errors': '1' }) };

/** Doradca filmowy AI (FR-AI-01…06, docs/api/frontend-contract.md „Doradca AI”). Publiczny, bez tokenu. */
@Injectable({ providedIn: 'root' })
export class AdvisorService {
  private http = inject(HttpClient);

  /** POST /advisor/sessions: nowa rozmowa z komunikatem o AI (`notice`) i powitaniem. */
  async open(): Promise<AdvisorSession> {
    const res = await firstValueFrom(
      this.http.post<{ data: AdvisorSession }>(`${API_URL}/advisor/sessions`, {}, SILENT),
    );
    return res.data;
  }

  /** GET /advisor/sessions/{id}: odtworzenie po odświeżeniu; `null`, gdy rozmowa wygasła (404). */
  async restore(sessionId: string): Promise<AdvisorSession | null> {
    try {
      const res = await firstValueFrom(
        this.http.get<{ data: AdvisorSession }>(`${API_URL}/advisor/sessions/${sessionId}`, SILENT),
      );
      return res.data;
    } catch (err) {
      if ((err as { status?: number }).status === 404) return null;
      throw err;
    }
  }

  /** DELETE /advisor/sessions/{id}: czyści historię, identyfikator zostaje ważny (FR-AI-06). */
  async reset(sessionId: string): Promise<void> {
    await firstValueFrom(this.http.delete(`${API_URL}/advisor/sessions/${sessionId}`, SILENT));
  }

  /** POST /advisor/sessions/{id}/clicks: kliknięcie rekomendacji do KPI; błąd nie blokuje przejścia. */
  async click(sessionId: string, screeningId: number): Promise<void> {
    await firstValueFrom(
      this.http.post(`${API_URL}/advisor/sessions/${sessionId}/clicks`, { screeningId }, SILENT),
    );
  }

  /**
   * POST /advisor/sessions/{id}/messages jako strumień SSE (fetch + getReader, bo EventSource nie robi POST).
   * Kończy się po `done`; rzuca AdvisorError przy błędzie sprzed strumienia (404, 409, 422, 429, 503) i przy `error`.
   */
  async send(
    sessionId: string,
    message: string,
    on: StreamHandlers,
    signal?: AbortSignal,
  ): Promise<void> {
    let res: Response;
    try {
      res = await fetch(`${API_URL}/advisor/sessions/${sessionId}/messages`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'text/event-stream',
          'X-Analytics-Session': analyticsSession(),
        },
        body: JSON.stringify({ message }),
        signal,
      });
    } catch (err) {
      if ((err as Error).name === 'AbortError') throw err;
      throw new AdvisorError(0, '');
    }

    if (!res.ok || !res.body) {
      const body = await res.json().catch(() => ({}));
      throw new AdvisorError(res.status, body?.message ?? '', !!body?.fallback);
    }

    const reader = res.body.getReader();
    const decoder = new TextDecoder();
    const parser = new SseParser();
    try {
      await readEvents();
    } finally {
      reader.cancel().catch(() => undefined);
    }

    async function readEvents() {
      for (;;) {
        const { value, done } = await reader.read();
        const events = done ? parser.flush() : parser.push(decoder.decode(value, { stream: true }));
        for (const ev of events) {
          const data = safeJson(ev.data);
          if (ev.event === 'delta') on.delta(data?.text ?? '');
          else if (ev.event === 'recommendations') on.recommendations(data?.items ?? []);
          else if (ev.event === 'error') throw new AdvisorError(200, data?.message ?? '', true);
          else if (ev.event === 'done') return;
        }
        if (done) return;
      }
    }
  }
}

function safeJson(text: string): any {
  try {
    return JSON.parse(text);
  } catch {
    return null;
  }
}
