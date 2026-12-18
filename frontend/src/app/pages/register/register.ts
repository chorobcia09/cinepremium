import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { AccountService } from '../../services/account.service';
import { AuthService } from '../../services/auth-service';
import { I18nService } from '../../core/i18n/i18n.service';
import { TPipe } from '../../core/i18n/t.pipe';
import { NotificationService } from '../../core/notification.service';
import { apiErrorMessage, apiFieldErrors, httpStatus } from '../../core/api-error';
import { fieldError, matchValidator } from '../../core/forms';

/** Rejestracja klienta (FR-AUTH-01…06, 10). Po sukcesie klient jest od razu zalogowany. */
@Component({
  selector: 'app-register',
  imports: [ReactiveFormsModule, RouterLink, TPipe],
  templateUrl: './register.html',
})
export class Register {
  private fb = inject(FormBuilder);
  private account = inject(AccountService);
  private auth = inject(AuthService);
  private router = inject(Router);
  private route = inject(ActivatedRoute);
  private notify = inject(NotificationService);
  protected i18n = inject(I18nService);

  form = this.fb.nonNullable.group(
    {
      firstName: ['', [Validators.required, Validators.maxLength(255)]],
      lastName: ['', [Validators.required, Validators.maxLength(255)]],
      email: ['', [Validators.required, Validators.email, Validators.maxLength(255)]],
      password: ['', [Validators.required, Validators.minLength(8), Validators.maxLength(72)]],
      passwordConfirmation: ['', [Validators.required]],
      acceptTerms: [false, [Validators.requiredTrue]],
    },
    { validators: matchValidator('password', 'passwordConfirmation') },
  );

  submitted = signal(false);
  submitting = signal(false);
  serverErrors = signal<Record<string, string>>({});
  errorMessage = signal('');

  error(name: string): string | null {
    return fieldError(this.form, name, this.serverErrors(), this.i18n, this.submitted());
  }

  /** Błąd z serwera znika, gdy użytkownik poprawi pole. */
  clearServerError(name: string) {
    if (this.serverErrors()[name]) {
      const { [name]: _, ...rest } = this.serverErrors();
      this.serverErrors.set(rest);
    }
  }

  async onSubmit() {
    this.submitted.set(true);
    this.errorMessage.set('');
    if (this.form.invalid || this.submitting()) {
      this.focusFirstInvalid();
      return;
    }
    this.submitting.set(true);
    try {
      const auth = await this.account.register(this.form.getRawValue());
      this.auth.startSession(auth);
      this.notify.success(this.i18n.t('register.success'));
      const returnUrl = this.route.snapshot.queryParamMap.get('returnUrl');
      const safe = returnUrl && returnUrl.startsWith('/') && !returnUrl.startsWith('//') ? returnUrl : '/';
      await this.router.navigateByUrl(safe);
    } catch (err) {
      if (httpStatus(err) === 422) {
        this.serverErrors.set(apiFieldErrors(err));
        this.focusFirstInvalid();
      } else {
        this.errorMessage.set(apiErrorMessage(err, this.i18n.t('register.fallbackError')));
      }
    } finally {
      this.submitting.set(false);
    }
  }

  private focusFirstInvalid() {
    setTimeout(() => (document.querySelector('[aria-invalid="true"]') as HTMLElement | null)?.focus());
  }
}
