import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AdminHallsService, PricingZone } from '../../../services/admin-halls.service';
import { NotificationService } from '../../../core/notification.service';
import { I18nService } from '../../../core/i18n/i18n.service';
import { TPipe } from '../../../core/i18n/t.pipe';
import { apiErrorMessage, apiFieldErrors } from '../../../core/api-error';

/** Ceny 0,01–99 999,99 zł z najwyżej dwoma miejscami po przecinku (jak walidacja backendu). */
export function parsePrice(text: string): number | null {
  const normalized = text.trim().replace(/\s/g, '').replace(',', '.');
  if (!/^\d{1,5}(\.\d{1,2})?$/.test(normalized)) return null;
  const value = Number(normalized);
  return value > 0 ? value : null;
}

/** Cennik stref (FR-ADM-02). Nowa cena dotyczy tylko nowych zamówień. */
@Component({
  selector: 'app-pricing',
  imports: [FormsModule, TPipe],
  template: `
    <section class="max-w-2xl flex flex-col gap-5" aria-labelledby="pricing-title">
      <div>
        <h1 id="pricing-title" class="text-3xl font-black">{{ 'admin.pricing.title' | t }}</h1>
        <p class="text-sm text-neutral-300 mt-1">{{ 'admin.pricing.hint' | t }}</p>
      </div>
      @if (loadError()) {
        <p class="text-sm text-red-300" role="alert">{{ loadError() }}</p>
      }
      @for (z of zones(); track z.code) {
        <form class="bg-[#161010] border border-zinc-800 rounded-2xl p-4 flex flex-col sm:flex-row sm:items-end gap-3"
              (submit)="$event.preventDefault(); save(z)">
          <div class="flex-1 flex flex-col gap-1.5">
            <label class="form-label" [for]="'price-' + z.code">{{ 'admin.pricing.zone' | t: { zone: z.label } }}</label>
            <div class="flex items-center gap-2">
              <input [id]="'price-' + z.code" class="form-input w-40 text-right tabular-nums" inputmode="decimal" [name]="z.code"
                     [ngModel]="drafts()[z.code]" (ngModelChange)="setDraft(z.code, $event)"
                     [attr.aria-invalid]="!!errors()[z.code]" [attr.aria-describedby]="'price-err-' + z.code" />
              <span class="text-neutral-300">zł</span>
            </div>
            <p [id]="'price-err-' + z.code" class="form-error">{{ errors()[z.code] }}</p>
          </div>
          <button type="submit" class="btn-primary" [disabled]="saving() === z.code || drafts()[z.code] === format(z.pricePln)">
            {{ (saving() === z.code ? 'admin.saving' : 'admin.save') | t }}
          </button>
        </form>
      }
    </section>
  `,
})
export class Pricing implements OnInit {
  private api = inject(AdminHallsService);
  private notify = inject(NotificationService);
  private i18n = inject(I18nService);

  zones = signal<PricingZone[]>([]);
  drafts = signal<Record<string, string>>({});
  errors = signal<Record<string, string>>({});
  saving = signal<string | null>(null);
  loadError = signal<string | null>(null);

  async ngOnInit() {
    try {
      const zones = await this.api.pricing();
      this.zones.set(zones);
      this.drafts.set(Object.fromEntries(zones.map((z) => [z.code, this.format(z.pricePln)])));
    } catch (err) {
      this.loadError.set(apiErrorMessage(err, this.i18n.t('admin.loadError')));
    }
  }

  format(price: string) {
    return price.replace('.', ',');
  }

  setDraft(code: string, value: string) {
    this.drafts.update((d) => ({ ...d, [code]: value }));
    this.errors.update((e) => ({ ...e, [code]: '' }));
  }

  async save(zone: PricingZone) {
    const value = parsePrice(this.drafts()[zone.code] ?? '');
    if (value === null) {
      this.errors.update((e) => ({ ...e, [zone.code]: this.i18n.t('admin.pricing.invalid') }));
      return;
    }
    this.saving.set(zone.code);
    try {
      const saved = await this.api.setPrice(zone.code, value);
      this.zones.update((list) => list.map((z) => (z.code === saved.code ? saved : z)));
      this.setDraft(saved.code, this.format(saved.pricePln));
      this.notify.success(this.i18n.t('admin.pricing.saved', { zone: saved.label, price: this.format(saved.pricePln) }));
    } catch (err) {
      const field = apiFieldErrors(err)['pricePln'];
      this.errors.update((e) => ({ ...e, [zone.code]: field ?? apiErrorMessage(err, this.i18n.t('admin.saveError')) }));
    } finally {
      this.saving.set(null);
    }
  }
}
