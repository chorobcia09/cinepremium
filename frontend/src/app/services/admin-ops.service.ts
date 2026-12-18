import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
import { API_URL } from '../core/api.config';
import { Paged } from './admin-catalog.service';

export type StaffRole = 'entry_staff' | 'admin';

export interface StaffUser {
  id: number;
  firstName: string;
  lastName: string;
  email: string;
  role: StaffRole;
  roleLabel: string;
  emailVerified: boolean;
  isActive: boolean;
}

export interface StaffInput {
  firstName: string;
  lastName: string;
  email: string;
  password: string;
  role: StaffRole;
}

export interface RegistryRefund {
  id: number;
  reason: string;
  reasonLabel: string;
  status: 'ordered' | 'completed' | 'failed';
  statusLabel: string;
  p24RefundId: string | null;
  attemptCount: number;
  completedAt: string | null;
}

export interface RegistryPayment {
  id: number;
  p24SessionId: string;
  p24OrderId: number | null;
  amountPln: string;
  status: string;
  statusLabel: string;
  createdAt: string;
  approvedAt: string | null;
  notificationCount: number;
  refund: RegistryRefund | null;
}

export interface RegistryOrder {
  id: number;
  orderNumber: string;
  userId: number;
  screeningId: number;
  status: string;
  statusLabel: string;
  createdAt: string;
  expiresAt: string;
  amountPln: string;
  payments: RegistryPayment[];
}

/** Zwrot ze statusem „Nieudany” – wymaga reakcji administratora. */
export interface RefundAlert {
  refundId: number;
  orderNumber: string;
  reason: string;
  attemptCount: number;
}

export interface TicketDelivery {
  id: number;
  status: 'pending' | 'sent' | 'error';
  statusLabel: string;
  attemptCount: number;
  nextAttemptAt: string | null;
  sentAt: string | null;
  errorCode: string | null;
}

export interface OrderDeliveries {
  orderId: number;
  orderNumber: string;
  deliveries: TicketDelivery[];
}

function clean(q: Record<string, string | number | undefined | null>): Record<string, string> {
  const out: Record<string, string> = {};
  for (const [k, v] of Object.entries(q)) if (v !== undefined && v !== null && v !== '') out[k] = String(v);
  return out;
}

/** Personel, rejestr zamówień i wysyłki biletów (FR-ADM-05, FR-ADM-06). */
@Injectable({ providedIn: 'root' })
export class AdminOpsService {
  private http = inject(HttpClient);

  async staff(q: { role?: string; active?: string } = {}): Promise<StaffUser[]> {
    const res = await firstValueFrom(this.http.get<{ data: StaffUser[] }>(`${API_URL}/admin/staff`, { params: clean(q) }));
    return res.data;
  }

  async createStaff(input: StaffInput): Promise<StaffUser> {
    const res = await firstValueFrom(this.http.post<{ data: StaffUser }>(`${API_URL}/admin/staff`, input));
    return res.data;
  }

  async deactivateStaff(id: number): Promise<StaffUser> {
    const res = await firstValueFrom(this.http.post<{ data: StaffUser }>(`${API_URL}/admin/staff/${id}/deactivate`, {}));
    return res.data;
  }

  orders(page: number, perPage = 25): Promise<Paged<RegistryOrder> & { alerts: RefundAlert[] }> {
    return firstValueFrom(
      this.http.get<Paged<RegistryOrder> & { alerts: RefundAlert[] }>(`${API_URL}/admin/orders`, { params: clean({ page, perPage }) }),
    );
  }

  async refundOrder(id: number): Promise<{ orderNumber: string; status: string; statusLabel: string }> {
    const res = await firstValueFrom(
      this.http.post<{ data: { orderNumber: string; status: string; statusLabel: string } }>(`${API_URL}/admin/orders/${id}/refund`, {}),
    );
    return res.data;
  }

  async settleRefund(id: number): Promise<{ refundId: number; status: string; statusLabel: string; completedAt: string | null }> {
    const res = await firstValueFrom(
      this.http.post<{ data: { refundId: number; status: string; statusLabel: string; completedAt: string | null } }>(
        `${API_URL}/admin/refunds/${id}/settle`,
        {},
      ),
    );
    return res.data;
  }

  deliveries(q: { status?: string; page: number; perPage?: number }): Promise<Paged<OrderDeliveries>> {
    return firstValueFrom(
      this.http.get<Paged<OrderDeliveries>>(`${API_URL}/admin/ticket-deliveries`, { params: clean({ perPage: 25, ...q }) }),
    );
  }

  /** POST /orders/{id}/tickets/resend (202): administrator może zlecić ponowną wysyłkę dla dowolnego zamówienia. */
  async resend(orderId: number): Promise<{ deliveryId: number; status: string; statusLabel: string }> {
    const res = await firstValueFrom(
      this.http.post<{ data: { deliveryId: number; status: string; statusLabel: string } }>(`${API_URL}/orders/${orderId}/tickets/resend`, {}),
    );
    return res.data;
  }
}
