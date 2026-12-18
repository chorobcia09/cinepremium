import { Component, OnInit, inject, signal } from '@angular/core';
import { FormBuilder, FormsModule, ReactiveFormsModule, Validators } from '@angular/forms';
import { AdminOpsService, StaffInput, StaffUser } from '../../../services/admin-ops.service';
import { AuthService } from '../../../services/auth-service';
import { NotificationService } from '../../../core/notification.service';
import { I18nService } from '../../../core/i18n/i18n.service';
import { TPipe } from '../../../core/i18n/t.pipe';
import { apiErrorMessage, apiFieldErrors, httpStatus } from '../../../core/api-error';
import { fieldError } from '../../../core/forms';

/** Konta personelu (FR-ADM-06): lista z filtrami, nowe konto, dezaktywacja z potwierdzeniem. */
@Component({
  selector: 'app-staff',
  imports: [FormsModule, ReactiveFormsModule, TPipe],
  template: `
    <section class="flex flex-col gap-5" aria-labelledby="staff-title">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <h1 id="staff-title" class="text-3xl font-black">{{ 'admin.staff.title' | t }}</h1>
        @if (!showForm()) {
          <button type="button" class="btn-primary" (click)="openForm()">{{ 'admin.staff.new' | t }}</button>
        }
      </div>

      @if (showForm()) {
        <form [formGroup]="form" (ngSubmit)="create()" novalidate aria-labelledby="st-new-title"
              class="grid grid-cols-1 sm:grid-cols-2 gap-4 rounded-2xl border border-zinc-800 bg-zinc-900/60 p-5">
          <h2 id="st-new-title" class="sm:col-span-2 text-xl font-bold">{{ 'admin.staff.newTitle' | t }}</h2>
          @for (f of fields; track f.name) {
            <div class="flex flex-col gap-1.5">
              <label [for]="'st-' + f.name" class="form-label">{{ 'admin.staff.f.' + f.name | t }}</label>
              <input [id]="'st-' + f.name" class="form-input" [type]="f.type" [formControlName]="f.name" [attr.autocomplete]="f.autocomplete"
                     [attr.aria-invalid]="!!fieldErr(f.name)" [attr.aria-describedby]="'st-' + f.name + '-err'" />
              <p [id]="'st-' + f.name + '-err'" class="form-error">{{ fieldErr(f.name) }}</p>
            </div>
          }
          <div class="flex flex-col gap-1.5">
            <label for="st-role" class="form-label">{{ 'admin.staff.f.role' | t }}</label>
            <select id="st-role" class="form-input" formControlName="role" [attr.aria-describedby]="'st-role-err'">
              <option value="entry_staff">{{ 'admin.staff.role.entry_staff' | t }}</option>
              <option value="admin">{{ 'admin.staff.role.admin' | t }}</option>
            </select>
            <p id="st-role-err" class="form-error">{{ fieldErr('role') }}</p>
          </div>
          <p class="sm:col-span-2 text-xs text-neutral-400">{{ 'admin.staff.passwordHint' | t }}</p>
          @if (formError()) {
            <p class="sm:col-span-2 text-sm text-red-300 bg-red-950/30 border border-red-900 rounded-lg p-3" role="alert">{{ formError() }}</p>
          }
          <div class="sm:col-span-2 flex gap-3">
            <button type="submit" class="btn-primary" [disabled]="saving()">{{ (saving() ? 'admin.saving' : 'admin.staff.create') | t }}</button>
            <button type="button" class="btn-secondary" (click)="showForm.set(false)">{{ 'admin.cancel' | t }}</button>
          </div>
        </form>
      }

      <form class="flex flex-wrap gap-3 items-end" (submit)="$event.preventDefault()" [attr.aria-label]="'admin.filter' | t">
        <div class="flex flex-col gap-1.5">
          <label for="st-f-role" class="form-label">{{ 'admin.staff.f.role' | t }}</label>
          <select id="st-f-role" class="form-input" name="role" [ngModel]="role()" (ngModelChange)="role.set($event); load()">
            <option value="">{{ 'admin.all' | t }}</option>
            <option value="entry_staff">{{ 'admin.staff.role.entry_staff' | t }}</option>
            <option value="admin">{{ 'admin.staff.role.admin' | t }}</option>
          </select>
        </div>
        <div class="flex flex-col gap-1.5">
          <label for="st-f-active" class="form-label">{{ 'admin.status' | t }}</label>
          <select id="st-f-active" class="form-input" name="active" [ngModel]="active()" (ngModelChange)="active.set($event); load()">
            <option value="">{{ 'admin.all' | t }}</option>
            <option value="true">{{ 'admin.staff.active' | t }}</option>
            <option value="false">{{ 'admin.staff.inactive' | t }}</option>
          </select>
        </div>
      </form>

      @if (error()) {
        <p class="text-sm text-red-300" role="alert">{{ error() }}</p>
      } @else if (staff() === null) {
        <p class="text-sm text-neutral-300" role="status">{{ 'admin.loading' | t }}</p>
      } @else {
        <div class="overflow-x-auto">
          <table class="w-full text-sm min-w-[640px]">
            <caption class="sr-only">{{ 'admin.staff.title' | t }}</caption>
            <thead class="text-left text-neutral-400 text-xs uppercase tracking-widest">
              <tr>
                <th scope="col" class="py-2">{{ 'admin.staff.name' | t }}</th>
                <th scope="col" class="py-2">{{ 'admin.staff.f.email' | t }}</th>
                <th scope="col" class="py-2">{{ 'admin.staff.f.role' | t }}</th>
                <th scope="col" class="py-2">{{ 'admin.status' | t }}</th>
                <th scope="col" class="py-2"><span class="sr-only">{{ 'admin.actions' | t }}</span></th>
              </tr>
            </thead>
            <tbody>
              @for (u of staff(); track u.id) {
                <tr class="border-t border-zinc-800 align-top">
                  <td class="py-3 font-bold">{{ u.firstName }} {{ u.lastName }}@if (u.id === meId()) { <span class="text-xs font-normal text-neutral-400"> ({{ 'admin.staff.you' | t }})</span> }</td>
                  <td class="py-3 break-all">{{ u.email }}</td>
                  <td class="py-3">{{ 'admin.staff.role.' + u.role | t }}</td>
                  <td class="py-3"><span class="status-badge" [attr.data-status]="u.isActive ? 'paid' : null">{{ (u.isActive ? 'admin.staff.activeOne' : 'admin.staff.inactiveOne') | t }}</span></td>
                  <td class="py-3">
                    @if (u.isActive && u.id !== meId()) {
                      @if (confirmId() === u.id) {
                        <div class="flex flex-col gap-2 items-end" role="group" [attr.aria-label]="u.email">
                          <p class="text-xs text-neutral-200 max-w-xs text-right">{{ 'admin.staff.deactivateQ' | t: { name: u.firstName + ' ' + u.lastName } }}</p>
                          <div class="flex gap-2">
                            <button type="button" class="btn-primary !min-h-10 !py-2" (click)="deactivate(u)" [disabled]="busy()">{{ 'admin.staff.deactivate' | t }}</button>
                            <button type="button" class="btn-secondary !min-h-10 !py-2" (click)="confirmId.set(null)">{{ 'admin.cancel' | t }}</button>
                          </div>
                        </div>
                      } @else {
                        <div class="flex justify-end">
                          <button type="button" class="btn-secondary !min-h-10 !py-2" (click)="confirmId.set(u.id)">{{ 'admin.staff.deactivate' | t }}<span class="sr-only">: {{ u.email }}</span></button>
                        </div>
                      }
                    }
                  </td>
                </tr>
              } @empty {
                <tr><td colspan="5" class="py-6 text-neutral-300">{{ 'admin.staff.none' | t }}</td></tr>
              }
            </tbody>
          </table>
        </div>
      }
    </section>
  `,
})
export class Staff implements OnInit {
  private api = inject(AdminOpsService);
  private auth = inject(AuthService);
  private fb = inject(FormBuilder);
  private notify = inject(NotificationService);
  private i18n = inject(I18nService);

