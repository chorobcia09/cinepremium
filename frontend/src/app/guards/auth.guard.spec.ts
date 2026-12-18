import { TestBed } from '@angular/core/testing';
import { ActivatedRouteSnapshot, Router, RouterStateSnapshot, UrlTree } from '@angular/router';
import { roleGuard, authGuard } from './auth.guard';
import { AuthService } from '../services/auth-service';
import { testProviders } from '../testing/test-providers';
import { UserRole } from '../models/user.model';

const route = {} as ActivatedRouteSnapshot;
const state = (url: string) => ({ url }) as RouterStateSnapshot;

function loginAs(role: UserRole) {
  TestBed.inject(AuthService).startSession({
    accessToken: '1|t', tokenType: 'Bearer', expiresAt: '',
    user: { id: 1, firstName: 'A', lastName: 'B', email: 'a@b.pl', role, roleLabel: role, emailVerified: true, isActive: true },
  });
}

describe('guards', () => {
  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({ providers: testProviders });
  });

  it('sends a guest to login with returnUrl', () => {
    const result = TestBed.runInInjectionContext(() => authGuard(route, state('/my-tickets'))) as UrlTree;
    expect(TestBed.inject(Router).serializeUrl(result)).toBe('/login?returnUrl=%2Fmy-tickets');
  });

  it('lets the right role in', async () => {
    loginAs('admin');
    const result = await TestBed.runInInjectionContext(() => roleGuard('admin')(route, state('/admin')));
    expect(result).toBe(true);
  });

  it('sends another role to its own home page', async () => {
    loginAs('entry_staff');
    const result = (await TestBed.runInInjectionContext(() => roleGuard('admin')(route, state('/admin')))) as UrlTree;
    expect(TestBed.inject(Router).serializeUrl(result)).toBe('/entry');
  });
});
