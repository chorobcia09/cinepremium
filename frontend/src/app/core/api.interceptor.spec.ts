import { TestBed } from '@angular/core/testing';
import { HttpClient } from '@angular/common/http';
import { HttpTestingController } from '@angular/common/http/testing';
import { Router } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { API_URL } from './api.config';
import { AuthService } from '../services/auth-service';
import { NotificationService } from './notification.service';
import { testProviders } from '../testing/test-providers';

describe('apiInterceptor', () => {
  let http: HttpClient;
  let backend: HttpTestingController;
  let auth: AuthService;

  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({ providers: testProviders });
    http = TestBed.inject(HttpClient);
    backend = TestBed.inject(HttpTestingController);
    auth = TestBed.inject(AuthService);
  });

  it('adds the bearer token and the analytics session header', () => {
    localStorage.setItem('user_token', '5|tok');
    TestBed.resetTestingModule();
    TestBed.configureTestingModule({ providers: testProviders });
    const client = TestBed.inject(HttpClient);
    const ctrl = TestBed.inject(HttpTestingController);
    TestBed.inject(AuthService);

    void firstValueFrom(client.get(`${API_URL}/home`));
    const reqs = ctrl.match(() => true);
    const home = reqs.find((r) => r.request.url === `${API_URL}/home`)!;
    expect(home.request.headers.get('Authorization')).toBe('Bearer 5|tok');
    expect(home.request.headers.get('X-Analytics-Session')).toMatch(/^[A-Za-z0-9]{16,}$/);
  });

  it('logs out and redirects to login when the token expired (401)', async () => {
    auth.startSession({
      accessToken: '1|old', tokenType: 'Bearer', expiresAt: '',
      user: { id: 3, firstName: 'K', lastName: 'L', email: 'k@l.pl', role: 'client', roleLabel: 'Klient', emailVerified: true, isActive: true },
    });
    const router = TestBed.inject(Router);
    const navigate = vi.spyOn(router, 'navigate').mockResolvedValue(true);

    const pending = firstValueFrom(http.get(`${API_URL}/orders`));
    backend.expectOne(`${API_URL}/orders`).flush({ message: 'Unauthenticated.' }, { status: 401, statusText: 'Unauthorized' });
    await expect(pending).rejects.toBeTruthy();

    expect(auth.isLoggedIn()).toBe(false);
    expect(navigate).toHaveBeenCalledWith(['/login'], expect.anything());
  });

  it('does not treat a failed login (401) as an expired session', async () => {
    const notify = TestBed.inject(NotificationService);
    const pending = firstValueFrom(http.post(`${API_URL}/auth/login`, {}));
    backend.expectOne(`${API_URL}/auth/login`).flush({ message: 'Niepoprawne dane logowania.' }, { status: 401, statusText: 'Unauthorized' });
    await expect(pending).rejects.toBeTruthy();
    expect(notify.toasts()).toEqual([]);
  });

  it('shows a toast for server errors', async () => {
    const notify = TestBed.inject(NotificationService);
    const pending = firstValueFrom(http.get(`${API_URL}/home`));
    backend.expectOne(`${API_URL}/home`).flush({ message: 'Błąd serwera' }, { status: 500, statusText: 'Error' });
    await expect(pending).rejects.toBeTruthy();
    expect(notify.toasts().map((t) => t.text)).toContain('Błąd serwera');
  });
});
