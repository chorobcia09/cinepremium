import { AbstractControl, FormGroup, ValidationErrors, ValidatorFn } from '@angular/forms';
import { I18nService } from './i18n/i18n.service';

/** Walidator grupy: pole `confirmKey` musi być równe `passwordKey` (FR-AUTH-04). Błąd trafia do pola powtórzenia. */
export function matchValidator(passwordKey: string, confirmKey: string): ValidatorFn {
  return (group: AbstractControl): ValidationErrors | null => {
    const confirm = group.get(confirmKey);
    if (!confirm) return null;
    const mismatch = !!confirm.value && confirm.value !== group.get(passwordKey)?.value;
    const errors = { ...(confirm.errors ?? {}) };
    if (mismatch) errors['mismatch'] = true;
    else delete errors['mismatch'];
    confirm.setErrors(Object.keys(errors).length ? errors : null);
    return null;
  };
}

/**
 * Komunikat błędu pola: najpierw błąd z serwera (422), potem walidacja w przeglądarce.
 * Walidację w przeglądarce pokazujemy po opuszczeniu pola albo po próbie wysłania (NFR-UZY-05).
 */
export function fieldError(
  form: FormGroup,
  name: string,
  server: Record<string, string>,
  i18n: I18nService,
  submitted: boolean,
): string | null {
  if (server[name]) return server[name];
  const control = form.get(name);
  if (!control || !control.errors || !(control.touched || submitted)) return null;
  const e = control.errors;
  if (e['required']) return i18n.t(name === 'acceptTerms' ? 'form.acceptTerms' : 'form.required');
  if (e['email']) return i18n.t('form.email');
  if (e['minlength']) return i18n.t('form.passwordMin');
  if (e['maxlength']) {
    return name.toLowerCase().includes('password') ? i18n.t('form.passwordMax') : i18n.t('form.maxLength', { n: e['maxlength'].requiredLength });
  }
  if (e['mismatch']) return i18n.t('form.passwordMismatch');
  if (e['min'] || e['max']) return i18n.t('form.outOfRange');
  if (e['pattern']) return i18n.t(name.endsWith('Url') ? 'form.url' : 'form.invalid');
  return i18n.t('form.required');
}
