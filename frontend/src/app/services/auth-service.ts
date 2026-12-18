import { Injectable, computed, inject, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
import { API_URL } from '../core/api.config';
import { AuthToken, HOME_BY_ROLE, User, UserRole } from '../models/user.model';

const TOKEN_KEY = 'user_token';
const USER_KEY = 'user';

/**
 * Sesja użytkownika: token Bearer (24 h, NFR-BEZ-03) i dane z GET /me.
 * Rola steruje widokami: klient, obsługa wejścia (/entry), administrator (/admin).
 */
@Injectable({
  providedIn: 'root',
})
export class AuthService {
  private http = inject(HttpClient);

  readonly user = signal<User | null>(readStoredUser());
  private token = signal<string | null>(localStorage.getItem(TOKEN_KEY));

  readonly isLoggedIn = computed(() => !!this.token());
  readonly role = computed<UserRole | null>(() => this.user()?.role ?? null);

  constructor() {
    // dane konta mogły się zmienić (np. dezaktywacja), a starsze wersje frontu nie zapisywały użytkownika
    if (this.token()) void this.refreshUser();
  }

  getToken(): string | null {
    return this.token();
  }

  hasRole(...roles: UserRole[]): boolean {
    const role = this.role();
    return !!role && roles.includes(role);
  }

  /** Adres startowy dla zalogowanej roli. */
  homeUrl(): string {
    const role = this.role();
    return role ? HOME_BY_ROLE[role] : '/';
  }

  /** POST /auth/login. Błąd HTTP (401, 422, 429) przekazujemy wyżej, żeby formularz pokazał komunikat z API. */
  async login(email: string, password: string): Promise<User> {
    const res = await firstValueFrom(this.http.post<{ data: AuthToken }>(`${API_URL}/auth/login`, { email, password }));
    this.startSession(res.data);
    return res.data.user;
  }

  /** Zapis sesji po logowaniu albo rejestracji (FR-AUTH-06). */
  startSession(auth: AuthToken): void {
    localStorage.setItem(TOKEN_KEY, auth.accessToken);
    localStorage.setItem(USER_KEY, JSON.stringify(auth.user));
    this.token.set(auth.accessToken);
    this.user.set(auth.user);
  }

  /** GET /me. Przy 401 interceptor sam czyści sesję. */
  async refreshUser(): Promise<User | null> {
    try {
      const res = await firstValueFrom(this.http.get<{ data: User }>(`${API_URL}/me`));
      this.setUser(res.data);
      return res.data;
    } catch {
      return null;
    }
  }

  setUser(user: User): void {
    localStorage.setItem(USER_KEY, JSON.stringify(user));
    this.user.set(user);
  }

  async logout(): Promise<void> {
    if (this.token()) {
      try {
        await firstValueFrom(this.http.post(`${API_URL}/auth/logout`, {}));
      } catch {
        // token mógł już wygasnąć; sesję lokalną i tak czyścimy
      }
    }
    this.clearSession();
  }

  /** Wygasły lub unieważniony token (401): czyścimy sesję lokalną. */
  clearSession(): void {
    localStorage.removeItem(TOKEN_KEY);
    localStorage.removeItem(USER_KEY);
    this.token.set(null);
    this.user.set(null);
  }
}

function readStoredUser(): User | null {
  try {
    const raw = localStorage.getItem(USER_KEY);
    return raw ? (JSON.parse(raw) as User) : null;
  } catch {
    return null;
  }
}
