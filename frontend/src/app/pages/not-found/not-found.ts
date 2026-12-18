import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';
import { TPipe } from '../../core/i18n/t.pipe';

@Component({
  selector: 'app-not-found',
  imports: [RouterLink, TPipe],
  template: `
    <section class="min-h-[70vh] bg-accent-foreground text-white px-4 py-16 flex flex-col items-center gap-4 text-center">
      <h1 class="text-3xl font-black">{{ 'notFound.title' | t }}</h1>
      <p class="text-neutral-400">{{ 'notFound.text' | t }}</p>
      <a routerLink="/" class="text-red-400 underline">{{ 'common.backHome' | t }}</a>
    </section>
  `,
})
export class NotFound {}
