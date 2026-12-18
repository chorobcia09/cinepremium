import { Component, OnInit, inject, input, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { AdminCatalogService, AdminMovie, MovieInput } from '../../../services/admin-catalog.service';
import { NotificationService } from '../../../core/notification.service';
import { I18nService } from '../../../core/i18n/i18n.service';
import { TPipe } from '../../../core/i18n/t.pipe';
import { apiErrorMessage, apiFieldErrors, httpStatus } from '../../../core/api-error';
import { fieldError } from '../../../core/forms';

const URL_PATTERN = /^https?:\/\/\S+$/i;

interface FieldDef {
  name: keyof MovieInput;
  type: 'text' | 'number' | 'date' | 'url' | 'textarea';
  required: boolean;
  hint?: string;
}

/** Formularz filmu (FR-ADM-03): dodawanie i edycja; walidacja jak w backendzie, błędy 422 przy polach. */
@Component({
  selector: 'app-movie-form',
  imports: [ReactiveFormsModule, RouterLink, TPipe],
  template: `
    <section class="max-w-3xl flex flex-col gap-5" aria-labelledby="mf-heading">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 id="mf-heading" class="text-3xl font-black">{{ (movieId() ? 'admin.movies.editTitle' : 'admin.movies.newTitle') | t }}</h1>
        <a routerLink="/admin/movies" class="link text-sm">{{ 'admin.movies.back' | t }}</a>
      </div>
      @if (loadError()) {
        <p class="text-sm text-red-300" role="alert">{{ loadError() }}</p>
      } @else {
        @if (archived()) {
          <p class="text-sm text-amber-200">{{ 'admin.movies.archivedHint' | t }}</p>
        }
        <form [formGroup]="form" (ngSubmit)="save()" class="grid grid-cols-1 sm:grid-cols-2 gap-4" novalidate>
          @for (f of fields; track f.name) {
            <div class="flex flex-col gap-1.5" [class.sm:col-span-2]="f.type === 'textarea' || f.type === 'url' || f.name === 'title'">
              <label [for]="'mf-' + f.name" class="form-label">{{ 'admin.movies.f.' + f.name | t }}@if (!f.required) { <span class="normal-case text-neutral-500"> ({{ 'admin.optional' | t }})</span> }</label>
              @if (f.type === 'textarea') {
                <textarea [id]="'mf-' + f.name" rows="4" class="form-input" [formControlName]="f.name"
                          [attr.aria-invalid]="!!error(f.name)" [attr.aria-describedby]="'mf-' + f.name + '-err'"></textarea>
              } @else {
                <input [id]="'mf-' + f.name" class="form-input" [type]="f.type" [formControlName]="f.name"
                       [attr.step]="f.name === 'rating' ? '0.1' : null" [attr.inputmode]="f.type === 'number' ? 'decimal' : null"
                       [attr.aria-invalid]="!!error(f.name)" [attr.aria-describedby]="'mf-' + f.name + '-err'" />
              }
              <p [id]="'mf-' + f.name + '-err'" class="form-error">{{ error(f.name) }}</p>
            </div>
          }
          @if (formError()) {
            <p class="sm:col-span-2 text-sm text-red-300 bg-red-950/30 border border-red-900 rounded-lg p-3" role="alert">{{ formError() }}</p>
          }
          <div class="sm:col-span-2 flex gap-3">
            <button type="submit" class="btn-primary" [disabled]="saving()">{{ (saving() ? 'admin.saving' : 'admin.save') | t }}</button>
            <a routerLink="/admin/movies" class="btn-secondary">{{ 'admin.cancel' | t }}</a>
          </div>
        </form>
      }
    </section>
  `,
})
export class MovieForm implements OnInit {
  private fb = inject(FormBuilder);
  private api = inject(AdminCatalogService);
  private router = inject(Router);
  private notify = inject(NotificationService);
  private i18n = inject(I18nService);

  /** :id z trasy (brak przy „nowy”) */
  id = input<string>();

  readonly fields: FieldDef[] = [
    { name: 'title', type: 'text', required: true },
    { name: 'genre', type: 'text', required: true },
    { name: 'durationMin', type: 'number', required: true },
    { name: 'rating', type: 'number', required: true },
    { name: 'releaseDate', type: 'date', required: true },
    { name: 'description', type: 'textarea', required: false },
    { name: 'posterUrl', type: 'url', required: true },
    { name: 'bannerUrl', type: 'url', required: true },
    { name: 'featuredImageUrl', type: 'url', required: false },
    { name: 'trailerUrl', type: 'url', required: true },
  ];

  form = this.fb.group({
    title: ['', [Validators.required, Validators.maxLength(255)]],
    genre: ['', [Validators.required, Validators.maxLength(100)]],
    durationMin: [null as number | null, [Validators.required, Validators.min(1), Validators.max(999)]],
    rating: [null as number | null, [Validators.required, Validators.min(0), Validators.max(10), Validators.pattern(/^\d{1,2}([.,]\d)?$/)]],
    releaseDate: ['', Validators.required],
    description: [''],
    posterUrl: ['', [Validators.required, Validators.maxLength(500), Validators.pattern(URL_PATTERN)]],
    bannerUrl: ['', [Validators.required, Validators.maxLength(500), Validators.pattern(URL_PATTERN)]],
    featuredImageUrl: ['', [Validators.maxLength(500), Validators.pattern(URL_PATTERN)]],
    trailerUrl: ['', [Validators.required, Validators.maxLength(500), Validators.pattern(URL_PATTERN)]],
  });

  movieId = signal<number | null>(null);
  archived = signal(false);
  saving = signal(false);
  submitted = signal(false);
  serverErrors = signal<Record<string, string>>({});
  formError = signal<string | null>(null);
  loadError = signal<string | null>(null);

  async ngOnInit() {
    const id = this.id();
    if (!id || id === 'new') return;
    try {
      const m = await this.api.movie(Number(id));
      this.movieId.set(m.id);
      this.archived.set(!m.isActive);
      this.form.patchValue({ ...m, description: m.description ?? '', featuredImageUrl: m.featuredImageUrl ?? '' });
    } catch (err) {
      this.loadError.set(apiErrorMessage(err, this.i18n.t('admin.loadError')));
    }
  }

  error(name: string): string | null {
    return fieldError(this.form, name, this.serverErrors(), this.i18n, this.submitted());
  }

  async save() {
    this.submitted.set(true);
    this.serverErrors.set({});
    this.formError.set(null);
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    const v = this.form.getRawValue();
    const input: MovieInput = {
      title: v.title!.trim(),
      genre: v.genre!.trim(),
      durationMin: Number(v.durationMin),
      rating: Number(String(v.rating).replace(',', '.')),
      releaseDate: v.releaseDate!,
      description: v.description?.trim() || null,
      posterUrl: v.posterUrl!.trim(),
      bannerUrl: v.bannerUrl!.trim(),
      featuredImageUrl: v.featuredImageUrl?.trim() || null,
      trailerUrl: v.trailerUrl!.trim(),
    };
    this.saving.set(true);
    try {
      const id = this.movieId();
      const saved: AdminMovie = id ? await this.api.updateMovie(id, input) : await this.api.createMovie(input);
      this.notify.success(this.i18n.t('admin.movies.saved', { title: saved.title }));
      await this.router.navigate(['/admin/movies']);
    } catch (err) {
      if (httpStatus(err) === 422) this.serverErrors.set(apiFieldErrors(err));
      this.formError.set(apiErrorMessage(err, this.i18n.t('admin.saveError')));
    } finally {
      this.saving.set(false);
    }
  }
}
