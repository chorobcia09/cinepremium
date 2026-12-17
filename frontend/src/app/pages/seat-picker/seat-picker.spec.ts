import { ComponentFixture, TestBed } from '@angular/core/testing';
import { HttpClientTestingModule, HttpTestingController } from '@angular/common/http/testing';
import { SeatPicker } from './seat-picker';

describe('SeatPicker', () => {
  let component: SeatPicker;
  let fixture: ComponentFixture<SeatPicker>;
  let httpMock: HttpTestingController;

  const mockApiResponse = {
    show_id: 18,
    seats: [
      { id: 138, row: 10, spot: 1, type: 'VIP' as const, is_available: true },
      { id: 141, row: 7, spot: 1, type: 'PREMIUM' as const, is_available: true },
      { id: 144, row: 4, spot: 1, type: 'STANDARD' as const, is_available: false } // Zajęte
    ]
  };

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [SeatPicker, HttpClientTestingModule],
    }).compileComponents();

    fixture = TestBed.createComponent(SeatPicker);
    component = fixture.componentInstance;
    httpMock = TestBed.inject(HttpTestingController);

    fixture.detectChanges();

    // Reagujemy na zapytanie z ngOnInit
    const req = httpMock.expectOne('http://127.0.0.1:8000/api/shows/18/seats');
    expect(req.request.method).toBe('GET');
    req.flush(mockApiResponse);

    fixture.detectChanges();
    await fixture.whenStable();
  });

  afterEach(() => {
    httpMock.verify();
  });

  it('should create and load seats from API', () => {
    expect(component).toBeTruthy();
    expect(component.roomRows().length).toBeGreaterThan(0);
  });

  it('should toggle seat selection correctly', () => {
    const availableSeat = { id: 138, isTaken: false };

    expect(component.isSelected(availableSeat.id)).toBe(false);

    component.toggleSeat(availableSeat);
    expect(component.isSelected(availableSeat.id)).toBe(true);

    component.toggleSeat(availableSeat);
    expect(component.isSelected(availableSeat.id)).toBe(false);
  });

  it('should not select a seat if it is already taken', () => {
    const takenSeat = { id: 144, isTaken: true };

    component.toggleSeat(takenSeat);
    expect(component.isSelected(takenSeat.id)).toBe(false);
  });

  it('should correctly calculate total price based on selected seat types', () => {
    // Reset wyboru
    component.selectedSeats.set([]);
    expect(component.totalPrice()).toBe(0);

    // Wybieramy jedno VIP (50 PLN) i jedno PREMIUM (35 PLN)
    component.selectedSeats.set([138, 141]);
    expect(component.totalPrice()).toBe(85.00);
  });
});
