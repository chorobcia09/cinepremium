import { Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { AdminCatalogService, AdminMovie, AdminScreening, ScreeningInput } from '../../../services/admin-catalog.service';
import { AdminHallsService, HallSummary } from '../../../services/admin-halls.service';
import { NotificationService } from '../../../core/notification.service';
import { I18nService } from '../../../core/i18n/i18n.service';
import { TPipe } from '../../../core/i18n/t.pipe';
import { apiErrorMessage, apiFieldErrors, httpStatus } from '../../../core/api-error';
import { cinemaInputToIso, isoToCinemaInput } from '../../../core/cinema-time';

/** Koniec seansu w polu datetime-local: początek + czas trwania filmu (podpowiedź, gdy pole końca jest puste). */
export function addMinutes(localInput: string, minutes: number): string {
  const [d, t] = localInput.split('T');
  const [y, mo, da] = d.split('-').map(Number);
  const [h, mi] = t.split(':').map(Number);
  const date = new Date(Date.UTC(y, mo - 1, da, h, mi + minutes));
  return date.toISOString().slice(0, 16);
}

/**
 * Formularz seansu (FR-ADM-04). Gdy seans ma rezerwacje albo jest odwołany (`canChangeSchedule = false`),
 * pola filmu, sali i godzin są zablokowane. Czasy idą do API w ISO ze strefą kina.
 * Na edycji jest też odwołanie seansu z potwierdzeniem i podsumowaniem zwrotów.
 */
@Component({
  selector: 'app-screening-form',
  imports: [DatePipe, FormsModule, RouterLink, TPipe],
  templateUrl: './screening-form.html',
})
export class ScreeningForm implements OnInit {
  private api = inject(AdminCatalogService);
  private hallsApi = inject(AdminHallsService);
  private router = inject(Router);
  private notify = inject(NotificationService);
  private i18n = inject(I18nService);

  id = input<string>();

  movies = signal<AdminMovie[]>([]);
  halls = signal<HallSummary[]>([]);
  screening = signal<AdminScreening | null>(null);
  loadError = signal<string | null>(null);

  movieId = signal<string>('');
  hallId = signal<string>('');
  startsAt = signal('');
  endsAt = signal('');

  saving = signal(false);
  submitted = signal(false);
  serverErrors = signal<Record<string, string>>({});
  formError = signal<string | null>(null);

  confirmCancel = signal(false);
  cancelling = signal(false);
  cancelResult = signal<{ ordersCancelled: number; refundsOrdered: number } | null>(null);

  isNew = computed(() => !this.screening());
  locked = computed(() => !!this.screening() && !this.screening()!.canChangeSchedule);
  cancelled = computed(() => this.screening()?.status === 'cancelled');
  selectedMovie = computed(() => this.movies().find((m) => String(m.id) === this.movieId()) ?? null);
  /** Podpowiedź końca, gdy pole jest puste: backend liczy tak samo. */
  suggestedEnd = computed(() => {
    const m = this.selectedMovie();
    return m && this.startsAt() ? addMinutes(this.startsAt(), m.durationMin) : '';
  });

  errors = computed(() => {
    const server = this.serverErrors();
    const out: Record<string, string> = { ...server };
    if (this.submitted()) {
      if (!this.movieId()) out['movieId'] ??= this.i18n.t('form.required');
      if (!this.hallId()) out['hallId'] ??= this.i18n.t('form.required');
      if (!this.startsAt()) out['startsAt'] ??= this.i18n.t('form.required');
      if (this.endsAt() && this.startsAt() && this.endsAt() <= this.startsAt()) out['endsAt'] ??= this.i18n.t('admin.screenings.endBeforeStart');
    }
    return out;
  });

  async ngOnInit() {
    const id = this.id();
    try {
      const [movies, halls] = await Promise.all([this.api.movies({ status: 'all', perPage: 100 }), this.hallsApi.list()]);
      this.movies.set(movies.data);
      this.halls.set(halls);
      if (id && id !== 'new') {
        const s = await this.api.screening(Number(id));
        this.screening.set(s);
        this.movieId.set(String(s.movie.id));
        this.hallId.set(String(s.hall.id));
        this.startsAt.set(isoToCinemaInput(s.startsAt));
        this.endsAt.set(isoToCinemaInput(s.endsAt));
      }
    } catch (err) {
      this.loadError.set(apiErrorMessage(err, this.i18n.t('admin.loadError')));
    }
  }

  /** Filmy do wyboru: aktywne, a przy edycji także obecny film seansu. */
  selectableMovies = computed(() => this.movies().filter((m) => m.isActive || String(m.id) === this.movieId()));

  async save() {
    this.submitted.set(true);
    this.serverErrors.set({});
    this.formError.set(null);
    if (Object.keys(this.errors()).length) return;

    const input: ScreeningInput = {
      movieId: Number(this.movieId()),
      hallId: Number(this.hallId()),
      startsAt: cinemaInputToIso(this.startsAt()),
      ...(this.endsAt() ? { endsAt: cinemaInputToIso(this.endsAt()) } : {}),
    };
    this.saving.set(true);
    try {
      const current = this.screening();
      const saved = current ? await this.api.updateScreening(current.id, input) : await this.api.createScreening(input);
      this.notify.success(this.i18n.t('admin.screenings.saved', { title: saved.movie.title }));
      await this.router.navigate(['/admin/screenings']);
    } catch (err) {
      const status = httpStatus(err);
      if (status === 422) this.serverErrors.set(apiFieldErrors(err));
      this.formError.set(apiErrorMessage(err, this.i18n.t('admin.saveError')));
    } finally {
      this.saving.set(false);
    }
  }

  /** Odwołanie z `confirm: true`: anuluje zamówienia, zleca zwroty, unieważnia bilety, wysyła e-maile. */
  async cancelScreening() {
    const s = this.screening();
    if (!s) return;
    this.cancelling.set(true);
    try {
      const res = await this.api.cancelScreening(s.id);
      this.screening.set(res.screening);
      this.cancelResult.set({ ordersCancelled: res.ordersCancelled, refundsOrdered: res.refundsOrdered });
      this.confirmCancel.set(false);
      this.notify.success(this.i18n.t('admin.screenings.cancelledMsg'));
    } catch (err) {
      this.formError.set(apiErrorMessage(err, this.i18n.t('admin.saveError')));
    } finally {
      this.cancelling.set(false);
    }
  }
}
