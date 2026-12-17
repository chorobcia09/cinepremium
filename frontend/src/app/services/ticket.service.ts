import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { ActiveTicketsResponse } from '../models/ticket.model';

@Injectable({
  providedIn: 'root'
})
export class TicketService {
  private http = inject(HttpClient);
  private baseUrl = 'http://localhost:8000/api';

  getActiveTickets(): Observable<ActiveTicketsResponse> {
    const token = localStorage.getItem('user_token');

    // Dodajemy nagłówek autoryzacji wymagany przez auth:sanctum
    const headers = {
      'Authorization': `Bearer ${token}`
    };

    return this.http.get<ActiveTicketsResponse>(`${this.baseUrl}/user/tickets/active`, { headers });
  }
}
