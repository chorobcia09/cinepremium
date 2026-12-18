import { Injectable, computed, signal } from '@angular/core';

/**
 * Liczy trwające żądania do API. Wskaźnik pokazujemy dopiero, gdy operacja trwa ponad 300 ms (NFR-UZY-05),
 * żeby szybkie odpowiedzi nie migały paskiem.
 */
@Injectable({ providedIn: 'root' })
export class LoadingService {
  static readonly DELAY_MS = 300;

  private pending = signal(0);
  private delayed = signal(false);
  private timer: ReturnType<typeof setTimeout> | null = null;

  readonly visible = computed(() => this.pending() > 0 && this.delayed());

  start(): void {
    this.pending.update((n) => n + 1);
    if (this.pending() === 1) {
      this.timer = setTimeout(() => this.delayed.set(true), LoadingService.DELAY_MS);
    }
  }

  stop(): void {
    this.pending.update((n) => Math.max(0, n - 1));
    if (this.pending() === 0) {
      if (this.timer) clearTimeout(this.timer);
      this.timer = null;
      this.delayed.set(false);
    }
  }
}
