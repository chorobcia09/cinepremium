import { Component, inject } from '@angular/core';
import { LoadingService } from '../../core/loading.service';
import { TPipe } from '../../core/i18n/t.pipe';

/** Pasek u góry ekranu przy operacjach dłuższych niż 300 ms (NFR-UZY-05). */
@Component({
  selector: 'app-loading-bar',
  imports: [TPipe],
  styles: `
    @keyframes slide {
      from { transform: translateX(-100%); }
      to { transform: translateX(250%); }
    }
    .bar { animation: slide 1.1s ease-in-out infinite; }
    @media (prefers-reduced-motion: reduce) { .bar { animation: none; width: 100%; } }
  `,
  template: `
    @if (loading.visible()) {
      <div class="fixed top-0 inset-x-0 z-[110] h-1 overflow-hidden bg-red-950" role="progressbar" [attr.aria-label]="'common.loading' | t">
        <div class="bar h-full w-2/5 bg-red-500"></div>
      </div>
    }
  `,
})
export class LoadingBar {
  protected loading = inject(LoadingService);
}
