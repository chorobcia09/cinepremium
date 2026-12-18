import { ComponentFixture, TestBed } from '@angular/core/testing';
import { HttpTestingController } from '@angular/common/http/testing';
import { Router } from '@angular/router';
import { Account } from './account';
import { testProviders } from '../../testing/test-providers';
import { API_URL } from '../../core/api.config';
import { AuthService } from '../../services/auth-service';
import { User } from '../../models/user.model';

const client: User = { id: 3, firstName: 'Anna', lastName: 'Nowak', email: 'anna@example.com', role: 'client', roleLabel: 'Klient', emailVerified: true, isActive: true };

describe('Account', () => {
  let fixture: ComponentFixture<Account>;
  let component: Account;
  let http: HttpTestingController;
  let auth: AuthService;

  beforeEach(async () => {
    localStorage.clear();
    await TestBed.configureTestingModule({ imports: [Account], providers: testProviders }).compileComponents();
    auth = TestBed.inject(AuthService);
    auth.startSession({ accessToken: '3|t', tokenType: 'Bearer', expiresAt: '', user: client });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(Account);
    component = fixture.componentInstance;
    await fixture.whenStable();
    http.match(`${API_URL}/me`).forEach((r) => r.flush({ data: client }));
  });

  it('fills the profile form with the user data', () => {
    expect(component.profile.getRawValue()).toEqual({ firstName: 'Anna', lastName: 'Nowak' });
  });

  it('wrong password on delete shows a field error and keeps the session', async () => {
    component.remove.setValue({ password: 'zle', confirm: true });
    const pending = component.deleteAccount();
    const req = http.expectOne((r) => r.method === 'DELETE' && r.url === `${API_URL}/me`);
    expect(req.request.body).toEqual({ password: 'zle' });
    req.flush({ message: 'Niepoprawne hasło.' }, { status: 401, statusText: 'Unauthorized' });
    await pending;
    expect(component.removeError('password')).toBe('Niepoprawne hasło.');
    expect(auth.isLoggedIn()).toBe(true);
  });

  it('deleting the account ends the session', async () => {
    vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    component.remove.setValue({ password: 'dobre', confirm: true });
    const pending = component.deleteAccount();
    http.expectOne((r) => r.method === 'DELETE').flush({ message: 'ok' });
    await pending;
    expect(auth.isLoggedIn()).toBe(false);
  });
});
