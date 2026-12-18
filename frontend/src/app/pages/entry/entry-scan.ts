import { Component, DestroyRef, ElementRef, OnInit, inject, input, signal, viewChild } from '@angular/core';
import { DatePipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { EntryResult, EntryScreening, EntryService } from '../../services/entry.service';
import { QrScanner, startQrScanner } from '../../core/qr-scanner';
import { TPipe } from '../../core/i18n/t.pipe';
import { I18nService } from '../../core/i18n/i18n.service';
import { apiErrorMessage } from '../../core/api-error';
import { toCinemaLocal } from '../../core/api.config';

type Step = 'ready' | 'checking' | 'verified' | 'admitting' | 'admitted';

/**
 * Skaner biletów na wybrany seans (FR-TCK-09). Dwa kroki: „sprawdź” (POST /entry/verify, nic nie zmienia),
 * a po decyzji biletera „wpuść” (POST /entry/admit). Wynik jest duży i opisany słowem, nie tylko kolorem.
 */
@Component({
  selector: 'app-entry-scan',
  imports: [DatePipe, FormsModule, RouterLink, TPipe],
  templateUrl: './entry-scan.html',
})
export class EntryScan implements OnInit {
  private entry = inject(EntryService);
  private i18n = inject(I18nService);

  /** :id z trasy */
  id = input.required<string>();

  screening = signal<EntryScreening | null>(null);
  notFound = signal(false);
  step = signal<Step>('ready');
  result = signal<EntryResult | null>(null);
  error = signal<string | null>(null);
  manualCode = signal('');

  cameraOn = signal(false);
  cameraStarting = signal(false);
  cameraError = signal(false);

  private code = '';
  private scanner: QrScanner | null = null;
  private video = viewChild<ElementRef<HTMLVideoElement>>('video');
  private resultBox = viewChild<ElementRef<HTMLElement>>('resultBox');

  constructor() {
    inject(DestroyRef).onDestroy(() => this.stopCamera());
  }

  async ngOnInit() {
    try {
      const list = await this.entry.todayScreenings();
      const found = list.find((s) => s.id === Number(this.id()));
      if (found) this.screening.set(found);
      else this.notFound.set(true);
    } catch (err) {
      this.error.set(apiErrorMessage(err, this.i18n.t('entry.loadError')));
    }
  }

  local(iso: string) {
    return toCinemaLocal(iso);
  }

  /** Nowy kod przyjmujemy, gdy nie czekamy na decyzję „wpuść” ani na odpowiedź serwera. */
  private acceptsCode() {
    const s = this.step();
    return s === 'ready' || s === 'admitted' || (s === 'verified' && this.result()?.result !== 'valid');
  }

  async startCamera() {
    const video = this.video()?.nativeElement;
    if (!video || this.cameraOn() || this.cameraStarting()) return;
    this.cameraStarting.set(true);
    this.cameraError.set(false);
    try {
      this.scanner = await startQrScanner(video, (code) => void this.check(code));
      this.cameraOn.set(true);
    } catch {
      this.cameraError.set(true);
    } finally {
      this.cameraStarting.set(false);
    }
  }

  stopCamera() {
    this.scanner?.stop();
    this.scanner = null;
    this.cameraOn.set(false);
  }

  submitManual() {
    const code = this.manualCode().trim();
    if (code) void this.check(code);
  }

  /** Krok 1: sprawdzenie biletu. */
  async check(code: string) {
    const screening = this.screening();
    if (!screening || !this.acceptsCode()) return;
    this.code = code;
    this.error.set(null);
    this.result.set(null);
    this.step.set('checking');
    try {
      this.result.set(await this.entry.verify(screening.id, code));
      this.step.set('verified');
      this.announceResult();
    } catch (err) {
      this.error.set(apiErrorMessage(err, this.i18n.t('entry.requestError')));
      this.step.set('ready');
    }
  }

  /** Krok 2: wpuszczenie (bilet staje się wykorzystany). */
  async admit() {
    const screening = this.screening();
    if (!screening || this.step() !== 'verified' || this.result()?.result !== 'valid') return;
    this.step.set('admitting');
    try {
      this.result.set(await this.entry.admit(screening.id, this.code));
      this.step.set('admitted');
      this.announceResult();
    } catch (err) {
      this.error.set(apiErrorMessage(err, this.i18n.t('entry.requestError')));
      this.step.set('verified');
    }
  }

  next() {
    this.result.set(null);
    this.error.set(null);
    this.manualCode.set('');
    this.code = '';
    this.step.set('ready');
  }

  /** Krótka wibracja przy wyniku i fokus na wyniku, żeby czytnik i klawiatura od razu do niego trafiły. */
  private announceResult() {
    const r = this.result()?.result;
    navigator.vibrate?.(r === 'valid' ? 80 : [80, 60, 80]);
    setTimeout(() => this.resultBox()?.nativeElement.focus());
  }
}
