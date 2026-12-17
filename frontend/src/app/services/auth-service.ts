import { Injectable, inject, signal } from '@angular/core';
import { HttpClient, HttpHeaders } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';

interface LoginResponse {
  access_token: string;
  token_type: string;
  user: {
    id: number;
    firstName: string;
    lastName: string;
    email: string;
  };
}

@Injectable({
  providedIn: 'root',
})
export class AuthService {
  private http = inject(HttpClient);

  private baseUrl = 'http://localhost:8000';

  isLoggedIn = signal<boolean>(!!localStorage.getItem('user_token'));

  async login(email: string, pass: string): Promise<boolean> {
    try {
      const response = await firstValueFrom(
        this.http.post<LoginResponse>(`${this.baseUrl}/api/login`, {
          email,
          password: pass,
        }),
      );

      if (response && response.access_token) {
        localStorage.setItem('user_token', response.access_token);
        this.isLoggedIn.set(true);
        return true;
      }
      return false;
    } catch (error) {
      console.error('Błąd logowania w Laravel:', error);
      return false;
    }
  }

  async logout(): Promise<void> {
    const token = localStorage.getItem('user_token');

    if (token) {
      try {
        const headers = new HttpHeaders().set('Authorization', `Bearer ${token}`);

        await firstValueFrom(this.http.post(`${this.baseUrl}/api/logout`, {}, { headers }));
      } catch (error) {
        console.error('Błąd podczas wylogowywania na backendzie:', error);
      }
    }

    localStorage.removeItem('user_token');
    this.isLoggedIn.set(false);
  }
}
