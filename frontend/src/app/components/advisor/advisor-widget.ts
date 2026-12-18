import { Component, ElementRef, computed, inject, signal, viewChild } from '@angular/core';
import { DatePipe, NgTemplateOutlet } from '@angular/common';
import { NavigationEnd, Router, RouterLink } from '@angular/router';
import { toSignal } from '@angular/core/rxjs-interop';
import { filter, map } from 'rxjs';
import { AdvisorError, AdvisorMessage, AdvisorService, Recommendation } from '../../services/advisor.service';
import { AuthService } from '../../services/auth-service';
import { I18nService } from '../../core/i18n/i18n.service';
import { TPipe } from '../../core/i18n/t.pipe';
import { toCinemaLocal } from '../../core/api.config';

export const MAX_MESSAGE = 1000;
const STORAGE_KEY = 'advisor_session';

interface StoredSession {
  sessionId: string;
  notice: string;
  greeting: string;
}

/** Ścieżki, na których pływający przycisk zasłaniałby przycisk zakupu albo nie ma sensu. */
const HIDDEN_ON = [/^\/show\//, /^\/checkout/, /^\/orders\/\d+\/payment-result/, /^\/(login|register|forgot-password|reset-password)/];

/**
 * Doradca filmowy AI (FR-AI-01…06): pływający widżet dla gości i klientów.
 * Na starcie pokazuje komunikat o rozmowie z AI (`notice`), odpowiedź przychodzi strumieniem SSE,
 * rekomendacje prowadzą do planu sali, a rozmowa wraca po odświeżeniu strony (sessionId w localStorage).
 */
@Component({
  selector: 'app-advisor-widget',
  imports: [DatePipe, NgTemplateOutlet, RouterLink, TPipe],
  templateUrl: './advisor-widget.html',
})
export class AdvisorWidget {
  private advisor = inject(AdvisorService);
  private auth = inject(AuthService);
  private router = inject(Router);
  private i18n = inject(I18nService);

  readonly maxLength = MAX_MESSAGE;

  open = signal(false);
  starting = signal(false);
  startFailed = signal(false);
  session = signal<StoredSession | null>(null);
  messages = signal<AdvisorMessage[]>([]);
  /** Odpowiedź w trakcie strumienia (osobno, żeby czytnik nie czytał każdego kawałka). */
  streaming = signal<AdvisorMessage | null>(null);
  sending = signal(false);
  resetting = signal(false);
  draft = signal('');
  error = signal<{ text: string; search: boolean } | null>(null);
  info = signal<string | null>(null);
  /** Treść dla czytnika ekranu po zakończeniu odpowiedzi. */
  announcement = signal('');

  private url = toSignal(
    this.router.events.pipe(
      filter((e) => e instanceof NavigationEnd),
      map((e) => (e as NavigationEnd).urlAfterRedirects),
    ),
    { initialValue: this.router.url },
  );

  visible = computed(() => !this.auth.hasRole('admin', 'entry_staff') && !HIDDEN_ON.some((r) => r.test(this.url())));
  tooLong = computed(() => this.draft().length > MAX_MESSAGE);
  canSend = computed(() => !!this.session() && !this.sending() && !this.tooLong() && this.draft().trim().length > 0);

  private launcher = viewChild<ElementRef<HTMLButtonElement>>('launcher');
  private input = viewChild<ElementRef<HTMLTextAreaElement>>('input');
  private log = viewChild<ElementRef<HTMLElement>>('log');

  local(iso: string): string {
    return toCinemaLocal(iso);
  }

  async toggle() {
    if (this.open()) {
      this.close();
      return;
    }
    this.open.set(true);
    if (!this.session()) await this.start();
    this.focusInput();
  }

  close() {
    this.open.set(false);
    setTimeout(() => this.launcher()?.nativeElement.focus());
  }

  onPanelKey(event: KeyboardEvent) {
    if (event.key === 'Escape') {
      event.stopPropagation();
      this.close();
    }
  }

  /** Odtwarza zapisaną rozmowę albo otwiera nową (POST /advisor/sessions). */
  async start() {
    this.starting.set(true);
    this.startFailed.set(false);
    try {
      const stored = readStored();
      const restored = stored ? await this.advisor.restore(stored.sessionId) : null;
      if (stored && restored) {
        this.session.set(stored);
        this.messages.set(restored.messages);
      } else {
        if (stored) this.info.set(this.i18n.t('advisor.expired'));
        await this.openNew();
      }
      this.scrollDown();
    } catch {
      this.startFailed.set(true);
    } finally {
      this.starting.set(false);
    }
  }

  private async openNew() {
    const s = await this.advisor.open();
    const stored = { sessionId: s.sessionId, notice: s.notice ?? '', greeting: s.greeting ?? '' };
    localStorage.setItem(STORAGE_KEY, JSON.stringify(stored));
    this.session.set(stored);
    this.messages.set(s.messages ?? []);
  }

  onInputKey(event: KeyboardEvent) {
    // Enter wysyła, Shift+Enter to nowa linia
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
      event.preventDefault();
      void this.send();
    }
  }

  async send() {
    const session = this.session();
    const text = this.draft().trim();
    if (!session || !this.canSend()) return;

    this.error.set(null);
    this.info.set(null);
    this.sending.set(true);
    this.draft.set('');
    const before = this.messages();
    this.messages.set([...before, { role: 'user', text }]);
    this.streaming.set({ role: 'assistant', text: '', recommendations: [] });
    this.scrollDown();

    try {
      await this.advisor.send(session.sessionId, text, {
        delta: (chunk) => {
          this.streaming.update((m) => (m ? { ...m, text: m.text + chunk } : m));
          this.scrollDown();
        },
        recommendations: (items) => {
          this.streaming.update((m) => (m ? { ...m, recommendations: items } : m));
          this.scrollDown();
        },
      });
      const answer = this.streaming();
      if (answer) {
        this.messages.update((list) => [...list, answer]);
        this.announcement.set(this.i18n.t('advisor.answered', { text: answer.text }));
      }
    } catch (err) {
      // wiadomość nie trafiła do historii: cofamy dymek i oddajemy tekst do poprawy lub ponownego wysłania
      this.messages.set(before);
      this.draft.set(text);
      await this.handleError(err);
    } finally {
      this.streaming.set(null);
      this.sending.set(false);
      this.focusInput();
    }
  }

  private async handleError(err: unknown) {
    const e = err instanceof AdvisorError ? err : new AdvisorError(0, '');
    if (e.status === 404) {
      localStorage.removeItem(STORAGE_KEY);
      this.info.set(this.i18n.t('advisor.expired'));
      await this.openNew().catch(() => this.startFailed.set(true));
      return;
    }
    const fallbackKey: Record<number, string> = {
      0: 'errors.network',
      409: 'advisor.busy',
      429: 'advisor.rateLimited',
      503: 'advisor.unavailable',
      200: 'advisor.unavailable',
    };
    const text = (e.status === 0 ? '' : e.message) || this.i18n.t(fallbackKey[e.status] ?? 'advisor.genericError');
    this.error.set({ text, search: e.fallbackSearch || e.status === 503 || e.status === 200 });
  }

  /** Reset rozmowy (FR-AI-06): historia znika, identyfikator zostaje. */
  async reset() {
    const session = this.session();
    if (!session || this.sending()) return;
    this.resetting.set(true);
    try {
      await this.advisor.reset(session.sessionId);
      this.messages.set([]);
      this.error.set(null);
      this.info.set(null);
    } catch {
      // wygasła rozmowa: po prostu zaczynamy nową
      localStorage.removeItem(STORAGE_KEY);
      await this.openNew().catch(() => this.startFailed.set(true));
    } finally {
      this.resetting.set(false);
      this.focusInput();
    }
  }

  /** „Wybierz miejsca”: zapis kliknięcia do KPI (FR-AI-05) i przejście do planu sali. */
  async pick(rec: Recommendation) {
    const session = this.session();
    if (session) void this.advisor.click(session.sessionId, rec.screeningId).catch(() => undefined);
    this.open.set(false);
    await this.router.navigate(['/show', rec.screeningId]);
  }

  private focusInput() {
    setTimeout(() => this.input()?.nativeElement.focus());
  }

  private scrollDown() {
    setTimeout(() => {
      const el = this.log()?.nativeElement;
      if (el) el.scrollTop = el.scrollHeight;
    });
  }
}

function readStored(): StoredSession | null {
  try {
    const raw = localStorage.getItem(STORAGE_KEY);
    const parsed = raw ? JSON.parse(raw) : null;
    return parsed?.sessionId ? parsed : null;
  } catch {
    return null;
  }
}