  readonly fields = [
    { name: 'firstName', type: 'text', autocomplete: 'off' },
    { name: 'lastName', type: 'text', autocomplete: 'off' },
    { name: 'email', type: 'email', autocomplete: 'off' },
    { name: 'password', type: 'password', autocomplete: 'new-password' },
  ];

  form = this.fb.nonNullable.group({
    firstName: ['', [Validators.required, Validators.maxLength(255)]],
    lastName: ['', [Validators.required, Validators.maxLength(255)]],
    email: ['', [Validators.required, Validators.email, Validators.maxLength(255)]],
    password: ['', [Validators.required, Validators.minLength(8), Validators.maxLength(72)]],
    role: ['entry_staff' as StaffInput['role'], Validators.required],
  });

  role = signal('');
  active = signal('');
  staff = signal<StaffUser[] | null>(null);
  error = signal<string | null>(null);
  confirmId = signal<number | null>(null);
  busy = signal(false);
  showForm = signal(false);
  saving = signal(false);
  submitted = signal(false);
  serverErrors = signal<Record<string, string>>({});
  formError = signal<string | null>(null);
  meId = () => this.auth.user()?.id ?? null;
  private requestNo = 0;

  ngOnInit() {
    void this.load();
  }

  async load() {
    const no = ++this.requestNo;
    this.error.set(null);
    try {
      const list = await this.api.staff({ role: this.role(), active: this.active() });
      if (no === this.requestNo) this.staff.set(list);
    } catch (err) {
      if (no === this.requestNo) this.error.set(apiErrorMessage(err, this.i18n.t('admin.loadError')));
    }
  }

  openForm() {
    this.form.reset();
    this.submitted.set(false);
    this.serverErrors.set({});
    this.formError.set(null);
    this.showForm.set(true);
  }

  fieldErr(name: string): string | null {
    return fieldError(this.form, name, this.serverErrors(), this.i18n, this.submitted());
  }

  async create() {
    this.submitted.set(true);
    this.serverErrors.set({});
    this.formError.set(null);
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    const v = this.form.getRawValue();
    this.saving.set(true);
    try {
      const u = await this.api.createStaff({ ...v, firstName: v.firstName.trim(), lastName: v.lastName.trim(), email: v.email.trim() });
      this.notify.success(this.i18n.t('admin.staff.created', { email: u.email }));
      this.showForm.set(false);
      await this.load();
    } catch (err) {
      if (httpStatus(err) === 422) this.serverErrors.set(apiFieldErrors(err));
      this.formError.set(apiErrorMessage(err, this.i18n.t('admin.saveError')));
    } finally {
      this.saving.set(false);
    }
  }

  async deactivate(u: StaffUser) {
    this.busy.set(true);
    try {
      await this.api.deactivateStaff(u.id);
      this.notify.success(this.i18n.t('admin.staff.deactivated', { email: u.email }));
      this.confirmId.set(null);
      await this.load();
    } catch (err) {
      this.notify.error(apiErrorMessage(err, this.i18n.t('admin.saveError')));
    } finally {
      this.busy.set(false);
    }
  }
}
