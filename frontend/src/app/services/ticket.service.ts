import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpResponse } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
import { ApiTicket, TicketScope } from '../models/ticket.model';
import { API_URL } from '../core/api.config';
import { saveResponseFile } from '../core/download';

@Injectable({
  providedIn: 'root',
})
export class TicketService {
  private http = inject(HttpClient);

  /**
   * GET /tickets?scope=active|history (FR-TCK-04, 05). Aktywne rosnąco wg startu seansu,
   * historia od najnowszych. Kino ma kilkadziesiąt biletów na klienta, więc bierzemy jedną dużą stronę.
   */
  async getTickets(scope: TicketScope): Promise<ApiTicket[]> {
    const res = await firstValueFrom(
      this.http.get<{ data: ApiTicket[] }>(`${API_URL}/tickets`, { params: { scope, perPage: 100 } }),
    );
    return res.data;
  }

  /** GET /orders/{id}/tickets/pdf: plik PDF ze wszystkimi biletami zamówienia (FR-TCK-08). */
  downloadPdf(orderId: number): Promise<HttpResponse<Blob>> {
    return firstValueFrom(
      this.http.get(`${API_URL}/orders/${orderId}/tickets/pdf`, { responseType: 'blob', observe: 'response' }),
    );
  }

  /** POST /orders/{id}/tickets/resend: ponowna wysyłka biletów e-mailem (202). */
  async resend(orderId: number): Promise<void> {
    await firstValueFrom(this.http.post(`${API_URL}/orders/${orderId}/tickets/resend`, {}));
  }

  /** Pobiera PDF biletów i zapisuje go pod nazwą z serwera. */
  async savePdf(orderId: number, orderNumber: string): Promise<void> {
    saveResponseFile(await this.downloadPdf(orderId), `bilety-${orderNumber}.pdf`);
  }
}
