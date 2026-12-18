import { Component, inject, signal } from '@angular/core';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { FormsModule } from '@angular/forms';
import { HlmCardImports } from '@spartan-ng/helm/card';
import { HlmButtonImports } from '@spartan-ng/helm/button';
import { AuthService } from '../../services/auth-service';
import { HOME_BY_ROLE, User } from '../../models/user.model';
import { apiErrorMessage, apiFieldErrors, httpStatus } from '../../core/api-error';
import { I18nService } from '../../core/i18n/i18n.service';
import { TPipe } from '../../core/i18n/t.pipe';

@Component({
  selector: 'app-login',
  imports: [FormsModule, RouterLink, HlmCardImports, HlmButtonImports, TPipe],
  templateUrl: './login.html',
  styleUrl: './login.css',
})
export class Login {
  private authService = inject(AuthService);
  private router = inject(Router);
  private route = inject(ActivatedRoute);
  private i18n = inject(I18nService);

  email = signal('');
  password = signal('');
  errorMessage = signal('');
  fieldErrors = signal<Record<string, string>>({});
  submitting = signal(false);
  readonly returnUrl = this.route.snapshot.queryParamMap.get('returnUrl') ?? undefined;

  async onSubmit() {
    if (this.submitting()) return;
    this.submitting.set(true);
    this.errorMessage.set('');
    this.fieldErrors.set({});

    try {
      const user = await this.authService.login(this.email(), this.password());
      await this.router.navigateByUrl(this.targetUrl(user));
    } catch (err) {
      // 401: ogólny komunikat „Niepoprawne dane logowania.” (FR-AUTH-08), 422: błędy przy polach (FR-AUTH-10),
      // 429: limit prób; komunikaty bierzemy z API
      if (httpStatus(err) === 422) this.fieldErrors.set(apiFieldErrors(err));
      this.errorMessage.set(apiErrorMessage(err, this.i18n.t('auth.fallbackError')));
    } finally {
      this.submitting.set(false);
    }
  }

  /** Adres powrotu tylko wewnątrz aplikacji i tylko dla klienta; personel trafia do swojego panelu. */
  private targetUrl(user: User): string {
    const returnUrl = this.route.snapshot.queryParamMap.get('returnUrl');
    const safe = returnUrl && returnUrl.startsWith('/') && !returnUrl.startsWith('//') ? returnUrl : null;
    if (user.role === 'client') return safe ?? '/';
    return safe?.startsWith(HOME_BY_ROLE[user.role]) ? safe : HOME_BY_ROLE[user.role];
  }
}
