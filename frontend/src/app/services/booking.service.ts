import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
import { API_URL } from '../core/api.config';

export type ZoneCode = 'normal' | 'premium' | 'vip';

export interface PlanSeat {
  id: number;
  rowLabel: string;
  seatNumber: number;
  gridRow: number;
  gridColumn: number;
  zoneCode: ZoneCode;
  zoneLabel: string;
  pricePln: string;
  availability: 'free' | 'taken' | 'unavailable';
}

export interface SeatPlan {
  bookable: boolean;
  gridRows: number;
  gridColumns: number;
  zones: { code: ZoneCode; label: string; pricePln: string }[];
  seats: PlanSeat[];
}

export interface OrderAction {
  code: 'retry_payment' | 'cancel' | 'download_tickets';
  label: string;
}

export interface Order {
  id: number;
  orderNumber: string;
  status: string;
  statusLabel: string;
  amountPln: string;
  paymentDeadline: string;
  actions: OrderAction[];
}

export interface OrderPlacement {
  order: Order;
  paymentUrl: string | null;
  paymentError: string | null;
}

@Injectable({ providedIn: 'root' })
export class BookingService {
  private http = inject(HttpClient);

  /** GET /screenings/{id}/seats */
  async getSeatPlan(screeningId: number): Promise<SeatPlan> {
    const res = await firstValueFrom(this.http.get<{ data: SeatPlan }>(`${API_URL}/screenings/${screeningId}/seats`));
    return res.data;
  }

  /** POST /orders: 201, 404, 409 (miejsca zajęte), 422, 500. Kwotę liczy serwer. */
  async createOrder(screeningId: number, seatIds: number[]): Promise<OrderPlacement> {
    const res = await firstValueFrom(this.http.post<{ data: OrderPlacement }>(`${API_URL}/orders`, { screeningId, seatIds }));
    return res.data;
  }

  async getOrder(id: number): Promise<Order> {
    const res = await firstValueFrom(this.http.get<{ data: Order }>(`${API_URL}/orders/${id}`));
    return res.data;
  }

  /** POST /orders/{id}/payments: nowa próba płatności (do 15 min od utworzenia). */
  async retryPayment(id: number): Promise<OrderPlacement> {
    const res = await firstValueFrom(this.http.post<{ data: OrderPlacement }>(`${API_URL}/orders/${id}/payments`, {}));
    return res.data;
  }
}
