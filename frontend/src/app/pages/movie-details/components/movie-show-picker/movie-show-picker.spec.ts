import { ComponentFixture, TestBed } from '@angular/core/testing';

import { MovieShowPicker } from './movie-show-picker';

describe('MovieShowPicker', () => {
  let component: MovieShowPicker;
  let fixture: ComponentFixture<MovieShowPicker>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [MovieShowPicker],
    }).compileComponents();

    fixture = TestBed.createComponent(MovieShowPicker);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
