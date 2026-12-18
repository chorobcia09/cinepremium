import { Injectable, signal } from '@angular/core';

export interface Toast {
  id: number;
  kind: 'error' | 'success' | 'info';
  text: string;
}

/** Krótkie komunikaty w rogu ekranu (toast). Znikają po kilku sekundach. */
@Injectable({ providedIn: 'root' })
export class NotificationService {
  readonly toasts = signal<Toast[]>([]);
  private nextId = 1;

  show(text: string, kind: Toast['kind'] = 'info', timeoutMs = 6000): void {
    // ten sam komunikat dwa razy naraz (np. kilka żądań bez sieci) pokazujemy raz
    if (this.toasts().some((t) => t.text === text)) return;
    const toast: Toast = { id: this.nextId++, kind, text };
    this.toasts.update((list) => [...list, toast]);
    setTimeout(() => this.dismiss(toast.id), timeoutMs);
  }

  error(text: string): void {
    this.show(text, 'error', 8000);
  }

  success(text: string): void {
    this.show(text, 'success');
  }

  dismiss(id: number): void {
    this.toasts.update((list) => list.filter((t) => t.id !== id));
  }
}
