import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
import { API_URL } from '../core/api.config';

export interface EntryScreening {
  id: number;
  movieTitle: string;
  hall: { id: number; name: string };
  startsAt: string;
  endsAt: string;
}

export type EntryResultCode = 'valid' | 'used' | 'invalid';

/** Wynik sprawdzenia lub wpuszczenia biletu: zawsze HTTP 200, komunikat do pokazania jest w `label`. */
export interface EntryResult {
  result: EntryResultCode;
  label: string;
  ticketCode?: string;
  seat?: { rowLabel: string; seatNumber: number; zoneCode: string; zoneLabel: string };
  scannedAt?: string | null;
}

/** Panel obsługi wejścia (FR-TCK-09), rola entry_staff. */
@Injectable({ providedIn: 'root' })
export class EntryService {
  private http = inject(HttpClient);

  /** GET /entry/screenings: dzisiejsze seanse (doba w Europe/Warsaw), od najwcześniejszego. */
  async todayScreenings(): Promise<EntryScreening[]> {
    const res = await firstValueFrom(this.http.get<{ data: EntryScreening[] }>(`${API_URL}/entry/screenings`));
    return res.data;
  }

  /** POST /entry/verify: tylko sprawdza, nie zmienia biletu. `code` to treść QR albo kod wpisany ręcznie. */
  async verify(screeningId: number, code: string): Promise<EntryResult> {
    const res = await firstValueFrom(this.http.post<{ data: EntryResult }>(`${API_URL}/entry/verify`, { screeningId, code }));
    return res.data;
  }

  /** POST /entry/admit: przy `valid` bilet staje się wykorzystany. Drugie stanowisko dostanie `used`. */
  async admit(screeningId: number, code: string): Promise<EntryResult> {
    const res = await firstValueFrom(this.http.post<{ data: EntryResult }>(`${API_URL}/entry/admit`, { screeningId, code }));
    return res.data;
  }
}
