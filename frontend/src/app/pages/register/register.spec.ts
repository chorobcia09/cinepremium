import { ComponentFixture, TestBed } from '@angular/core/testing';
import { HttpTestingController } from '@angular/common/http/testing';
import { Router } from '@angular/router';
import { Register } from './register';
import { testProviders } from '../../testing/test-providers';
import { API_URL } from '../../core/api.config';
import { AuthService } from '../../services/auth-service';

describe('Register', () => {
  let fixture: ComponentFixture<Register>;
  let component: Register;
  let http: HttpTestingController;

  beforeEach(async () => {
    localStorage.clear();
    await TestBed.configureTestingModule({ imports: [Register], providers: testProviders }).compileComponents();
    fixture = TestBed.createComponent(Register);
    component = fixture.componentInstance;
    http = TestBed.inject(HttpTestingController);
    vi.spyOn(TestBed.inject(Router), 'navigateByUrl').mockResolvedValue(true);
    await fixture.whenStable();
  });

  function fill(overrides: Partial<Record<string, unknown>> = {}) {
    component.form.setValue({
      firstName: 'Jan', lastName: 'Kowalski', email: 'jan@example.com',
      password: 'tajnehaslo', passwordConfirmation: 'tajnehaslo', acceptTerms: true,
      ...overrides,
    } as never);
  }

  it('does not send the form when passwords differ or terms are not accepted', async () => {
    fill({ passwordConfirmation: 'inne', acceptTerms: false });
    await component.onSubmit();
    http.expectNone(`${API_URL}/auth/register`);
    expect(component.error('passwordConfirmation')).toBe('Hasła muszą być takie same.');
    expect(component.error('acceptTerms')).toContain('Regulamin');
  });

  it('logs the new client in after registration (FR-AUTH-06)', async () => {
    fill();
    const pending = component.onSubmit();
    const req = http.expectOne(`${API_URL}/auth/register`);
    expect(req.request.body.acceptTerms).toBe(true);
    req.flush({ data: { accessToken: '9|x', tokenType: 'Bearer', expiresAt: '', user: { id: 9, firstName: 'Jan', lastName: 'Kowalski', email: 'jan@example.com', role: 'client', roleLabel: 'Klient', emailVerified: false, isActive: true } } }, { status: 201, statusText: 'Created' });
    await pending;
    expect(TestBed.inject(AuthService).role()).toBe('client');
  });

  it('shows server errors next to fields (422)', async () => {
    fill();
    const pending = component.onSubmit();
    http.expectOne(`${API_URL}/auth/register`).flush(
      { message: 'Dane są niepoprawne.', errors: { email: ['Ten adres e-mail jest już zajęty.'] } },
      { status: 422, statusText: 'Unprocessable' },
    );
    await pending;
    expect(component.error('email')).toBe('Ten adres e-mail jest już zajęty.');
    component.clearServerError('email');
    expect(component.error('email')).toBeNull();
  });
});
