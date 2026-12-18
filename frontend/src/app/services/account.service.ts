import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpResponse } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
import { API_URL } from '../core/api.config';
import { AuthToken, User } from '../models/user.model';

export interface RegisterData {
  firstName: string;
  lastName: string;
  email: string;
  password: string;
  passwordConfirmation: string;
  acceptTerms: boolean;
}

/** Konto i prawa RODO (proces 1.0, FR-AUTH-01…15). Błędy HTTP przekazuje wyżej, do formularzy. */
@Injectable({ providedIn: 'root' })
export class AccountService {
  private http = inject(HttpClient);

  async register(data: RegisterData): Promise<AuthToken> {
    const res = await firstValueFrom(this.http.post<{ data: AuthToken }>(`${API_URL}/auth/register`, data));
    return res.data;
  }

  async forgotPassword(email: string): Promise<string> {
    const res = await firstValueFrom(this.http.post<{ message: string }>(`${API_URL}/auth/forgot-password`, { email }));
    return res.message;
  }

  async resetPassword(token: string, password: string, passwordConfirmation: string): Promise<string> {
    const res = await firstValueFrom(
      this.http.post<{ message: string }>(`${API_URL}/auth/reset-password`, { token, password, passwordConfirmation }),
    );
    return res.message;
  }

  async verifyEmail(token: string): Promise<{ message: string; data: User }> {
    return firstValueFrom(this.http.post<{ message: string; data: User }>(`${API_URL}/auth/verify-email`, { token }));
  }

  async updateProfile(firstName: string, lastName: string): Promise<User> {
    const res = await firstValueFrom(this.http.patch<{ data: User }>(`${API_URL}/me`, { firstName, lastName }));
    return res.data;
  }

  /** Kopia danych osobowych i historii zamówień (FR-AUTH-13). */
  exportData(format: 'json' | 'pdf'): Promise<HttpResponse<Blob>> {
    return firstValueFrom(
      this.http.get(`${API_URL}/me/export`, { params: { format }, responseType: 'blob', observe: 'response' }),
    );
  }

  /** Usunięcie konta po potwierdzeniu hasłem (FR-AUTH-14). */
  async deleteAccount(password: string): Promise<void> {
    await firstValueFrom(this.http.request('DELETE', `${API_URL}/me`, { body: { password } }));
  }
}
