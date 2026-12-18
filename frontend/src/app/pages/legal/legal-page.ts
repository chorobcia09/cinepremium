import { Component, computed, inject } from '@angular/core';
import { ActivatedRoute } from '@angular/router';
import pl from '../../core/i18n/pl.json';

/** Regulamin i Polityka prywatności (FR-AUTH-01, NFR-DAN-02). Rodzaj strony podaje `data.kind` trasy. */
@Component({
  selector: 'app-legal-page',
  template: `
    <article class="min-h-screen bg-accent-foreground text-white px-4 sm:px-7 lg:px-30 py-10">
      <div class="mx-auto max-w-3xl flex flex-col gap-5">
        <h1 class="text-3xl font-black">{{ title() }}</h1>
        <p class="text-sm text-amber-300">{{ legal.draft }}</p>
        <ol class="list-decimal pl-6 flex flex-col gap-3 text-neutral-200 leading-relaxed">
          @for (item of items(); track $index) {
            <li>{{ item }}</li>
          }
        </ol>
      </div>
    </article>
  `,
})
export class LegalPage {
  protected readonly legal = pl.legal;
  private kind = inject(ActivatedRoute).snapshot.data['kind'] as 'terms' | 'privacy';
  title = computed(() => (this.kind === 'terms' ? this.legal.termsTitle : this.legal.privacyTitle));
  items = computed(() => (this.kind === 'terms' ? this.legal.terms : this.legal.privacy));
}
