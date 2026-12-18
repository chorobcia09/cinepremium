import { Component, OnInit, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AdminHallsService, HallSummary } from '../../../services/admin-halls.service';
import { I18nService } from '../../../core/i18n/i18n.service';
import { TPipe } from '../../../core/i18n/t.pipe';
import { apiErrorMessage } from '../../../core/api-error';

/** Lista sal (FR-ADM-01). Sali nie można usunąć, więc są tylko „Edytuj” i „Nowa sala”. */
@Component({
  selector: 'app-hall-list',
  imports: [RouterLink, TPipe],
  template: `
    <section class="max-w-3xl flex flex-col gap-5" aria-labelledby="halls-title">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 id="halls-title" class="text-3xl font-black">{{ 'admin.halls.title' | t }}</h1>
          <p class="text-sm text-neutral-300 mt-1">{{ 'admin.halls.hint' | t }}</p>
        </div>
        <a routerLink="new" class="btn-primary">{{ 'admin.halls.new' | t }}</a>
      </div>
      @if (error()) {
        <p class="text-sm text-red-300" role="alert">{{ error() }}</p>
      } @else if (halls() === null) {
        <p class="text-sm text-neutral-300" role="status">{{ 'admin.loading' | t }}</p>
      } @else {
        <table class="w-full text-sm">
          <caption class="sr-only">{{ 'admin.halls.title' | t }}</caption>
          <thead class="text-left text-neutral-400 text-xs uppercase tracking-widest">
            <tr><th scope="col" class="py-2">{{ 'admin.halls.name' | t }}</th><th scope="col" class="py-2 text-right">{{ 'admin.halls.seats' | t }}</th><th scope="col" class="py-2"><span class="sr-only">{{ 'admin.actions' | t }}</span></th></tr>
          </thead>
          <tbody>
            @for (h of halls(); track h.id) {
              <tr class="border-t border-zinc-800">
                <td class="py-3 font-bold">{{ h.name }}</td>
                <td class="py-3 text-right tabular-nums">{{ h.seatCount }}</td>
                <td class="py-3 text-right"><a [routerLink]="[h.id]" class="btn-secondary !min-h-10 !py-2">{{ 'admin.edit' | t }}<span class="sr-only">: {{ h.name }}</span></a></td>
              </tr>
            }
          </tbody>
        </table>
      }
    </section>
  `,
})
export class HallList implements OnInit {
  private api = inject(AdminHallsService);
  private i18n = inject(I18nService);
  halls = signal<HallSummary[] | null>(null);
  error = signal<string | null>(null);

  async ngOnInit() {
    try {
      this.halls.set(await this.api.list());
    } catch (err) {
      this.error.set(apiErrorMessage(err, this.i18n.t('admin.loadError')));
    }
  }
}
