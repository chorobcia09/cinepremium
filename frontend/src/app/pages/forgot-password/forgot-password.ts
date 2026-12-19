import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { AccountService } from '../../services/account.service';
import { I18nService } from '../../core/i18n/i18n.service';
import { TPipe } from '../../core/i18n/t.pipe';
import { apiErrorMessage, apiFieldErrors, httpStatus } from '../../core/api-error';
import { fieldError } from '../../core/forms';

/** „Nie pamiętasz hasła?” (FR-AUTH-12). Backend zawsze odpowiada tym samym komunikatem. */
@Component({
  selector: 'app-forgot-password',
  imports: [ReactiveFormsModule, RouterLink, TPipe],
  template: `
    <div class="min-h-screen w-full bg-[#140e0e] flex items-center justify-center p-4">
      <section class="form-card" aria-labelledby="forgot-title">
        <h1 id="forgot-title" class="text-3xl font-bold text-center mb-3">{{ 'forgot.title' | t }}</h1>
        @if (sentMessage()) {
          <p class="text-sm text-emerald-300 bg-emerald-500/10 p-3 rounded-lg" role="status">{{ sentMessage() }}</p>
        } @else {
          <p class="text-sm text-neutral-300 text-center mb-5">{{ 'forgot.intro' | t }}</p>
          <form [formGroup]="form" (ngSubmit)="onSubmit()" class="flex flex-col gap-4" novalidate>
            <div class="flex flex-col gap-1.5">
              <label for="forgot-email" class="form-label">{{ 'auth.email' | t }}</label>
              <input id="forgot-email" type="email" class="form-input" formControlName="email" autocomplete="email"
                     [attr.aria-invalid]="error('email') ? true : null"
                     [attr.aria-describedby]="error('email') ? 'forgot-email-err' : null" />
              @if (error('email'); as msg) { <p id="forgot-email-err" class="form-error">{{ msg }}</p> }
            </div>
            @if (errorMessage()) {
              <p class="text-sm text-red-400 bg-red-500/10 p-3 rounded-lg" role="alert">{{ errorMessage() }}</p>
            }
            <button type="submit" class="btn-primary" [disabled]="submitting()">
              {{ (submitting() ? 'forgot.submitting' : 'forgot.submit') | t }}
            </button>
          </form>
        }
        <p class="text-sm text-center mt-5"><a routerLink="/login" class="link">{{ 'forgot.backToLogin' | t }}</a></p>
      </section>
    </div>
  `,
})
export class ForgotPassword {
  private fb = inject(FormBuilder);
  private account = inject(AccountService);
  private i18n = inject(I18nService);

  form = this.fb.nonNullable.group({ email: ['', [Validators.required, Validators.email, Validators.maxLength(255)]] });
  submitted = signal(false);
  submitting = signal(false);
  serverErrors = signal<Record<string, string>>({});
  errorMessage = signal('');
  sentMessage = signal('');

  error(name: string) {
    return fieldError(this.form, name, this.serverErrors(), this.i18n, this.submitted());
  }

  async onSubmit() {
    this.submitted.set(true);
    this.serverErrors.set({});
    this.errorMessage.set('');
    if (this.form.invalid || this.submitting()) return;
    this.submitting.set(true);
    try {
      this.sentMessage.set(await this.account.forgotPassword(this.form.getRawValue().email));
    } catch (err) {
      if (httpStatus(err) === 422) this.serverErrors.set(apiFieldErrors(err));
      else this.errorMessage.set(apiErrorMessage(err, this.i18n.t('errors.generic')));
    } finally {
      this.submitting.set(false);
    }
  }
}
