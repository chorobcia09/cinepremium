import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
import { API_URL } from '../core/api.config';

export interface KpiValue<V, D = Record<string, number>> {
  value: V | null;
  noData: boolean;
  display: string | null;
  details?: D;
}

export interface Kpi {
  period: { from: string; to: string };
  onlineShare: KpiValue<number, { onlineTickets: number; boxOfficeTickets: number; reportDays: number }>;
  conversion: KpiValue<number, { paidSessions: number; visitSessions: number }>;
  averagePurchaseTimeSec: KpiValue<number>;
  averageTicketPricePln: KpiValue<string, { onlineTickets: number }>;
  advisorEffectiveness: KpiValue<number, { clicks: number; opens: number }>;
}

export interface BoxOfficeReport {
  date: string;
  ticketCount: number;
  revenuePln: string;
  enteredById: number;
}

/** KPI (proces 7.0) i dzienne raporty kasowe (sprzedaż w kasie, potrzebna do udziału online). */
@Injectable({ providedIn: 'root' })
export class AdminAnalyticsService {
  private http = inject(HttpClient);

  async kpi(from: string, to: string): Promise<Kpi> {
    const res = await firstValueFrom(this.http.get<{ data: Kpi }>(`${API_URL}/admin/kpi`, { params: { from, to } }));
    return res.data;
  }

  async reports(from: string, to: string): Promise<BoxOfficeReport[]> {
    const res = await firstValueFrom(
      this.http.get<{ data: BoxOfficeReport[] }>(`${API_URL}/admin/box-office-reports`, { params: { from, to } }),
    );
    return res.data;
  }

  /** PUT tworzy (201) albo poprawia (200) raport z danego dnia. */
  async saveReport(date: string, input: { ticketCount: number; revenuePln: string }): Promise<BoxOfficeReport> {
    const res = await firstValueFrom(this.http.put<{ data: BoxOfficeReport }>(`${API_URL}/admin/box-office-reports/${date}`, input));
    return res.data;
  }
}
