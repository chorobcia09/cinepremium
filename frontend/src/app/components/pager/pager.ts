import { Component, input, output } from '@angular/core';
import { TPipe } from '../../core/i18n/t.pipe';

/** Poprzednia / następna strona listy z API (meta Laravela). */
@Component({
  selector: 'app-pager',
  imports: [TPipe],
  template: `
    @if (last() > 1) {
      <nav class="flex items-center gap-3 text-sm" [attr.aria-label]="'pager.label' | t">
        <button type="button" class="btn-secondary !min-h-10 !py-2" [disabled]="page() <= 1" (click)="go.emit(page() - 1)">{{ 'pager.prev' | t }}</button>
        <span class="tabular-nums text-neutral-300" aria-live="polite">{{ 'pager.status' | t: { page: page(), last: last() } }}</span>
        <button type="button" class="btn-secondary !min-h-10 !py-2" [disabled]="page() >= last()" (click)="go.emit(page() + 1)">{{ 'pager.next' | t }}</button>
      </nav>
    }
  `,
})
export class Pager {
  page = input.required<number>();
  last = input.required<number>();
  go = output<number>();
}
