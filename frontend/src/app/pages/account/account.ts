import { Component, OnInit, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { AccountService } from '../../services/account.service';
import { AuthService } from '../../services/auth-service';
import { I18nService } from '../../core/i18n/i18n.service';
import { TPipe } from '../../core/i18n/t.pipe';
import { NotificationService } from '../../core/notification.service';
import { apiErrorMessage, apiFieldErrors, httpStatus } from '../../core/api-error';
import { fieldError } from '../../core/forms';
import { saveResponseFile } from '../../core/download';

/** „Moje konto”: dane konta (FR-AUTH-11), kopia danych RODO (FR-AUTH-13), usunięcie konta (FR-AUTH-14). */
@Component({
  selector: 'app-account',
  imports: [ReactiveFormsModule, TPipe],
  templateUrl: './account.html',
})
export class Account implements OnInit {
  private fb = inject(FormBuilder);
  private account = inject(AccountService);
  protected auth = inject(AuthService);
  private router = inject(Router);
  private notify = inject(NotificationService);
  protected i18n = inject(I18nService);

  profile = this.fb.nonNullable.group({
    firstName: ['', [Validators.required, Validators.maxLength(255)]],
    lastName: ['', [Validators.required, Validators.maxLength(255)]],
  });
  profileSubmitted = signal(false);
  profileSaving = signal(false);
  profileErrors = signal<Record<string, string>>({});

  exporting = signal<'json' | 'pdf' | null>(null);

  remove = this.fb.nonNullable.group({
    password: ['', [Validators.required]],
    confirm: [false, [Validators.requiredTrue]],
  });
  removeSubmitted = signal(false);
  removing = signal(false);
  removeErrors = signal<Record<string, string>>({});
  removeMessage = signal('');

  async ngOnInit() {
    this.fillProfile();
    const user = await this.auth.refreshUser();
    if (user && !this.profile.dirty) this.fillProfile();
  }

  private fillProfile() {
    const user = this.auth.user();
    if (user) this.profile.reset({ firstName: user.firstName, lastName: user.lastName });
  }

  profileError(name: string) {
    return fieldError(this.profile, name, this.profileErrors(), this.i18n, this.profileSubmitted());
  }

  removeError(name: string) {
    if (name === 'confirm') {
      const c = this.remove.controls.confirm;
      return c.invalid && (c.touched || this.removeSubmitted()) ? this.i18n.t('form.required') : null;
    }
    return fieldError(this.remove, name, this.removeErrors(), this.i18n, this.removeSubmitted());
  }

  async saveProfile() {
    this.profileSubmitted.set(true);
    this.profileErrors.set({});
    if (this.profile.invalid || this.profileSaving()) return;
    this.profileSaving.set(true);
    try {
      const { firstName, lastName } = this.profile.getRawValue();
      this.auth.setUser(await this.account.updateProfile(firstName, lastName));
      this.fillProfile();
      this.profileSubmitted.set(false);
      this.notify.success(this.i18n.t('account.saved'));
    } catch (err) {
      if (httpStatus(err) === 422) this.profileErrors.set(apiFieldErrors(err));
    } finally {
      this.profileSaving.set(false);
    }
  }

  async exportData(format: 'json' | 'pdf') {
    if (this.exporting()) return;
    this.exporting.set(format);
    try {
      const res = await this.account.exportData(format);
      saveResponseFile(res, `cinepremium-dane.${format}`);
    } catch (err) {
      const status = httpStatus(err);
      if (status !== null && status !== 0 && status < 500 && status !== 401 && status !== 403 && status !== 429) {
        this.notify.error(this.i18n.t('account.exportError'));
      }
    } finally {
      this.exporting.set(null);
    }
  }

  async deleteAccount() {
    this.removeSubmitted.set(true);
    this.removeErrors.set({});
    this.removeMessage.set('');
    if (this.remove.invalid || this.removing()) return;
    this.removing.set(true);
    try {
      await this.account.deleteAccount(this.remove.getRawValue().password);
      this.auth.clearSession();
      this.notify.success(this.i18n.t('account.deleted'));
      await this.router.navigate(['/']);
    } catch (err) {
      const status = httpStatus(err);
      if (status === 401) {
        // złe hasło
        this.removeErrors.set({ password: apiErrorMessage(err, this.i18n.t('account.deleteError')) });
      } else if (status === 422) {
        this.removeErrors.set(apiFieldErrors(err));
      } else {
        this.removeMessage.set(apiErrorMessage(err, this.i18n.t('account.deleteError')));
      }
    } finally {
      this.removing.set(false);
    }
  }
}
