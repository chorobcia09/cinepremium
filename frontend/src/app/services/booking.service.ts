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

export type OrderStatus =
  | 'pending_payment'
  | 'cancelled_before_payment'
  | 'expired'
  | 'paid'
  | 'late_payment_refund'
  | 'cancelled_refund_ordered'
  | 'refund_completed'
  | 'refund_failed'
  | 'completed';

export interface OrderSeat {
  reservationId: number;
  seatId: number;
  rowLabel: string;
  seatNumber: number;
  zoneCode: ZoneCode;
  zoneLabel: string;
  unitPricePln: string;
}

export interface OrderScreening {
  id: number;
  startsAt: string;
  endsAt: string;
  status: string;
  statusLabel: string;
  hall: { id: number; name: string } | null;
  movie: { id: number; title: string; posterUrl: string | null; durationMin: number };
}

/** Zamówienie (docs/api/frontend-contract.md, „Zamówienie”). Czasy w UTC, kwoty jako napisy. */
export interface Order {
  id: number;
  orderNumber: string;
  status: OrderStatus | string;
  statusLabel: string;
  createdAt: string;
  expiresAt: string;
  paymentDeadline: string;
  amountPln: string;
  screening?: OrderScreening;
  seats?: OrderSeat[];
  refundStatus: 'ordered' | 'completed' | 'failed' | null;
  refundStatusLabel: string | null;
  actions: OrderAction[];
}

export interface OrderCancellation {
  orderNumber: string;
  status: string;
  statusLabel: string;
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

  /** GET /orders: własne zamówienia, od najnowszych (FR-RES-12). */
  async listOrders(): Promise<Order[]> {
    const res = await firstValueFrom(this.http.get<{ data: Order[] }>(`${API_URL}/orders`));
    return res.data;
  }

  /** POST /orders/{id}/cancel: 409, gdy anulowanie jest już niedozwolone (FR-RES-13). */
  async cancelOrder(id: number): Promise<OrderCancellation> {
    const res = await firstValueFrom(this.http.post<{ data: OrderCancellation }>(`${API_URL}/orders/${id}/cancel`, {}));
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
