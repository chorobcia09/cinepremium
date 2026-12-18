import { ComponentFixture, TestBed } from '@angular/core/testing';
import { MovieShowPicker } from './movie-show-picker';
import { testProviders } from '../../../../testing/test-providers';

describe('MovieShowPicker', () => {
  let component: MovieShowPicker;
  let fixture: ComponentFixture<MovieShowPicker>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [MovieShowPicker],
      providers: testProviders,
    }).compileComponents();

    fixture = TestBed.createComponent(MovieShowPicker);
    component = fixture.componentInstance;
    fixture.componentRef.setInput('movieId', 1);
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
