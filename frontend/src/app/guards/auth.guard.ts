import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { AuthService } from '../services/auth-service';
import { UserRole } from '../models/user.model';

/** Wymaga zalogowania. Niezalogowanego odsyła do logowania z adresem powrotu. */
export const authGuard: CanActivateFn = (_route, state) => {
  const auth = inject(AuthService);
  if (auth.isLoggedIn()) return true;
  return inject(Router).createUrlTree(['/login'], { queryParams: { returnUrl: state.url } });
};

/**
 * Wymaga jednej z ról. Zalogowany z inną rolą trafia na swoją stronę startową.
 * Gdy rola nie jest jeszcze znana (stara sesja bez zapisanego użytkownika), pobieramy GET /me.
 */
export function roleGuard(...roles: UserRole[]): CanActivateFn {
  return async (_route, state) => {
    const auth = inject(AuthService);
    const router = inject(Router);
    if (!auth.isLoggedIn()) return router.createUrlTree(['/login'], { queryParams: { returnUrl: state.url } });
    if (!auth.role()) await auth.refreshUser();
    if (auth.hasRole(...roles)) return true;
    if (!auth.isLoggedIn()) return router.createUrlTree(['/login'], { queryParams: { returnUrl: state.url } });
    return router.parseUrl(auth.homeUrl());
  };
}

/** Strona logowania: zalogowany od razu trafia na swoją stronę startową. */
export const guestGuard: CanActivateFn = () => {
  const auth = inject(AuthService);
  return auth.isLoggedIn() ? inject(Router).parseUrl(auth.homeUrl()) : true;
};
