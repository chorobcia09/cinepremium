import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
import { API_URL } from '../core/api.config';
import { ZoneCode } from './booking.service';

export type PoolStatus = 'online' | 'box_office' | 'disabled';

/** Miejsce w żądaniu zapisu układu (PUT /admin/halls/{id}/seats, POST /admin/halls). */
export interface SeatInput {
  rowLabel: string;
  seatNumber: number;
  gridRow: number;
  gridColumn: number;
  zoneCode: ZoneCode;
  poolStatus: PoolStatus;
}

export interface HallSeat extends SeatInput {
  id: number;
  zoneLabel: string;
  poolStatusLabel: string;
  /** Miejsce z rezerwacją na przyszły seans: strefy i puli nie wolno zmienić (409). */
  locked: boolean;
}

export interface Hall {
  id: number;
  name: string;
  seatCount: number;
  gridRows: number;
  gridColumns: number;
  seats: HallSeat[];
}

export interface HallSummary {
  id: number;
  name: string;
  seatCount: number;
}

export interface PricingZone {
  code: ZoneCode;
  label: string;
  pricePln: string;
}

/** Sale, pula miejsc (FR-ADM-01) i cennik stref (FR-ADM-02). Wymaga roli admin. */
@Injectable({ providedIn: 'root' })
export class AdminHallsService {
  private http = inject(HttpClient);

  async list(): Promise<HallSummary[]> {
    return (await firstValueFrom(this.http.get<{ data: HallSummary[] }>(`${API_URL}/admin/halls`))).data;
  }

  async get(id: number): Promise<Hall> {
    return (await firstValueFrom(this.http.get<{ data: Hall }>(`${API_URL}/admin/halls/${id}`))).data;
  }

  async create(name: string, seats: SeatInput[]): Promise<Hall> {
    return (await firstValueFrom(this.http.post<{ data: Hall }>(`${API_URL}/admin/halls`, { name, seats }))).data;
  }

  async rename(id: number, name: string): Promise<Hall> {
    return (await firstValueFrom(this.http.put<{ data: Hall }>(`${API_URL}/admin/halls/${id}`, { name }))).data;
  }

  /** Pełny docelowy układ: pominięte miejsca są usuwane, całość atomowo. */
  async saveSeats(id: number, seats: SeatInput[]): Promise<Hall> {
    return (await firstValueFrom(this.http.put<{ data: Hall }>(`${API_URL}/admin/halls/${id}/seats`, { seats }))).data;
  }

  async pricing(): Promise<PricingZone[]> {
    return (await firstValueFrom(this.http.get<{ data: PricingZone[] }>(`${API_URL}/admin/pricing-zones`))).data;
  }

  async setPrice(code: ZoneCode, pricePln: number): Promise<PricingZone> {
    return (await firstValueFrom(this.http.put<{ data: PricingZone }>(`${API_URL}/admin/pricing-zones/${code}`, { pricePln }))).data;
  }
}
