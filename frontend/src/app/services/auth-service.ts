import { Injectable, inject, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
import { API_URL } from '../core/api.config';

interface LoginResponse {
  data: {
    accessToken: string;
    tokenType: string;
    expiresAt: string;
    user: {
      id: number;
      firstName: string;
      lastName: string;
      email: string;
      role: 'client' | 'entry_staff' | 'admin';
    };
  };
}

@Injectable({
  providedIn: 'root',
})
export class AuthService {
  private http = inject(HttpClient);

  isLoggedIn = signal<boolean>(!!localStorage.getItem('user_token'));

  async login(email: string, pass: string): Promise<boolean> {
    try {
      const response = await firstValueFrom(
        this.http.post<LoginResponse>(`${API_URL}/auth/login`, { email, password: pass }),
      );

      if (response?.data?.accessToken) {
        localStorage.setItem('user_token', response.data.accessToken);
        this.isLoggedIn.set(true);
        return true;
      }
      return false;
    } catch (error) {
      // 401 „Niepoprawne dane logowania.”, 429 po 5 próbach na minutę
      console.error('Błąd logowania:', error);
      return false;
    }
  }

  async logout(): Promise<void> {
    if (localStorage.getItem('user_token')) {
      try {
        await firstValueFrom(this.http.post(`${API_URL}/auth/logout`, {}));
      } catch (error) {
        console.error('Błąd podczas wylogowywania na backendzie:', error);
      }
    }

    localStorage.removeItem('user_token');
    this.isLoggedIn.set(false);
  }

  /** Wygasły lub unieważniony token (401): czyścimy sesję lokalną. */
  clearSession(): void {
    localStorage.removeItem('user_token');
    this.isLoggedIn.set(false);
  }
}
