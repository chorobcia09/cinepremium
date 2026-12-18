import { Component, OnInit, inject, signal } from '@angular/core';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { AccountService } from '../../services/account.service';
import { AuthService } from '../../services/auth-service';
import { I18nService } from '../../core/i18n/i18n.service';
import { TPipe } from '../../core/i18n/t.pipe';
import { apiErrorMessage, apiFieldErrors } from '../../core/api-error';

/** Potwierdzenie adresu z linku z e-maila: {FRONTEND_URL}/verify-email?token=… (FR-AUTH-15). */
@Component({
  selector: 'app-verify-email',
  imports: [RouterLink, TPipe],
  template: `
    <div class="min-h-screen w-full bg-[#140e0e] flex items-center justify-center p-4">
      <section class="form-card text-center" aria-labelledby="verify-title">
        <h1 id="verify-title" class="text-2xl font-bold mb-5">{{ 'verify.title' | t }}</h1>
        @if (state() === 'checking') {
          <p class="text-sm text-neutral-300" role="status">{{ 'verify.checking' | t }}</p>
        } @else if (state() === 'ok') {
          <p class="text-sm text-emerald-300 bg-emerald-500/10 p-3 rounded-lg" role="status">{{ message() }}</p>
        } @else {
          <p class="text-sm text-red-400 bg-red-500/10 p-3 rounded-lg" role="alert">{{ message() }}</p>
        }
        <a routerLink="/" class="link inline-block mt-5">{{ 'common.backHome' | t }}</a>
      </section>
    </div>
  `,
})
export class VerifyEmail implements OnInit {
  private account = inject(AccountService);
  private auth = inject(AuthService);
  private i18n = inject(I18nService);
  private token = inject(ActivatedRoute).snapshot.queryParamMap.get('token');

  state = signal<'checking' | 'ok' | 'error'>('checking');
  message = signal('');

  async ngOnInit() {
    if (!this.token) {
      this.state.set('error');
      this.message.set(this.i18n.t('verify.missingToken'));
      return;
    }
    try {
      const res = await this.account.verifyEmail(this.token);
      // gdy to konto jest zalogowane w tej przeglądarce, odświeżamy jego dane
      if (this.auth.user()?.id === res.data.id) this.auth.setUser(res.data);
      this.state.set('ok');
      this.message.set(res.message);
    } catch (err) {
      this.state.set('error');
      this.message.set(apiFieldErrors(err)['token'] || apiErrorMessage(err, this.i18n.t('verify.fallbackError')));
    }
  }
}
