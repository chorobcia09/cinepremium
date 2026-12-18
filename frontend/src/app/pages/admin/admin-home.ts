import { Component } from '@angular/core';
import { TPipe } from '../../core/i18n/t.pipe';

/** Panel administratora (FR-ADM-01…08). Zawartość dojdzie w etapie 6. */
@Component({
  selector: 'app-admin-home',
  imports: [TPipe],
  template: `
    <section class="min-h-[70vh] bg-accent-foreground text-white px-4 py-16 flex flex-col items-center gap-3">
      <h1 class="text-3xl font-black">{{ 'admin.title' | t }}</h1>
      <p class="text-neutral-400">{{ 'admin.placeholder' | t }}</p>
    </section>
  `,
})
export class AdminHome {}
