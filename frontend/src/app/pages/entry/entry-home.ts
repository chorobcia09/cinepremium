import { Component, OnInit, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { RouterLink } from '@angular/router';
import { EntryScreening, EntryService } from '../../services/entry.service';
import { TPipe } from '../../core/i18n/t.pipe';
import { I18nService } from '../../core/i18n/i18n.service';
import { apiErrorMessage } from '../../core/api-error';
import { toCinemaLocal } from '../../core/api.config';

/** Panel obsługi wejścia (FR-TCK-09): wybór dzisiejszego seansu, na który bileter wpuszcza widzów. */
@Component({
  selector: 'app-entry-home',
  imports: [DatePipe, RouterLink, TPipe],
  template: `
    <section class="min-h-[70vh] bg-accent-foreground text-white px-4 py-8 flex flex-col items-center" aria-labelledby="entry-title">
      <div class="w-full max-w-xl flex flex-col gap-6">
        <div class="flex items-end justify-between gap-3">
          <div>
            <h1 id="entry-title" class="text-4xl font-black">{{ 'entry.today' | t }}</h1>
            <p class="text-sm text-neutral-300 mt-1">{{ 'entry.todayHint' | t }}</p>
          </div>
          <button type="button" class="btn-secondary" (click)="load()">{{ 'entry.refresh' | t }}</button>
        </div>

        @if (error()) {
          <p class="text-sm text-red-300 bg-red-950/30 border border-red-900 rounded-lg p-4" role="alert">{{ error() }}</p>
        } @else if (screenings() === null) {
          <p class="text-sm text-neutral-300" role="status">{{ 'entry.loading' | t }}</p>
        } @else {
          <ul class="flex flex-col gap-3">
            @for (s of screenings(); track s.id) {
              <li>
                <a [routerLink]="['/entry', s.id]"
                   class="flex items-center gap-4 rounded-2xl border border-zinc-800 bg-[#161010] p-4 min-h-16 hover:border-red-500/60 focus-visible:border-red-500"
                   [class.opacity-60]="isEnded(s)">
                  <span class="text-2xl font-black tabular-nums w-20 shrink-0">{{ local(s.startsAt) | date: 'HH:mm' }}</span>
                  <span class="flex flex-col">
                    <span class="font-bold">{{ s.movieTitle }}</span>
                    <span class="text-sm text-neutral-300">
                      {{ s.hall.name }}
                      @if (isEnded(s)) { · {{ 'entry.ended' | t }} }
                    </span>
                  </span>
                </a>
              </li>
            } @empty {
              <li class="text-neutral-300">{{ 'entry.none' | t }}</li>
            }
          </ul>
        }
      </div>
    </section>
  `,
})
export class EntryHome implements OnInit {
  private entry = inject(EntryService);
  private i18n = inject(I18nService);

  screenings = signal<EntryScreening[] | null>(null);
  error = signal<string | null>(null);

  ngOnInit() {
    void this.load();
  }

  async load() {
    this.error.set(null);
    this.screenings.set(null);
    try {
      this.screenings.set(await this.entry.todayScreenings());
    } catch (err) {
      this.error.set(apiErrorMessage(err, this.i18n.t('entry.loadError')));
    }
  }

  local(iso: string) {
    return toCinemaLocal(iso);
  }

  isEnded(s: EntryScreening) {
    return new Date(s.endsAt).getTime() < Date.now();
  }
}
