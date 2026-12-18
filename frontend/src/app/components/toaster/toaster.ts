import { Component, inject } from '@angular/core';
import { NotificationService } from '../../core/notification.service';
import { TPipe } from '../../core/i18n/t.pipe';

/** Komunikaty w prawym dolnym rogu. Czytnik ekranu ogłasza je przez region `aria-live`. */
@Component({
  selector: 'app-toaster',
  imports: [TPipe],
  template: `
    <div class="fixed bottom-4 right-4 left-4 sm:left-auto z-[100] flex flex-col gap-2 sm:w-96" aria-live="polite" role="status">
      @for (toast of notify.toasts(); track toast.id) {
        <div
          class="flex items-start gap-3 rounded-xl border px-4 py-3 text-sm shadow-2xl backdrop-blur"
          [class]="
            toast.kind === 'error'
              ? 'bg-red-950/95 border-red-800 text-red-50'
              : toast.kind === 'success'
                ? 'bg-emerald-950/95 border-emerald-800 text-emerald-50'
                : 'bg-zinc-900/95 border-zinc-700 text-zinc-50'
          "
        >
          <p class="flex-1">{{ toast.text }}</p>
          <button
            type="button"
            (click)="notify.dismiss(toast.id)"
            class="min-w-6 min-h-6 rounded text-current/80 hover:text-current focus-visible:outline-2 focus-visible:outline-white"
            [attr.aria-label]="'common.close' | t"
          >
            ✕
          </button>
        </div>
      }
    </div>
  `,
})
export class Toaster {
  protected notify = inject(NotificationService);
}
