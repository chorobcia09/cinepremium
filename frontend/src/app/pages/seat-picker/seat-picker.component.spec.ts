import { TestBed } from '@angular/core/testing';
import { MAX_SEATS, SeatPicker } from './seat-picker.component';
import { PlanSeat, SeatPlan } from '../../services/booking.service';
import { ReservationService } from '../../services/reservation.service';
import { testProviders } from '../../testing/test-providers';

function seat(id: number, gridRow: number, gridColumn: number, availability: PlanSeat['availability'] = 'free'): PlanSeat {
  return {
    id, gridRow, gridColumn, availability,
    rowLabel: String.fromCharCode(64 + gridRow), seatNumber: gridColumn,
    zoneCode: 'normal', zoneLabel: 'Normalna', pricePln: '25.00',
  };
}

/** Rząd A: kolumny 1–3; rząd B: kolumny 1, 4 (przejście w środku); rząd C: 12 wolnych miejsc. */
function plan(): SeatPlan {
  const seats = [seat(1, 1, 1), seat(2, 1, 2), seat(3, 1, 3, 'taken'), seat(4, 2, 1), seat(5, 2, 4)];
  for (let c = 1; c <= 12; c++) seats.push(seat(100 + c, 3, c));
  return { bookable: true, gridRows: 3, gridColumns: 12, zones: [], seats };
}

describe('SeatPicker', () => {
  let picker: SeatPicker;
  let reservation: ReservationService;

  beforeEach(() => {
    sessionStorage.clear();
    TestBed.configureTestingModule({ providers: testProviders });
    picker = TestBed.createComponent(SeatPicker).componentInstance;
    reservation = TestBed.inject(ReservationService);
    reservation.clearReservation();
    picker.plan.set(plan());
  });

  const byId = (id: number) => picker.plan()!.seats.find((s) => s.id === id)!;

  it('przechodzi strzałkami po sąsiednich miejscach z pominięciem przejść', () => {
    expect(picker.neighbour(byId(1), 'right')?.id).toBe(2);
    expect(picker.neighbour(byId(4), 'right')?.id).toBe(5);
    expect(picker.neighbour(byId(1), 'left')).toBeNull();
    expect(picker.neighbour(byId(3), 'down')?.id).toBe(5);
    expect(picker.neighbour(byId(4), 'up')?.id).toBe(1);
    expect(picker.neighbour(byId(1), 'up')).toBeNull();
  });

  it('nie pozwala wybrać zajętego miejsca', () => {
    picker.toggleSeat(byId(3));
    expect(reservation.state().selectedSeatIds).toEqual([]);
  });

  it(`blokuje wybór ponad ${MAX_SEATS} miejsc i informuje o limicie`, () => {
    for (let c = 1; c <= 11; c++) picker.toggleSeat(byId(100 + c));
    expect(reservation.state().selectedSeatIds.length).toBe(MAX_SEATS);
    expect(picker.limitReached()).toBe(true);

    picker.toggleSeat(byId(101));
    expect(reservation.state().selectedSeatIds.length).toBe(MAX_SEATS - 1);
    expect(picker.limitReached()).toBe(false);
  });

  it('nie pozwala wybierać miejsc, gdy seansu nie można już kupić', () => {
    picker.plan.set({ ...plan(), bookable: false });
    picker.toggleSeat(byId(1));
    expect(reservation.state().selectedSeatIds).toEqual([]);
  });
});
