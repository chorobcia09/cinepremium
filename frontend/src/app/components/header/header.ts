import { Component, computed, inject } from '@angular/core';
import { AuthService } from '../../services/auth-service';
import { NavigationEnd, Router, RouterLink, RouterLinkActive } from '@angular/router';
import { filter, map } from 'rxjs';
import { toSignal } from '@angular/core/rxjs-interop';
import { TPipe } from '../../core/i18n/t.pipe';
import { NotificationService } from '../../core/notification.service';
import { I18nService } from '../../core/i18n/i18n.service';

@Component({
  selector: 'app-header',
  imports: [RouterLink, RouterLinkActive, TPipe],
  templateUrl: './header.html',
  styleUrl: './header.css',
})
export class Header {
  public authService = inject(AuthService);
  private router = inject(Router);
  private notify = inject(NotificationService);
  private i18n = inject(I18nService);

  private currentUrl = toSignal(
    this.router.events.pipe(
      filter((event): event is NavigationEnd => event instanceof NavigationEnd),
      map((event) => event.urlAfterRedirects),
    ),
    { initialValue: this.router.url },
  );

  /** Ekrany logowania i konta mają własny układ, bez nagłówka. */
  isLoginRoute = computed(() => ['/login', '/register', '/forgot-password', '/reset-password'].some((p) => this.currentUrl().startsWith(p)));
  logoLink = computed(() => this.authService.homeUrl());

  /** FR-AUTH-09: sesja unieważniona i komunikat „Pomyślnie wylogowano”. */
  async onLogout() {
    await this.authService.logout();
    this.notify.success(this.i18n.t('auth.loggedOut'));
    this.router.navigate(['/']);
  }
}
