import { TestBed } from '@angular/core/testing';
import { HttpTestingController } from '@angular/common/http/testing';
import { AuthService } from './auth-service';
import { API_URL } from '../core/api.config';
import { testProviders } from '../testing/test-providers';
import { AuthToken, User } from '../models/user.model';

const admin: User = {
  id: 1, firstName: 'Ala', lastName: 'Admin', email: 'admin@cinepremium.test',
  role: 'admin', roleLabel: 'Administrator', emailVerified: true, isActive: true,
};
const token: AuthToken = { accessToken: '1|abc', tokenType: 'Bearer', expiresAt: '2026-12-19T12:00:00Z', user: admin };

describe('AuthService', () => {
  let auth: AuthService;
  let http: HttpTestingController;

  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({ providers: testProviders });
    auth = TestBed.inject(AuthService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('stores token and user after login and knows the role', async () => {
    const pending = auth.login('admin@cinepremium.test', 'secret123');
    http.expectOne(`${API_URL}/auth/login`).flush({ data: token });
    await pending;

    expect(auth.isLoggedIn()).toBe(true);
    expect(auth.role()).toBe('admin');
    expect(auth.homeUrl()).toBe('/admin');
    expect(localStorage.getItem('user_token')).toBe('1|abc');
  });

  it('passes the API error to the caller on 401', async () => {
    const pending = auth.login('x@example.com', 'bad');
    http.expectOne(`${API_URL}/auth/login`).flush({ message: 'Niepoprawne dane logowania.' }, { status: 401, statusText: 'Unauthorized' });
    await expect(pending).rejects.toBeTruthy();
    expect(auth.isLoggedIn()).toBe(false);
  });

  it('clears the session on logout even if the server call fails', async () => {
    auth.startSession(token);
    const pending = auth.logout();
    http.expectOne(`${API_URL}/auth/logout`).flush({}, { status: 500, statusText: 'Error' });
    await pending;
    expect(auth.isLoggedIn()).toBe(false);
    expect(auth.user()).toBeNull();
    expect(localStorage.getItem('user')).toBeNull();
  });
});
