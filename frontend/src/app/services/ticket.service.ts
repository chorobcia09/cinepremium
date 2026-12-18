import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { TicketsResponse } from '../models/ticket.model';
import { API_URL } from '../core/api.config';

@Injectable({
  providedIn: 'root',
})
export class TicketService {
  private http = inject(HttpClient);

  /** GET /tickets?scope=active: aktywne bilety, rosnąco wg startu seansu (FR-TCK-04). */
  getActiveTickets(): Observable<TicketsResponse> {
    return this.http.get<TicketsResponse>(`${API_URL}/tickets`, { params: { scope: 'active', perPage: 100 } });
  }

  /** GET /orders/{id}/tickets/pdf: plik PDF ze wszystkimi biletami zamówienia. */
  downloadPdf(orderId: number): Observable<Blob> {
    return this.http.get(`${API_URL}/orders/${orderId}/tickets/pdf`, { responseType: 'blob' });
  }
}
