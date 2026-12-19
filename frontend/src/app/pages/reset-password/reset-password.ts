import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { AccountService } from '../../services/account.service';
import { AuthService } from '../../services/auth-service';
import { I18nService } from '../../core/i18n/i18n.service';
import { TPipe } from '../../core/i18n/t.pipe';
import { apiErrorMessage, apiFieldErrors, httpStatus } from '../../core/api-error';
import { fieldError, matchValidator } from '../../core/forms';

/**
 * Nowe hasło z linku z e-maila: {FRONTEND_URL}/reset-password?token=… (FR-AUTH-12).
 * Zmiana hasła unieważnia wszystkie sesje, więc czyścimy też sesję lokalną.
 */
@Component({
  selector: 'app-reset-password',
  imports: [ReactiveFormsModule, RouterLink, TPipe],
  template: `
    <div class="min-h-screen w-full bg-[#140e0e] flex items-center justify-center p-4">
      <section class="form-card" aria-labelledby="reset-title">
        <h1 id="reset-title" class="text-3xl font-bold text-center mb-5">{{ 'reset.title' | t }}</h1>
        @if (!token) {
          <p class="text-sm text-red-400 bg-red-500/10 p-3 rounded-lg" role="alert">{{ 'reset.missingToken' | t }}</p>
          <p class="text-sm text-center mt-5"><a routerLink="/forgot-password" class="link">{{ 'reset.newLink' | t }}</a></p>
        } @else if (doneMessage()) {
          <p class="text-sm text-emerald-300 bg-emerald-500/10 p-3 rounded-lg" role="status">{{ doneMessage() }}</p>
          <a routerLink="/login" class="btn-primary w-full mt-5">{{ 'reset.goToLogin' | t }}</a>
        } @else {
          <form [formGroup]="form" (ngSubmit)="onSubmit()" class="flex flex-col gap-4" novalidate>
            <div class="flex flex-col gap-1.5">
              <label for="reset-pass" class="form-label">{{ 'reset.password' | t }}</label>
              <input id="reset-pass" type="password" class="form-input" formControlName="password" autocomplete="new-password"
                     [attr.aria-invalid]="error('password') ? true : null"
                     [attr.aria-describedby]="error('password') ? 'reset-pass-err' : null" />
              @if (error('password'); as msg) { <p id="reset-pass-err" class="form-error">{{ msg }}</p> }
            </div>
            <div class="flex flex-col gap-1.5">
              <label for="reset-pass2" class="form-label">{{ 'reset.passwordConfirmation' | t }}</label>
              <input id="reset-pass2" type="password" class="form-input" formControlName="passwordConfirmation" autocomplete="new-password"
                     [attr.aria-invalid]="error('passwordConfirmation') ? true : null"
                     [attr.aria-describedby]="error('passwordConfirmation') ? 'reset-pass2-err' : null" />
              @if (error('passwordConfirmation'); as msg) { <p id="reset-pass2-err" class="form-error">{{ msg }}</p> }
            </div>
            @if (errorMessage()) {
              <div class="text-sm text-red-400 bg-red-500/10 p-3 rounded-lg" role="alert">
                <p>{{ errorMessage() }}</p>
                @if (tokenInvalid()) {
                  <a routerLink="/forgot-password" class="link mt-2 inline-block">{{ 'reset.newLink' | t }}</a>
                }
              </div>
            }
            <button type="submit" class="btn-primary" [disabled]="submitting()">
              {{ (submitting() ? 'reset.submitting' : 'reset.submit') | t }}
            </button>
          </form>
        }
      </section>
    </div>
  `,
})
export class ResetPassword {
  private fb = inject(FormBuilder);
  private account = inject(AccountService);
  private auth = inject(AuthService);
  private i18n = inject(I18nService);
  readonly token = inject(ActivatedRoute).snapshot.queryParamMap.get('token');

  form = this.fb.nonNullable.group(
    {
      password: ['', [Validators.required, Validators.minLength(8), Validators.maxLength(72)]],
      passwordConfirmation: ['', [Validators.required]],
    },
    { validators: matchValidator('password', 'passwordConfirmation') },
  );
  submitted = signal(false);
  submitting = signal(false);
  serverErrors = signal<Record<string, string>>({});
  errorMessage = signal('');
  tokenInvalid = signal(false);
  doneMessage = signal('');

  error(name: string) {
    return fieldError(this.form, name, this.serverErrors(), this.i18n, this.submitted());
  }

  async onSubmit() {
    this.submitted.set(true);
    this.serverErrors.set({});
    this.errorMessage.set('');
    this.tokenInvalid.set(false);
    if (!this.token || this.form.invalid || this.submitting()) return;
    this.submitting.set(true);
    try {
      const { password, passwordConfirmation } = this.form.getRawValue();
      this.doneMessage.set(await this.account.resetPassword(this.token, password, passwordConfirmation));
      this.auth.clearSession();
    } catch (err) {
      if (httpStatus(err) === 422) {
        const fields = apiFieldErrors(err);
        if (fields['token']) {
          // nieznany, użyty albo starszy niż 60 min
          this.tokenInvalid.set(true);
          this.errorMessage.set(fields['token']);
        }
        this.serverErrors.set(fields);
      } else {
        this.errorMessage.set(apiErrorMessage(err, this.i18n.t('errors.generic')));
      }
    } finally {
      this.submitting.set(false);
    }
  }
}
